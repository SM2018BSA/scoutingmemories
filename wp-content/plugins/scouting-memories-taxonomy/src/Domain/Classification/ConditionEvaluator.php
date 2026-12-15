<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Matching\FuzzyPhraseMatcher;
use ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers one condition of a rule for one memory (contract 5.3, "a condition").
 *
 * One job: say whether the condition holds, and where in the memory's text it was met.
 * A find that sits next to one of the subject's ruling-out words does not count.
 */
final class ConditionEvaluator {

	private const PATTERN_FINDS = 50;

	public function __construct( private int $exclusion_distance ) {}

	/**
	 * @param array<string,mixed> $condition  One tidied condition.
	 * @param Entry               $entry      The subject the rule files under.
	 * @param Hit[]               $ruling_out Where the subject's ruling-out words are; empty to ignore them.
	 * @return array{matched:bool,hits:Hit[],facts:string[]} "facts" are what held without any text (a term, a year, a place).
	 */
	public function evaluate( array $condition, Entry $entry, DocumentMatches $matches, array $ruling_out ): array {
		$field  = (string) $condition['field'];
		$values = (array) $condition['value'];

		switch ( $condition['type'] ) {
			case 'phrase':
				$hits = $matches->of( $values, $field );
				break;

			case 'alias_of_entry':
				$named = $values ? $matches->set->entry( $values[0] ) : $entry;
				$hits  = $named ? $matches->of( $named->names(), $field, true ) : array();
				break;

			case 'near':
				$hits = $this->near( $matches->of( $values, $field ), $matches->of( (array) $condition['with'], $field ), (int) $condition['distance'] );
				break;

			case 'fuzzy':
				$hits = $this->fuzzy( $values, $field, (int) $condition['max_edits'], $matches );
				break;

			case 'regex':
				$hits = $this->pattern( $values, $field, $matches );
				break;

			case 'has_term':
				return self::fact( $this->terms( $values, $matches ) );

			case 'year_between':
				return self::fact( $this->years( (int) $condition['from'], (int) $condition['to'], $matches ) );

			case 'place_is':
				return self::fact( array_values( array_intersect( $values, $matches->document->place_refs() ) ) );

			default:
				return self::fact( array() );
		}

		$hits = $this->without_ruled_out( $hits, $ruling_out );
		return array(
			'matched' => (bool) $hits,
			'hits'    => $hits,
			'facts'   => array(),
		);
	}

	/**
	 * @param string[] $facts
	 * @return array{matched:bool,hits:Hit[],facts:string[]}
	 */
	private static function fact( array $facts ): array {
		return array(
			'matched' => (bool) $facts,
			'hits'    => array(),
			'facts'   => $facts,
		);
	}

	/**
	 * Finds of the main words that have one of the other words close by.
	 *
	 * @param Hit[] $main
	 * @param Hit[] $others
	 * @return Hit[] Each covers both: the main words and the nearest other word.
	 */
	private function near( array $main, array $others, int $distance ): array {
		$by_field = array();
		foreach ( $others as $other ) {
			$by_field[ $other->field ][] = $other;
		}
		$hits = array();
		foreach ( $main as $hit ) {
			$best = null;
			foreach ( $by_field[ $hit->field ] ?? array() as $other ) {
				if ( $hit->overlaps( $other ) ) {
					continue;
				}
				$gap = $hit->gap_to( $other );
				if ( $gap <= $distance && ( null === $best || $gap < $best[0] ) ) {
					$best = array( $gap, $other );
				}
			}
			if ( $best ) {
				$other  = $best[1];
				$joined = new Hit(
					$hit->field,
					min( $hit->first_word, $other->first_word ),
					max( $hit->last_word, $other->last_word ),
					min( $hit->start, $other->start ),
					max( $hit->end, $other->end ),
					Hit::NEAR
				);
				$hits[ $joined->key() ] = $joined;
			}
		}
		return array_values( $hits );
	}

	/**
	 * @param string[] $phrases
	 * @return Hit[]
	 */
	private function fuzzy( array $phrases, string $field, int $max_edits, DocumentMatches $matches ): array {
		$hits = array();
		foreach ( $phrases as $phrase ) {
			$words = Tokenizer::words( $phrase );
			if ( ! $words ) {
				continue;
			}
			// One wrong letter and no word that must be spelled right: the memory's words were
			// already read once for the phrase's longest word, so only those places need a look.
			$pivot = 1 === max( 1, min( 2, $max_edits ) ) ? FuzzyPhraseMatcher::pivot( $words ) : null;
			if ( null !== $pivot && $matches->set->near_words()->has( $words[ $pivot ] ) ) {
				foreach ( $matches->near_word( $words[ $pivot ] ) as $place ) {
					$text = $matches->fields[ $place[0] ];
					if ( ! $text->is( $field ) ) {
						continue;
					}
					$tokens = $text->tokens();
					$first  = $place[1] - $pivot;
					$edits  = FuzzyPhraseMatcher::at( $tokens->words, $words, $first, 1 );
					if ( null !== $edits ) {
						$last                = $first + count( $words ) - 1;
						$hit                 = new Hit( $place[0], $first, $last, $tokens->starts[ $first ], $tokens->ends[ $last ], $edits > 0 ? Hit::FUZZY : Hit::EXACT );
						$hits[ $hit->key() ] = $hit;
					}
				}
				continue;
			}
			foreach ( $matches->fields as $number => $text ) {
				if ( ! $text->is( $field ) ) {
					continue;
				}
				$tokens = $text->tokens();
				foreach ( FuzzyPhraseMatcher::find( $tokens->words, $words, $max_edits ) as $found ) {
					$hit                 = new Hit( $number, $found[0], $found[1], $tokens->starts[ $found[0] ], $tokens->ends[ $found[1] ], $found[2] > 0 ? Hit::FUZZY : Hit::EXACT );
					$hits[ $hit->key() ] = $hit;
				}
			}
		}
		return array_values( $hits );
	}

	/**
	 * @param string[] $patterns
	 * @return Hit[]
	 */
	private function pattern( array $patterns, string $field, DocumentMatches $matches ): array {
		$hits = array();
		foreach ( $patterns as $pattern ) {
			foreach ( $matches->fields as $number => $text ) {
				if ( ! $text->is( $field ) || ! $text->tokens()->count() ) {
					continue;
				}
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the pattern was checked when the rule was saved; a failure here just means "not found".
				$count = @preg_match_all( RuleValidator::pattern( $pattern ), $text->text, $found, PREG_OFFSET_CAPTURE | PREG_SET_ORDER );
				if ( ! $count ) {
					continue;
				}
				$tokens = $text->tokens();
				foreach ( array_slice( $found, 0, self::PATTERN_FINDS ) as $one ) {
					$start = (int) $one[0][1];
					$end   = $start + strlen( (string) $one[0][0] );
					if ( $end === $start ) {
						continue;
					}
					$first               = $tokens->word_at( $start );
					$last                = max( $first, $tokens->word_at( $end - 1 ) );
					$hit                 = new Hit( $number, $first, $last, $start, $end, Hit::REGEX );
					$hits[ $hit->key() ] = $hit;
				}
			}
		}
		return array_values( $hits );
	}

	/**
	 * @param string[] $wanted Each written taxonomy:slug, or taxonomy:* for "any term of that taxonomy".
	 * @return string[] Those the memory is filed under.
	 */
	private function terms( array $wanted, DocumentMatches $matches ): array {
		$terms = $matches->document->terms();
		$held  = array();
		foreach ( $wanted as $value ) {
			$parts = explode( ':', $value, 2 );
			if ( 2 === count( $parts ) && ( '*' === $parts[1] ? ! empty( $terms[ $parts[0] ] ) : in_array( $parts[1], (array) ( $terms[ $parts[0] ] ?? array() ), true ) ) ) {
				$held[] = $value;
			}
		}
		return $held;
	}

	/** @return string[] The memory's years, when they fall in the wanted span. */
	private function years( int $from, int $to, DocumentMatches $matches ): array {
		$start = $matches->document->year_start();
		$end   = $matches->document->year_end();
		if ( null === $start && null === $end ) {
			return array();
		}
		$start = $start ?? $end;
		$end   = $end ?? $start;
		// The memory's own years must lie inside the rule's years. A memory dated "1900 to 2021"
		// says nothing about any one year, so it does not count as 1957.
		return ( $start >= $from && $end <= $to ) ? array( $start . '-' . $end ) : array();
	}

	/**
	 * @param Hit[] $hits
	 * @param Hit[] $ruling_out
	 * @return Hit[]
	 */
	private function without_ruled_out( array $hits, array $ruling_out ): array {
		if ( ! $ruling_out || ! $hits ) {
			return $hits;
		}
		$by_field = array();
		foreach ( $ruling_out as $word ) {
			$by_field[ $word->field ][] = $word;
		}
		return array_values(
			array_filter(
				$hits,
				function ( Hit $hit ) use ( $by_field ): bool {
					foreach ( $by_field[ $hit->field ] ?? array() as $word ) {
						if ( $hit->gap_to( $word ) <= $this->exclusion_distance ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}
}
