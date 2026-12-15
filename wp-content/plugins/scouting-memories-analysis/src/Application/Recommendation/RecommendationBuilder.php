<?php
namespace ScoutingMemories\Analysis\Application\Recommendation;

use ScoutingMemories\Analysis\Application\Coverage\CollectionMembers;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidatePlacement;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidateScorer;
use ScoutingMemories\Analysis\Domain\Recommendation\DisplayName;
use ScoutingMemories\Analysis\Domain\Recommendation\Overlap;
use ScoutingMemories\Analysis\Domain\Recommendation\PhraseNesting;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Domain\Text\FieldFlags;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Domain\Text\PluralFolder;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CooccurrenceStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\EverydayWordStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\SubjectValueStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out the candidate subjects of a scan and stores their recommendations.
 *
 * One job: from the phrases a scan counted, choose the ones that could be a subject, and
 * for each store what the shared contract asks for (section 5.5): a subject or a narrower
 * term, a draft rule, and a discovery card with the place it belongs.
 *
 * How a phrase becomes a candidate:
 *  1. Enough PUBLIC memories name it in the title or the Subject field (3; or 2 when a
 *     person typed it as a Subject value or it is an approved subject).
 *  2. It is not in more than a quarter of the public memories (too general to be a subject).
 *  3. A plural and its singular are one candidate.
 *  4. It is not just a piece of a longer phrase.
 * Then each candidate is compared with what exists (the index, the terms, the collections),
 * scored, and placed. Memories the public may not see are never counted.
 *
 * When an approved subject of the dictionary already covers a candidate (shared contract
 * 5.6), its recommendations name that subject: the entry and the rule carry its key, the
 * card is fed by its term, and the card lists subjects when that subject has approved
 * subjects under it.
 */
final class RecommendationBuilder {

	private const SAMPLE_SIZE = 20;

	/** The dictionary is read in pages of this size, and no more than this many pages. */
	private const VOCABULARY_PAGE  = 100;
	private const VOCABULARY_PAGES = 50;

	public function __construct(
		private TermQueries $terms,
		private RecommendationRepository $recommendations,
		private SubjectValueStore $subject_values,
		private CooccurrenceStore $together,
		private ExistingTerms $existing,
		private ScoutingFormsIndex $index,
		private CollectionMembers $members,
		private MemoryReader $reader,
		private Normalizer $normalizer,
		private ProposalFactory $proposals,
		private EverydayWordStore $everyday,
		private TaxonomyVocabulary $vocabulary
	) {}

	/**
	 * @param array<string,mixed> $run The scan's row.
	 * @return int How many recommendations were stored.
	 */
	public function build( array $run ): int {
		$run_id     = (int) $run['id'];
		$settings   = array_merge( Config::candidates(), (array) $run['settings'] );
		$all_public = max( 2, (int) $run['public_documents'] );

		$candidates = $this->choose( $run_id, $settings, $all_public );
		if ( ! $candidates ) {
			return 0;
		}

		// "Belongs with" is judged on the memories that NAME a phrase in the title or the
		// Subject field. Judged on PDF text too, every subject would belong with "meeting".
		$strength = array();
		$naming   = array();
		foreach ( $candidates as $phrase => $candidate ) {
			$strength[ $phrase ] = count( $candidate['primary'] );
			$naming[ $phrase ]   = $candidate['primary'];
		}
		// The approved subject that already covers a candidate: phrase => its key ('' for none).
		$covering = array_map( array( self::class, 'covered_by' ), $candidates );
		$approved = $this->approved_subjects( array_values( array_filter( $covering ) ) );
		// The key the dictionary knows a candidate by: the approved subject's, or its own.
		$dictionary_key = static fn( string $phrase ): string => '' !== ( $covering[ $phrase ] ?? '' ) ? $covering[ $phrase ] : ProposalFactory::entry_key( $phrase );

		$parents  = PhraseNesting::parents( $strength );
		$related  = PhraseNesting::related( array_diff_key( $naming, $parents ), (float) $settings['related_share'] );
		$narrower = array();
		foreach ( $parents as $phrase => $parent ) {
			$narrower[ $parent ][] = $phrase;
		}

		$index_names   = $this->index_names();
		$categories    = array_flip( Config::category_names() );
		$collections   = $this->members->published( $run_id );
		$compare_with  = array_values( array_diff( $this->reader->taxonomies(), array( 'category' ), array_values( Config::year_taxonomies() ) ) );
		$texts         = $this->texts( $candidates );
		$stored        = 0;
		$cards         = array();

		foreach ( $candidates as $phrase => $candidate ) {
			$phrase    = (string) $phrase;
			$memories  = $candidate['memories'];
			$primary   = $candidate['primary'];
			$secondary = array_diff_key( $memories, $primary );
			$holding   = count( $memories ) + (int) $candidate['row']['public_passing_documents'];
			$typed     = count( array_filter( $memories, static fn( array $pair ): bool => 0 !== ( $pair[1] & FieldFlags::TYPED ) ) );

			// What exists already.
			$overlapping  = array();
			$term_overlap = array();
			$same_term    = false;
			foreach ( $this->existing->sharing( array_keys( $memories ), $compare_with, 3 ) as $term ) {
				$share          = Overlap::share( count( $memories ), (int) $term['memories'], (int) $term['shared'] );
				$term['share']  = $share;
				$overlapping[]  = $term;
				$term_overlap[] = array(
					'taxonomy'         => (string) $term['taxonomy'],
					'slug'             => (string) $term['slug'],
					'shared_documents' => (int) $term['shared'],
				);
				// The term of the approved subject that covers this very candidate is the
				// candidate itself, not "something else that exists".
				$own_term      = '' !== $covering[ $phrase ] && ProposalFactory::TAXONOMY === (string) $term['taxonomy'] && $covering[ $phrase ] === (string) $term['slug'];
				$same_term     = $same_term || ( ! $own_term && $share >= (float) $settings['duplicate_term_overlap'] );
			}
			$overlap         = array();
			$same_collection = false;
			foreach ( $collections as $collection ) {
				$shared = MemorySets::shared( $memories, $collection['set'] );
				if ( $shared > 0 ) {
					$overlap[]       = array(
						'collection_id'    => $collection['collection_id'],
						'shared_documents' => $shared,
					);
					// Both sizes count, to tell "the same memories" from a wide collection that happens to hold these too.
					$same_collection = $same_collection || MemorySets::share( $memories, $collection['set'] ) >= (float) $settings['duplicate_collection_overlap'];
				}
			}
			$in_index = isset( $index_names[ $phrase ] );

			$sample = array_slice( array_merge( self::most_repeated( $primary ), self::most_repeated( $secondary ) ), 0, self::SAMPLE_SIZE );
			$name   = DisplayName::from( $phrase, $this->texts_of( $texts, array_keys( $primary ) ) );

			$scored = CandidateScorer::score(
				array(
					'public_memories'     => $holding,
					'primary'             => count( $primary ),
					'secondary'           => count( $secondary ),
					'all_public_memories' => $all_public,
					'is_subject_value'    => $candidate['is_subject_value'],
					'in_index'            => $in_index,
					'same_as_term'        => $same_term,
					'same_as_collection'  => $same_collection,
				)
			);

			$placement = CandidatePlacement::decide(
				array(
					'in_index'     => $in_index,
					'is_category'  => isset( $categories[ $phrase ] ),
					'is_duplicate' => $same_term || $same_collection,
					'has_parent'   => isset( $parents[ $phrase ] ),
					'is_related'   => isset( $related[ $phrase ] ),
					'primary'      => count( $primary ),
					'score'        => $scored['score'],
				),
				array(
					'card_minimum'         => (int) $settings['card_minimum'],
					'primary_card_minimum' => (int) $settings['primary_card_minimum'],
				)
			);

			$signals = array(
				'public_documents'    => $holding,
				'primary_documents'   => count( $primary ),
				'secondary_documents' => count( $secondary ),
				'registry_available'  => $in_index,
				'reliability'         => (int) round( 100 * $typed / max( 1, $holding ) ),
				// Shared contract 5.5: collections first, then existing terms.
				'overlap'             => array_merge( $overlap, $term_overlap ),
			);

			$evidence_terms = array( self::evidence_term( $candidate['row'] ) );
			foreach ( $candidate['variants'] as $variant ) {
				$evidence_terms[] = self::evidence_term( $variant );
			}
			foreach ( array_slice( $narrower[ $phrase ] ?? array(), 0, 10 ) as $inside ) {
				$evidence_terms[] = self::evidence_term( $candidates[ $inside ]['row'] );
			}
			$evidence = array(
				'terms'           => $evidence_terms,
				'sample_post_ids' => $sample,
			);

			$supporting = array();
			foreach ( $this->together->partners( $run_id, (int) $candidate['row']['id'], 15 ) as $partner ) {
				if ( ! PhraseNesting::contains( $partner['term'], $phrase ) && ! PhraseNesting::contains( $phrase, $partner['term'] ) && PluralFolder::key( $partner['term'] ) !== PluralFolder::key( $phrase ) ) {
					$supporting[] = $partner['term'];
				}
			}
			$supporting = array_slice( $supporting, 0, 5 );
			$aliases    = array_map( static fn( array $variant ): string => (string) $variant['term'], $candidate['variants'] );
			$key        = ProposalFactory::entry_key( $phrase );
			$parent     = $parents[ $phrase ] ?? '';
			// Contract 5.6: an approved subject that covers the candidate is the one named.
			$subject      = (string) $covering[ $phrase ];
			$subject_is   = $approved[ $subject ] ?? array(
				'name'         => '',
				'parent'       => '',
				'has_narrower' => false,
			);
			$entry_parent = '' !== $subject ? $subject_is['parent'] : ( '' === $parent ? '' : $dictionary_key( $parent ) );

			$details = array(
				'phrase'            => $phrase,
				'term_id'           => (int) $candidate['row']['id'],
				// The phrase and the plural or singular counted with it: the candidate's memories are those of all of them.
				'term_ids'          => array_merge( array( (int) $candidate['row']['id'] ), array_map( static fn( array $variant ): int => (int) $variant['id'], $candidate['variants'] ) ),
				'placement'         => $placement,
				'score_parts'       => $scored['parts'],
				'parent_phrase'     => $parent,
				'parent_key'        => '' === $parent ? '' : ProposalFactory::entry_key( $parent ),
				'related_to'        => $related[ $phrase ] ?? '',
				'narrower'          => $narrower[ $phrase ] ?? array(),
				'other_spellings'   => $aliases,
				'pieces'            => $candidate['pieces'],
				'found_with'        => $supporting,
				'overlapping_terms' => $overlapping,
				'index_match'       => $in_index ? $index_names[ $phrase ] : null,
				'approved_subject'  => $subject,
				'approved_subject_name'         => $subject_is['name'],
				'approved_subject_has_narrower' => $subject_is['has_narrower'],
				'passing_mentions'  => max( 0, $holding - count( $memories ) ),
				'is_subject_value'  => $candidate['is_subject_value'],
			);

			// A new subject and a rule are only worth proposing when the phrase is not already
			// covered by the index, a category, a term or a collection.
			if ( ! in_array( $placement, array( 'index_entry', 'filter', 'duplicate_candidate' ), true ) ) {
				$this->recommendations->add(
					$run_id,
					'' === $parent ? 'subject' : 'taxonomy_term',
					$key,
					$name,
					$scored['score'],
					$signals,
					$evidence,
					$this->proposals->dictionary_entry( $phrase, '' !== $subject_is['name'] ? $subject_is['name'] : $name, $entry_parent, $aliases, $supporting, sprintf( 'Scouting Memories Analysis, scan %d', $run_id ), $subject ),
					$details
				);
				$this->recommendations->add(
					$run_id,
					'classification_rule',
					$key,
					$name,
					$scored['score'],
					$signals,
					$evidence,
					$this->proposals->rule( $phrase, array_merge( array( $phrase ), $aliases ), $subject ),
					$details
				);
				$stored += 2;
			}

			$cards[ $phrase ] = $this->recommendations->add(
				$run_id,
				'discovery_card',
				$key,
				$name,
				$scored['score'],
				$signals,
				$evidence,
				// Covered by an approved subject: the card lists subjects when that subject has
				// approved subjects under it. Otherwise: when narrower candidates sit inside it.
				$this->proposals->collection( $phrase, $name, $placement, '' !== $subject ? $subject_is['has_narrower'] : ! empty( $narrower[ $phrase ] ), count( $memories ), $subject ),
				$details
			);
			++$stored;
		}

		// A card that belongs inside another recommended card names that card (contract 5.6).
		foreach ( $parents as $phrase => $parent ) {
			if ( isset( $cards[ $phrase ], $cards[ $parent ] ) ) {
				$this->recommendations->set_parent_card( $cards[ $phrase ], $cards[ $parent ] );
			}
		}

		return $stored;
	}

	/**
	 * The key of the approved subject that covers a candidate: the one marked on its own
	 * phrase, or on a plural or singular that was folded into it. '' when none.
	 *
	 * @param array{row:array<string,mixed>,variants:array<int,array<string,mixed>>} $candidate
	 */
	private static function covered_by( array $candidate ): string {
		foreach ( array_merge( array( $candidate['row'] ), $candidate['variants'] ) as $row ) {
			if ( '' !== (string) ( $row['matched_entry_key'] ?? '' ) ) {
				return (string) $row['matched_entry_key'];
			}
		}
		return '';
	}

	/**
	 * What the dictionary says about the approved subjects that cover candidates: the
	 * name, the subject it sits inside, and whether approved subjects sit inside it.
	 *
	 * @param string[] $entry_keys
	 * @return array<string,array{name:string,parent:string,has_narrower:bool}>
	 */
	private function approved_subjects( array $entry_keys ): array {
		$wanted = array_fill_keys( $entry_keys, true );
		if ( ! $wanted ) {
			return array();
		}
		$found   = array();
		$parents = array();
		for ( $page = 0; $page < self::VOCABULARY_PAGES; $page++ ) {
			$entries = $this->vocabulary->approved( self::VOCABULARY_PAGE, $page * self::VOCABULARY_PAGE );
			if ( ! $entries ) {
				break;
			}
			foreach ( $entries as $entry ) {
				$key    = (string) $entry['entry_key'];
				$inside = (string) ( $entry['parent_entry_key'] ?? '' );
				if ( '' !== $inside ) {
					$parents[ $inside ] = true;
				}
				if ( isset( $wanted[ $key ] ) ) {
					$found[ $key ] = array(
						'name'         => (string) ( $entry['canonical_name'] ?? '' ),
						'parent'       => $inside,
						'has_narrower' => false,
					);
				}
			}
			if ( count( $entries ) < self::VOCABULARY_PAGE ) {
				break;
			}
		}
		foreach ( $found as $key => $subject ) {
			$found[ $key ]['has_narrower'] = isset( $parents[ $key ] );
		}
		return $found;
	}

	/**
	 * Steps 1 to 4 of the class comment.
	 *
	 * @param array<string,mixed> $settings
	 * @return array<string,array{row:array<string,mixed>,memories:array<int,array{0:int,1:int}>,primary:array<int,array{0:int,1:int}>,variants:array<int,array<string,mixed>>,pieces:string[],is_subject_value:bool}>
	 */
	private function choose( int $run_id, array $settings, int $all_public ): array {
		$typed_as_subject = array();
		foreach ( $this->subject_values->all( $run_id ) as $value ) {
			$typed_as_subject[ $this->normalizer->phrase( $value['plain'] ) ] = true;
		}

		$rows = $this->terms->possible_subjects(
			$run_id,
			min( (int) $settings['min_primary'], (int) $settings['min_primary_curated'] ),
			(int) $settings['max_candidates'] * 4
		);

		$general = Config::general_words();
		// Words a historian set aside in the Laboratory: a plural counts with its singular.
		$set_aside = array();
		foreach ( $this->everyday->phrases() as $word ) {
			$set_aside[ PluralFolder::key( $word ) ] = true;
		}
		$kept = array();
		foreach ( $rows as $row ) {
			$phrase     = (string) $row['term'];
			$is_subject = isset( $typed_as_subject[ $phrase ] );
			$curated    = $is_subject || '' !== $row['matched_entry_key'];
			if ( $row['primary_public'] < (int) ( $curated ? $settings['min_primary_curated'] : $settings['min_primary'] ) ) {
				continue;
			}
			if ( $row['public_document_frequency'] / $all_public > (float) $settings['max_document_share'] ) {
				continue;
			}
			if ( isset( $general[ $phrase ] ) ) {
				continue; // "annual", "first", "white": says when or what kind, not what a memory is about.
			}
			if ( isset( $set_aside[ PluralFolder::key( $phrase ) ] ) ) {
				continue; // A historian said: an everyday word, not a subject.
			}
			$kept[ $phrase ] = array(
				'row'              => $row,
				'memories'         => array(),
				'primary'          => array(),
				'variants'         => array(),
				'pieces'           => array(),
				'is_subject_value' => $is_subject,
			);
		}
		if ( ! $kept ) {
			return array();
		}

		$by_id = array();
		foreach ( $kept as $phrase => $candidate ) {
			$by_id[ (int) $candidate['row']['id'] ] = $phrase;
		}
		foreach ( $this->terms->public_memories( $run_id, array_keys( $by_id ) ) as $term_id => $memories ) {
			$kept[ $by_id[ $term_id ] ]['memories'] = $memories;
		}

		// A plural and its singular are one candidate: the one more memories name leads.
		$groups = array();
		foreach ( $kept as $phrase => $candidate ) {
			$groups[ PluralFolder::key( (string) $phrase ) ][] = (string) $phrase;
		}
		foreach ( $groups as $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}
			usort(
				$group,
				static fn( string $a, string $b ): int => array( $kept[ $b ]['row']['primary_public'], strlen( $a ), $a ) <=> array( $kept[ $a ]['row']['primary_public'], strlen( $b ), $b )
			);
			$lead = array_shift( $group );
			foreach ( $group as $other ) {
				foreach ( $kept[ $other ]['memories'] as $post_id => $pair ) {
					$mine                               = $kept[ $lead ]['memories'][ $post_id ] ?? array( 0, 0 );
					$kept[ $lead ]['memories'][ $post_id ] = array( $mine[0] + $pair[0], $mine[1] | $pair[1] );
				}
				$kept[ $lead ]['variants'][]        = $kept[ $other ]['row'];
				$kept[ $lead ]['is_subject_value']  = $kept[ $lead ]['is_subject_value'] || $kept[ $other ]['is_subject_value'];
				unset( $kept[ $other ] );
			}
		}

		// Together, a plural and its singular can be in too many memories to be a subject.
		foreach ( $kept as $phrase => $candidate ) {
			if ( $candidate['variants'] && count( $candidate['memories'] ) / $all_public > (float) $settings['max_document_share'] ) {
				unset( $kept[ $phrase ] );
			}
		}

		$named = array();
		foreach ( $kept as $phrase => $candidate ) {
			$kept[ $phrase ]['primary'] = array_filter( $candidate['memories'], static fn( array $pair ): bool => FieldFlags::is_primary( $pair[1] ) );
			$named[ $phrase ]           = $kept[ $phrase ]['primary'];
		}

		// A phrase that is only a piece of a longer one is not a subject of its own.
		$pieces = PhraseNesting::pieces( $named, (float) $settings['fragment_share'] );
		foreach ( $pieces as $piece => $whole ) {
			if ( isset( $kept[ $whole ] ) && ! isset( $pieces[ $whole ] ) ) {
				$kept[ $whole ]['pieces'][] = (string) $piece;
			}
		}
		foreach ( array_keys( $pieces ) as $piece ) {
			unset( $kept[ $piece ] );
		}

		uasort(
			$kept,
			static fn( array $a, array $b ): int => array( count( $b['primary'] ), $b['row']['best_tfidf'], $a['row']['term'] ) <=> array( count( $a['primary'] ), $a['row']['best_tfidf'], $b['row']['term'] )
		);
		return array_slice( $kept, 0, (int) $settings['max_candidates'], true );
	}

	/**
	 * The names the index and the place terms already hold, as counted phrases.
	 *
	 * @return array<string,array{kind:string,ref:string,name:string}>
	 */
	private function index_names(): array {
		$names = array();
		foreach ( $this->index->all() as $record ) {
			$phrase = $this->normalizer->phrase( $record['name'] );
			if ( '' === $phrase ) {
				continue;
			}
			$names[ $phrase ] ??= $record;
			// A lodge is often named without the word "lodge".
			if ( 'lodge' === $record['kind'] && str_ends_with( $phrase, ' lodge' ) ) {
				$names[ substr( $phrase, 0, -6 ) ] ??= $record;
			}
		}
		foreach ( $this->existing->names( array_values( array_intersect( Config::place_kinds(), $this->reader->taxonomies() ) ) ) as $term ) {
			$readable = ScoutingFormsIndex::readable( $term['name'] );
			$phrase   = $this->normalizer->phrase( $readable );
			if ( '' !== $phrase && substr_count( $phrase, ' ' ) > 0 ) {
				$names[ $phrase ] ??= array(
					'kind' => $term['taxonomy'],
					'ref'  => '',
					'name' => $readable,
				);
			}
		}
		return $names;
	}

	/**
	 * The titles and Subject values of the memories that name each candidate, to find how
	 * the archive spells it.
	 *
	 * @param array<string,array<string,mixed>> $candidates
	 * @return array<int,string[]> Post number => its title and Subject values.
	 */
	private function texts( array $candidates ): array {
		$wanted = array();
		foreach ( $candidates as $candidate ) {
			foreach ( array_slice( array_keys( $candidate['primary'] ), 0, self::SAMPLE_SIZE ) as $post_id ) {
				$wanted[ (int) $post_id ] = true;
			}
		}
		$texts = array();
		foreach ( array_chunk( array_keys( $wanted ), 500 ) as $piece ) {
			foreach ( $this->reader->read( $piece ) as $post_id => $record ) {
				$texts[ $post_id ] = array_merge( array( $record->document->title ), $record->document->subject );
			}
		}
		return $texts;
	}

	/**
	 * @param array<int,string[]> $texts
	 * @param int[]               $post_ids
	 * @return string[]
	 */
	private function texts_of( array $texts, array $post_ids ): array {
		$out = array();
		foreach ( array_slice( $post_ids, 0, self::SAMPLE_SIZE ) as $post_id ) {
			$out = array_merge( $out, $texts[ $post_id ] ?? array() );
		}
		return $out;
	}

	/**
	 * Post numbers, the memories that repeat the phrase most first.
	 *
	 * @param array<int,array{0:int,1:int}> $memories
	 * @return int[]
	 */
	private static function most_repeated( array $memories ): array {
		$ids = array_keys( $memories );
		usort( $ids, static fn( int $a, int $b ): int => array( $memories[ $b ][0], $a ) <=> array( $memories[ $a ][0], $b ) );
		return $ids;
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{term:string,document_frequency:int,tfidf:float}
	 */
	private static function evidence_term( array $row ): array {
		return array(
			'term'               => (string) $row['term'],
			'document_frequency' => (int) $row['public_document_frequency'],
			'tfidf'              => (float) $row['best_tfidf'],
		);
	}
}
