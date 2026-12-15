<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Domain\Text\TokenizedText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides which subjects a memory is about, and shows why (contract 5.4).
 *
 * One job: run a run's rules over one memory and give back one result per subject found,
 * each with a score from 0 to 100, how strongly the memory is about the subject, the
 * evidence, and whether a historian must look. No AI: only the rules a person wrote.
 *
 * The fixed safeguards live here and cannot be switched off by a rule:
 *   - a wrongly spelled match, a clash of dates and an unknown edition always need review;
 *   - a subject found only in the text (not in the title, not in the Subject field) always
 *     needs review, and is never "mainly about" however often it is found;
 *   - a result from a rule nobody has validated, or for a subject nobody has approved,
 *     always needs review;
 *   - words that fit two unrelated subjects make both results "ambiguous".
 * It files nothing and stores nothing.
 */
final class Classifier {

	public const RESULT_SCHEMA = 'sm-hds/classification-result/1';

	/** Raised whenever the same memory and the same rules would give another answer than before. */
	public const VERSION = 2;

	/** The numbers TextWeight works with when the configuration gives none. */
	public const TEXT_WEIGHT = array(
		'often_at'     => 5,
		'often_pages'  => 4,
		'often_bonus'  => 10,
		'spread_pages' => 3,
		'spread_share' => 5,
		'spread_bonus' => 10,
	);

	public const PRIMARY    = 'primary';
	public const SECONDARY  = 'secondary';
	public const INCIDENTAL = 'incidental';
	public const AMBIGUOUS  = 'ambiguous';

	/** Reasons that always send a result to a historian, whatever the rule says. */
	public const FORCED_REVIEW = array( 'fuzzy_match', 'date_conflict', 'unknown_entity', 'rule_not_validated', 'entry_not_approved', 'ambiguous_match', self::TEXT_ONLY );

	/** The reason on a result whose subject was found in the text only. */
	public const TEXT_ONLY = 'text_only';

	private ConditionEvaluator $conditions;
	private EvidenceBuilder $evidence;
	private TextWeight $text_weight;

	/** @param array<string,int> $text_weight See TextWeight; what is left out takes the number in TEXT_WEIGHT. */
	public function __construct(
		int $evidence_per_result = 12,
		int $snippet_length = 200,
		int $exclusion_distance = 8,
		private int $edition_year_distance = 3,
		array $text_weight = array()
	) {
		$this->conditions  = new ConditionEvaluator( $exclusion_distance );
		$this->evidence    = new EvidenceBuilder( $evidence_per_result, $snippet_length );
		$this->text_weight = new TextWeight( array_map( 'intval', array_intersect_key( $text_weight, self::TEXT_WEIGHT ) + self::TEXT_WEIGHT ) );
	}

	/**
	 * @return array<int,array<string,mixed>> Results in the contract's shape, the strongest first.
	 */
	public function classify( Document $document, RuleSet $set ): array {
		$matches = DocumentMatches::scan( $document, $set );

		$found = $this->strongest( $set, $matches, array() );

		// A subject's exact name outranks a looser find of another subject in the same words,
		// and, between two subjects under one parent, a shorter name that lies inside it. Where
		// that happens, the rules are read once more without the finds that gave way.
		$taken = self::taken_by_exact_names( $found, $set );
		if ( $taken ) {
			$found = $this->strongest( $set, $matches, $taken );
		}

		$found = $this->flag_unknown_editions( $found, $matches );
		$found = $this->drop_parents_of_found_children( $found, $set );
		$found = $this->flag_ambiguous( $found, $set );

		$results = array();
		foreach ( $found as $result ) {
			$results[] = $this->finish( $result );
		}
		usort( $results, static fn( array $a, array $b ): int => array( $b['score'], $a['entry_key'] ) <=> array( $a['score'], $b['entry_key'] ) );
		return $results;
	}

	/**
	 * One result per subject: the rule that scored highest speaks for it.
	 *
	 * @param array<string,array<int,array{0:Hit,1:bool}>> $taken Subject => words another subject's exact name holds.
	 * @return array<string,array<string,mixed>>
	 */
	private function strongest( RuleSet $set, DocumentMatches $matches, array $taken ): array {
		$found = array();
		foreach ( $set->rules() as $rule ) {
			$entry  = $set->entry( $rule->entry_key );
			$result = $entry ? $this->apply( $rule, $entry, $matches, $taken[ $rule->entry_key ] ?? array() ) : null;
			if ( $result && ( ! isset( $found[ $rule->entry_key ] ) || $result['score'] > $found[ $rule->entry_key ]['score'] ) ) {
				$found[ $rule->entry_key ] = $result;
			}
		}
		return $found;
	}

	/**
	 * Where one subject was found by its exact name and another, unrelated subject by a looser
	 * find (words near each other, or a near-spelling) that uses the same words: the exact
	 * name holds those words. "The 1981 National Jamboree. In 1985 he…" is about 1981 only.
	 * Between two subjects under one parent (two editions of one event) the same goes for a
	 * shorter name inside a longer one: in a programme of 2001, "the 1997 National Jamboree" is
	 * the 1997 edition's name, not a bare "National Jamboree". Subjects that do not share a
	 * parent can both be meant by the same words, so there a historian decides.
	 *
	 * @param array<string,array<string,mixed>> $found
	 * @return array<string,array<int,array{0:Hit,1:bool}>> Subject with a find that gives way => the exact
	 *         finds that outrank it, each with "the two subjects share a parent".
	 */
	private static function taken_by_exact_names( array $found, RuleSet $set ): array {
		$taken = array();
		foreach ( $found as $key => $result ) {
			foreach ( $found as $other => $stronger ) {
				if ( $set->related( $key, $other ) ) {
					continue;
				}
				$siblings = $set->siblings( $key, $other );
				foreach ( $stronger['_hits'] as $exact ) {
					if ( Hit::EXACT !== $exact->kind && Hit::REGEX !== $exact->kind ) {
						continue; // Only a name spelled out, or a pattern a person wrote, holds its words.
					}
					foreach ( $result['_hits'] as $weaker ) {
						if ( self::gives_way( $weaker, $exact, $siblings ) ) {
							$taken[ $key ][ $exact->key() ] = array( $exact, $siblings || ( $taken[ $key ][ $exact->key() ][1] ?? false ) );
							break;
						}
					}
				}
			}
		}
		return array_map( 'array_values', $taken );
	}

	private static function is_loose( Hit $hit ): bool {
		return Hit::NEAR === $hit->kind || Hit::FUZZY === $hit->kind;
	}

	/**
	 * A looser find gives way when it shares a word with the exact name. A name gives way only
	 * when it lies inside a longer name of a subject under the same parent.
	 */
	private static function gives_way( Hit $hit, Hit $exact, bool $siblings ): bool {
		return self::is_loose( $hit ) ? $hit->overlaps( $exact ) : ( $siblings && $hit->inside( $exact ) );
	}

	/**
	 * @param Hit[] $hits
	 * @param array<int,array{0:Hit,1:bool}> $taken
	 * @return Hit[] The finds, without those that give way to an exact name of another subject.
	 */
	private static function not_taken( array $hits, array $taken ): array {
		return array_values(
			array_filter(
				$hits,
				static function ( Hit $hit ) use ( $taken ): bool {
					foreach ( $taken as $held ) {
						if ( self::gives_way( $hit, $held[0], $held[1] ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * One condition of a rule, without the finds that give way to another subject's exact name.
	 *
	 * @param array<string,mixed> $condition
	 * @param Hit[]               $ruling_out
	 * @param array<int,array{0:Hit,1:bool}> $taken
	 * @return array{matched:bool,hits:Hit[],facts:string[]}
	 */
	private function answer( array $condition, Entry $entry, DocumentMatches $matches, array $ruling_out, array $taken ): array {
		$answer = $this->conditions->evaluate( $condition, $entry, $matches, $ruling_out );
		if ( $taken && $answer['hits'] ) {
			$answer['hits']    = self::not_taken( $answer['hits'], $taken );
			$answer['matched'] = (bool) $answer['hits'];
		}
		return $answer;
	}

	/**
	 * One rule against one memory: null when the rule does not match.
	 *
	 * @param array<int,array{0:Hit,1:bool}> $taken Words another subject's exact name holds (see taken_by_exact_names).
	 * @return array<string,mixed>|null A result still carrying its working notes (keys beginning "_").
	 */
	private function apply( Rule $rule, Entry $entry, DocumentMatches $matches, array $taken = array() ): ?array {
		$ruling_out = $entry->exclusion_terms ? $matches->of( $entry->exclusion_terms, 'any', true ) : array();

		$hits  = array();
		$facts = array();
		$near  = false;

		foreach ( $rule->conditions['all'] as $condition ) {
			$answer = $this->answer( $condition, $entry, $matches, $ruling_out, $taken );
			if ( ! $answer['matched'] ) {
				return null;
			}
			$hits  = array_merge( $hits, $answer['hits'] );
			$facts = array_merge( $facts, $this->evidence->from_facts( self::fact_field( $condition['type'] ), $answer['facts'] ) );
			$near  = $near || 'near' === $condition['type'];
		}

		if ( $rule->conditions['any'] ) {
			$any = false;
			foreach ( $rule->conditions['any'] as $condition ) {
				$answer = $this->answer( $condition, $entry, $matches, $ruling_out, $taken );
				if ( $answer['matched'] ) {
					$any   = true;
					$hits  = array_merge( $hits, $answer['hits'] );
					$facts = array_merge( $facts, $this->evidence->from_facts( self::fact_field( $condition['type'] ), $answer['facts'] ) );
					$near  = $near || 'near' === $condition['type'];
				}
			}
			if ( ! $any ) {
				return null;
			}
		}

		foreach ( $rule->conditions['none'] as $condition ) {
			if ( $this->conditions->evaluate( $condition, $entry, $matches, array() )['matched'] ) {
				return null;
			}
		}

		$unique = array();
		foreach ( $hits as $hit ) {
			$unique[ $hit->key() ] = $hit;
		}
		$hits = array_values( $unique );

		$in_title   = false;
		$in_subject = false;
		$fuzzy      = false;
		foreach ( $hits as $hit ) {
			$field      = $matches->fields[ $hit->field ]->field;
			$in_title   = $in_title || 'title' === $field;
			$in_subject = $in_subject || 'subject' === $field;
			$fuzzy      = $fuzzy || Hit::FUZZY === $hit->kind;
		}

		$supporting = $entry->supporting_terms ? $matches->of( $entry->supporting_terms, 'any', true ) : array();

		$scoring = $rule->scoring;
		$score   = $scoring['base']
			+ ( $in_title ? $scoring['title_bonus'] : 0 )
			+ ( $in_subject ? $scoring['subject_bonus'] : 0 )
			+ ( $near ? $scoring['proximity_bonus'] : 0 )
			+ ( $supporting ? $scoring['supporting_bonus'] : 0 );

		// Found in the text only: how often, and on how many PDF pages, decides between a
		// passing mention and "partly about". Text alone never makes "mainly about".
		$counts = null;
		if ( $hits && ! $in_title && ! $in_subject ) {
			$counts = TextWeight::counts( $hits, $matches->fields );
			$score  = min( $score + $this->text_weight->bonus( $counts ), $scoring['primary_at'] - 1 );
		}
		$score = max( 0, min( 100, $score ) );

		$reasons = array();
		if ( $counts ) {
			$reasons[] = self::TEXT_ONLY;
		}
		if ( $fuzzy ) {
			$reasons[] = 'fuzzy_match';
		}
		if ( self::dates_clash( $entry, $matches->document ) ) {
			$reasons[] = 'date_conflict';
		}
		if ( ! $rule->is_validated() ) {
			$reasons[] = 'rule_not_validated';
		}
		if ( ! $entry->is_approved() ) {
			$reasons[] = 'entry_not_approved';
		}

		$relationship = self::INCIDENTAL;
		if ( $score >= $scoring['primary_at'] ) {
			$relationship = self::PRIMARY;
		} elseif ( $score >= $scoring['secondary_at'] ) {
			$relationship = self::SECONDARY;
		}

		return array(
			'schema'       => self::RESULT_SCHEMA,
			'post_id'      => $matches->document->post_id(),
			'entry_key'    => $entry->entry_key,
			'taxonomy'     => Entry::TAXONOMY,
			'term_slug'    => $entry->term_slug(),
			'rule_key'     => $rule->rule_key,
			'rule_version' => $rule->version,
			'score'        => $score,
			'relationship' => $relationship,
			'needs_review' => false,
			'reasons'      => $reasons,
			'evidence'     => array_merge(
				$this->evidence->from_hits( $hits, $matches->fields ),
				$facts,
				$this->evidence->from_hits( $supporting, $matches->fields, 'supporting', 2 ),
				$counts ? array( TextWeight::evidence( $counts ) ) : array()
			),
			'content_hash' => $matches->document->content_hash(),
			'matches'      => $counts ? $counts['occurrences'] : count( $hits ),
			'_hits'        => $hits,
			'_review'      => $rule->review,
		);
	}

	/**
	 * A subject with dated editions under it (National Jamborees and its years): when the
	 * words stand next to a year that is none of the known editions, say so. It may be an
	 * edition missing from the dictionary, or a mistake in the text; a historian decides.
	 *
	 * @param array<string,array<string,mixed>> $found
	 * @return array<string,array<string,mixed>>
	 */
	private function flag_unknown_editions( array $found, DocumentMatches $matches ): array {
		foreach ( $found as $key => $result ) {
			$known = array();
			foreach ( $matches->set->children_of( $key ) as $child ) {
				if ( null !== $child->year_start() ) {
					$known[] = array( $child->year_start(), $child->year_end() ?? $child->year_start() );
				}
			}
			if ( ! $known ) {
				continue;
			}

			$unknown = array();
			foreach ( $result['_hits'] as $hit ) {
				$tokens = $matches->fields[ $hit->field ]->tokens();
				$from   = max( 0, $hit->first_word - $this->edition_year_distance );
				$to     = min( $tokens->count() - 1, $hit->last_word + $this->edition_year_distance );
				for ( $word = $from; $word <= $to; $word++ ) {
					if ( ! preg_match( '/^(1[89]|20)\d\d$/', $tokens->words[ $word ] ) ) {
						continue;
					}
					if ( ! self::same_sentence( $matches->fields[ $hit->field ]->text, $tokens, $hit, $word ) ) {
						continue; // The year belongs to the next sentence, not to these words.
					}
					$year = (int) $tokens->words[ $word ];
					foreach ( $known as $span ) {
						if ( $year >= $span[0] && $year <= $span[1] ) {
							continue 2;
						}
					}
					$first     = min( $word, $hit->first_word );
					$last      = max( $word, $hit->last_word );
					$unknown[] = new Hit( $hit->field, $first, $last, $tokens->starts[ $first ], $tokens->ends[ $last ] );
				}
			}
			if ( $unknown ) {
				$found[ $key ]['reasons'][] = 'unknown_entity';
				$found[ $key ]['evidence']  = array_merge( $result['evidence'], $this->evidence->from_hits( $unknown, $matches->fields, 'unknown', 3 ) );
			}
		}
		return $found;
	}

	/**
	 * Whether a word stands in the same sentence as a find: nothing that ends a sentence
	 * (a full stop, a question or exclamation mark, a semicolon, an empty line) lies between.
	 */
	private static function same_sentence( string $text, TokenizedText $tokens, Hit $hit, int $word ): bool {
		if ( $word >= $hit->first_word && $word <= $hit->last_word ) {
			return true;
		}
		$from    = $word < $hit->first_word ? $tokens->ends[ $word ] : $hit->end;
		$to      = $word < $hit->first_word ? $hit->start : $tokens->starts[ $word ];
		$between = $to > $from ? substr( $text, $from, $to - $from ) : '';
		return ! preg_match( '/[.!?;]|\R\s*\R/', $between );
	}

	/**
	 * A memory found under "1937 National Jamboree" is already under "National Jamborees":
	 * the wider subject is left out, unless it carries a question of its own for a historian.
	 *
	 * @param array<string,array<string,mixed>> $found
	 * @return array<string,array<string,mixed>>
	 */
	private function drop_parents_of_found_children( array $found, RuleSet $set ): array {
		foreach ( array_keys( $found ) as $key ) {
			if ( in_array( 'unknown_entity', $found[ $key ]['reasons'], true ) ) {
				continue;
			}
			foreach ( array_keys( $found ) as $other ) {
				if ( $other !== $key && $set->is_above( $key, $other ) ) {
					unset( $found[ $key ] );
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * The same words fitting two subjects that are not one above the other: neither can be
	 * trusted without a person.
	 *
	 * @param array<string,array<string,mixed>> $found
	 * @return array<string,array<string,mixed>>
	 */
	private function flag_ambiguous( array $found, RuleSet $set ): array {
		$keys = array_keys( $found );
		foreach ( $keys as $index => $one ) {
			foreach ( array_slice( $keys, $index + 1 ) as $other ) {
				if ( $set->related( $one, $other ) || ! self::share_words( $found[ $one ]['_hits'], $found[ $other ]['_hits'] ) ) {
					continue;
				}
				foreach ( array( $one, $other ) as $key ) {
					$found[ $key ]['relationship'] = self::AMBIGUOUS;
					$found[ $key ]['reasons'][]    = 'ambiguous_match';
				}
			}
		}
		return $found;
	}

	/**
	 * @param Hit[] $one
	 * @param Hit[] $other
	 */
	private static function share_words( array $one, array $other ): bool {
		$by_field = array();
		foreach ( $other as $hit ) {
			$by_field[ $hit->field ][] = $hit;
		}
		foreach ( $one as $hit ) {
			foreach ( $by_field[ $hit->field ] ?? array() as $candidate ) {
				if ( $hit->overlaps( $candidate ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The last word on whether a historian must look, then the working notes come off.
	 *
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	private function finish( array $result ): array {
		$result['reasons'] = array_values( array_unique( $result['reasons'] ) );

		$needs = match ( $result['_review'] ) {
			'never'         => false,
			'below_primary' => self::PRIMARY !== $result['relationship'],
			default         => true,
		};
		$result['needs_review'] = $needs || (bool) array_intersect( $result['reasons'], self::FORCED_REVIEW );

		unset( $result['_hits'], $result['_review'] );
		return $result;
	}

	/** The memory's years and the subject's years both known, and wholly apart. */
	private static function dates_clash( Entry $entry, Document $document ): bool {
		$entry_start = $entry->year_start();
		$entry_end   = $entry->year_end();
		$start       = $document->year_start();
		$end         = $document->year_end();
		if ( null === $entry_start || ( null === $start && null === $end ) ) {
			return false;
		}
		$start = $start ?? $end;
		$end   = $end ?? $start;
		return $end < $entry_start || $start > ( $entry_end ?? $entry_start );
	}

	private static function fact_field( string $type ): string {
		return match ( $type ) {
			'has_term'     => 'terms',
			'year_between' => 'years',
			'place_is'     => 'places',
			default        => '',
		};
	}
}
