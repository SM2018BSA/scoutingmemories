<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Application\Coverage\CollectionMembers;
use ScoutingMemories\Analysis\Application\Coverage\SetResolver;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Breakdown;
use ScoutingMemories\Analysis\Domain\Coverage\Concentration;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Hierarchy\SiblingOverlap;
use ScoutingMemories\Analysis\Domain\Hierarchy\Verdict;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ManualStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Settings;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out the recommended hierarchy of a scan and keeps it.
 *
 * One job: examine every line of config/hierarchy-candidates.php and every line a historian
 * wrote, add what the numbers themselves call for (a card of its own for a name that
 * dominates its kind, the scan's own strongest candidates, and an account of the memories
 * with no council, camp or lodge), work out what the lines under one parent share, and
 * write the tree, parents first. It reads this plugin's own tables and writes only the
 * recommendations table. It can be done again at any time for a finished scan: what a
 * person decided is kept by the line's key and written back onto the new lines.
 *
 * The rules (each in a class of its own, see Domain\Hierarchy and Domain\Coverage):
 *   Verdict         recommended, not enough yet, or data that is missing
 *   GroupingRule    when names may be put in groups
 *   SiblingOverlap  two lines under one parent that are much the same are flagged
 *   Concentration   a name that dominates its kind gets a card of its own
 *   Presentation    how the page would be shown
 */
final class HierarchyBuilder {

	public const ACCOUNT = 'account-unplaced';

	/** @var array<string,array<string,mixed>> Key => node. */
	private array $nodes = array();

	/** @var array<string,string[]> Parent key ('' for the top) => keys of the lines under it, in order. */
	private array $children = array();

	public function __construct(
		private CandidateExaminer $examiner,
		private SetResolver $sets,
		private CoverageStore $coverage,
		private HierarchyStore $store,
		private RecommendationRepository $recommendations,
		private ManualStore $manual,
		private CollectionMembers $members,
		private TermQueries $phrases,
		private ProposalFactory $proposals,
		private Settings $settings
	) {}

	/** @param array<string,mixed> $run The scan's row. */
	public function build( array $run ): void {
		$run_id         = (int) $run['id'];
		$rules          = Config::hierarchy();
		$smallest       = $this->settings->smallest_sub_collection();
		$this->nodes    = array();
		$this->children = array();
		$this->sets->load( $run_id );

		foreach ( Config::hierarchy_candidates() as $line ) {
			$this->walk( (array) $line, null, $smallest );
		}
		foreach ( $this->manual->all() as $written ) {
			$this->walk( self::manual_line( $written ), $this->nodes[ $written['parent_key'] ] ?? null, $smallest );
		}
		$this->featured( $run_id, $smallest );
		$this->found_by_the_scan( $run_id, $rules, $smallest );
		$this->cards();
		$this->present();
		$this->compare( $run_id, $rules );

		$this->store->clear( $run_id );
		$ids = array();
		foreach ( $this->in_order() as $position => $key ) {
			$ids[ $key ] = $this->store->add( $run_id, $key, $this->row( $this->nodes[ $key ], $position, $ids, $rules, $smallest ) );
		}
		$this->store->add( $run_id, self::ACCOUNT, $this->account( $run_id, $rules ) );
		$this->store->apply_decisions( $run_id );
	}

	/** Examines a line and the lines under it. */
	private function walk( array $line, ?array $parent, int $smallest ): void {
		$under = (array) ( $line['children'] ?? array() );
		unset( $line['children'] );
		$node          = $this->examiner->examine( $line, $parent, $smallest );
		$node['depth'] = $parent ? (int) $parent['depth'] + 1 : 0;
		$this->add( $node );
		if ( 'series' === $node['examine'] && Verdict::RECOMMENDED === $node['verdict'] ) {
			foreach ( $this->examiner->editions( $node, $smallest ) as $edition ) {
				$edition['depth'] = $node['depth'] + 1;
				$this->add( $edition );
			}
		}
		foreach ( $under as $child ) {
			$this->walk( (array) $child, $node, $smallest );
		}
	}

	private function add( array $node, bool $first = false ): void {
		$this->nodes[ $node['key'] ]             = $node;
		$this->children[ $node['parent_key'] ] ??= array();
		if ( $first ) {
			array_unshift( $this->children[ $node['parent_key'] ], $node['key'] );
			return;
		}
		$this->children[ $node['parent_key'] ][] = $node['key'];
	}

	/**
	 * A card of its own for a name that holds a large share of the memories of its kind, so
	 * that it does not crowd out the other names.
	 */
	private function featured( int $run_id, int $smallest ): void {
		$rules   = Config::coverage();
		$leaders = array();
		foreach ( array( 'council', 'camp', 'lodge' ) as $kind ) {
			$parent = $this->home_of( $kind );
			$names  = $this->sets->names( $kind );
			$all    = MemorySets::distinct( $names );
			if ( null === $parent || $all < 1 ) {
				continue;
			}
			foreach ( Concentration::leaders( $names, $all, $rules['concentration_share'] ) as $name_key => $share ) {
				$row   = $this->coverage->find( $run_id, $kind, (string) $name_key );
				$set   = $names[ $name_key ];
				$terms = array();
				foreach ( $this->sets->slugs_of( $kind, (string) $name_key ) as $slug ) {
					$terms[] = array(
						'taxonomy' => $kind,
						'slug'     => $slug,
					);
				}
				$node              = $this->examiner->examine(
					array(
						'key'     => 'featured-' . $kind . '-' . ProposalFactory::entry_key( (string) $name_key ),
						'title'   => ProposalFactory::title_case( (string) ( $row['label'] ?? $name_key ) ),
						'examine' => 'featured',
						'inherit' => false,
					),
					$this->nodes[ $parent ],
					$smallest
				);
				$node['depth']     = (int) $this->nodes[ $parent ]['depth'] + 1;
				$node['what']      = Presentation::IS_ONE;
				$node['set']       = $set;
				$node['scope']     = $set;
				$node['featured']  = true;
				$node['source']    = array(
					'terms'       => $terms,
					'match'       => 'any',
					'entity_type' => '',
				);
				$node['verdict']   = Verdict::of( count( $set ), null, $smallest );
				$node['reasons'][] = sprintf(
					'%1$s of the %2$s public memories that carry a %3$s carry this one (%4$d%%). On a card of its own it does not crowd out the other %3$ss.',
					number_format( count( $set ) ),
					number_format( $all ),
					$kind,
					(int) round( 100 * $share )
				);
				$node['reasons'][] = 'It needs no new tagging: the memories already carry this term.';
				$this->add( $node, true );
				$leaders[ $node['key'] ] = $set;
			}
		}
		$together = Concentration::together( array_values( $leaders ), $rules['together_share'] );
		if ( $together > 0 ) {
			$names = array_map( fn( string $key ): string => $this->nodes[ $key ]['title'], array_keys( $leaders ) );
			foreach ( array_keys( $leaders ) as $key ) {
				$this->nodes[ $key ]['reasons'][] = sprintf( '%s public memories carry %s together. These cards would show largely the same memories.', number_format( $together ), self::list_in_words( $names ) );
			}
		}
	}

	/** The line a featured name of a kind sits under: the line of that kind's names, or the parent of the first line about the kind. */
	private function home_of( string $kind ): ?string {
		$first = null;
		foreach ( $this->nodes as $key => $node ) {
			if ( $kind !== $node['entity_type'] ) {
				continue;
			}
			if ( 'names' === $node['examine'] ) {
				return (string) $key;
			}
			$first ??= '' !== $node['parent_key'] ? $node['parent_key'] : null;
		}
		return $first;
	}

	/** The scan's own strongest candidates that no examined line covers. */
	private function found_by_the_scan( int $run_id, array $rules, int $smallest ): void {
		if ( $rules['also_found'] < 1 ) {
			return;
		}
		$covered = array();
		foreach ( $this->nodes as $node ) {
			foreach ( array_keys( array_filter( (array) $node['found'] ) ) as $phrase ) {
				$covered[ (string) $phrase ] = true;
			}
		}
		$cards = $this->recommendations->page(
			$run_id,
			array(
				'type'  => 'discovery_card',
				'limit' => 500,
			)
		)['rows'];
		$added = 0;
		foreach ( $cards as $card ) {
			if ( $added >= $rules['also_found'] ) {
				break;
			}
			if ( 'primary' !== $card['placement'] ) {
				continue;
			}
			$phrases = array_merge( array( (string) ( $card['details']['phrase'] ?? '' ) ), array_map( 'strval', (array) ( $card['details']['other_spellings'] ?? array() ) ) );
			$phrases = array_values( array_filter( $phrases, 'strlen' ) );
			if ( ! $phrases || array_intersect_key( array_flip( $phrases ), $covered ) ) {
				continue;
			}
			$node = $this->examiner->examine(
				array(
					'key'       => 'found-' . $card['subject_key'],
					'title'     => (string) $card['title'],
					'examine'   => 'phrases',
					'phrases'   => $phrases,
					'entry_key' => (string) ( $card['proposal']['source']['terms'][0]['slug'] ?? $card['subject_key'] ),
				),
				null,
				$smallest
			);
			if ( Verdict::RECOMMENDED !== $node['verdict'] || $this->is_much_the_same( $node['set'], $rules['much_the_same_share'] ) ) {
				continue;
			}
			$node['depth']   = 0;
			$node['section'] = 'found';
			$node['verdict'] = Verdict::SEEN;
			$node['reasons'] = array(
				sprintf( '%s public memories name it in the title or the Subject field, and no line above covers it (score %d on the tab Candidates).', number_format( count( $node['set'] ) ), (int) $card['score'] ),
				'It is not recommended: how often a word is met is no reason for a collection. If it is a subject of Scouting history, add it with "Add a recommendation of my own".',
			);
			$this->add( $node );
			++$added;
		}
	}

	/** True when a recommended line already holds much the same memories. */
	private function is_much_the_same( array $set, float $share ): bool {
		foreach ( $this->nodes as $node ) {
			if ( Verdict::RECOMMENDED === $node['verdict'] && $node['set'] && MemorySets::share( $set, $node['set'] ) >= $share ) {
				return true;
			}
		}
		return false;
	}

	/** A card with no memories of its own stands for the recommended lines under it. Deepest first. */
	private function cards(): void {
		foreach ( array_reverse( array_keys( $this->nodes ) ) as $key ) {
			$node  = $this->nodes[ $key ];
			$under = $this->recommended_under( (string) $key );
			$sets  = array_map( fn( string $child ): array => $this->nodes[ $child ]['set'], $under );
			if ( 'card' === $node['examine'] && ! $node['own_memories'] ) {
				$node['set']       = MemorySets::any( $sets );
				$node['verdict']   = $under ? Verdict::RECOMMENDED : Verdict::NOT_ENOUGH;
				$node['reasons'][] = $under
					? sprintf( 'It leads to %s recommended %s.', number_format( count( $under ) ), 1 === count( $under ) ? 'collection' : 'collections' )
					: 'No collection under it is supported by the archive yet.';
			}
			if ( $under ) {
				$node['under'] = array(
					'lines'    => count( $under ),
					'distinct' => MemorySets::distinct( $sets ),
					'added_up' => (int) array_sum( array_map( 'count', $sets ) ),
				);
			}
			$this->nodes[ $key ] = $node;
		}
	}

	/** @return string[] The keys of the recommended lines directly under a line. */
	private function recommended_under( string $key ): array {
		return array_values( array_filter( $this->children[ $key ] ?? array(), fn( string $child ): bool => Verdict::RECOMMENDED === $this->nodes[ $child ]['verdict'] ) );
	}

	/** Where each line sits and how its page would be shown. */
	private function present(): void {
		foreach ( $this->nodes as $key => $node ) {
			// A card for one dominating name is shown as a featured card in any mode: it is no collection to navigate to.
			$has_children = (bool) array_filter( $this->recommended_under( (string) $key ), fn( string $child ): bool => empty( $this->nodes[ $child ]['featured'] ) );
			if ( in_array( $node['examine'], array( 'grouping', 'registry_fact' ), true ) ) {
				$placement = 'grouping';
			} else {
				$placement = 0 === $node['depth'] ? 'primary' : ( 1 === $node['depth'] ? 'secondary' : 'nested' );
			}
			$mode = Presentation::choose( $node['what'], $has_children, ! empty( $node['has_grouping'] ), $node['own_memories'] );
			if ( '' !== $node['presentation'] && Presentation::is_allowed( $node['presentation'], 'primary' === $placement ) ) {
				$mode = $node['presentation'];
			}
			if ( Presentation::GROUPED_DIRECTORY === $mode && 'names' === $node['examine'] ) {
				$this->nodes[ $key ]['source']['group_by']    = 'state';
				$this->nodes[ $key ]['source']['group_order'] = 'name';
			}
			$this->nodes[ $key ]['placement']    = $placement;
			$this->nodes[ $key ]['presentation'] = $mode;
		}
	}

	/** What the lines under one parent share, and what each line shares with a published collection. */
	private function compare( int $run_id, array $rules ): void {
		foreach ( $this->children as $keys ) {
			$sets = array();
			foreach ( $keys as $key ) {
				if ( Verdict::RECOMMENDED === $this->nodes[ $key ]['verdict'] && $this->nodes[ $key ]['set'] ) {
					$sets[ $key ] = $this->nodes[ $key ]['set'];
				}
			}
			foreach ( SiblingOverlap::of( $sets, $rules['much_the_same_share'] ) as $key => $others ) {
				$this->nodes[ $key ]['siblings'] = array_map(
					fn( array $other ): array => $other + array( 'title' => $this->nodes[ $other['key'] ]['title'] ),
					array_slice( $others, 0, 8 )
				);
			}
		}
		foreach ( $this->members->published( $run_id ) as $collection ) {
			$theirs = $collection['set'];
			foreach ( $this->nodes as $key => $node ) {
				// The same collection: it has the line's name, or it lists the line's one subject and nothing else.
				$subject   = (array) ( $node['source']['terms'] ?? array() );
				$same_name = 0 === strcasecmp( trim( $collection['title'] ), trim( $node['title'] ) )
					|| ( 1 === count( $subject ) && ProposalFactory::TAXONOMY === ( $subject[0]['taxonomy'] ?? '' ) && empty( $node['source']['conditions'] ) && array( $subject[0] ) === array_values( (array) $collection['terms'] ) );
				$shared    = MemorySets::shared( $node['set'], $theirs );
				if ( $same_name ) {
					$this->nodes[ $key ]['exists_as'] = array(
						'collection_id' => $collection['collection_id'],
						'title'         => $collection['title'],
					);
				}
				if ( $shared > 0 || $same_name ) {
					$this->nodes[ $key ]['published'][] = array(
						'collection_id' => $collection['collection_id'],
						'title'         => $collection['title'],
						'memories'      => count( $theirs ),
						'shared'        => $shared,
						'share'         => round( MemorySets::share( $node['set'], $theirs ), 2 ),
					);
				}
			}
		}
	}

	/** @return string[] Every key, a parent before the lines under it. */
	private function in_order(): array {
		$order = array();
		$visit = function ( string $parent ) use ( &$visit, &$order ): void {
			foreach ( $this->children[ $parent ] ?? array() as $key ) {
				$order[] = $key;
				$visit( $key );
			}
		};
		$visit( '' );
		// A line whose parent is gone (a historian's line under a line that is no longer examined) goes to the top.
		foreach ( array_keys( $this->nodes ) as $key ) {
			if ( ! in_array( (string) $key, $order, true ) ) {
				$this->nodes[ $key ]['parent_key'] = '';
				$order[]                           = (string) $key;
			}
		}
		return $order;
	}

	/**
	 * A line as it is kept: the contract's recommendation (5.5) with a collection
	 * recommendation (5.6), and this plugin's own notes for the screen.
	 *
	 * @param array<string,mixed> $node
	 * @param array<string,int>   $ids  Key => the number of each line written so far.
	 * @return array{title:string,score:int,signals:array<string,mixed>,evidence:array<string,mixed>,proposal:array<string,mixed>,details:array<string,mixed>}
	 */
	private function row( array $node, int $position, array $ids, array $rules, int $smallest ): array {
		$set      = $node['set'];
		$memories = count( $set );
		$ordered  = array_keys( $set );
		rsort( $ordered, SORT_NUMERIC );
		$overlap = array();
		foreach ( (array) ( $node['published'] ?? array() ) as $published ) {
			$overlap[] = array(
				'collection_id'    => (int) $published['collection_id'],
				'shared_documents' => (int) $published['shared'],
			);
		}
		$signals = array(
			'public_documents'    => $memories,
			'primary_documents'   => $memories,
			'secondary_documents' => (int) $node['passing'],
			'registry_available'  => (bool) ( $node['registry']['known'] ?? false ),
			'reliability'         => $memories + (int) $node['passing'] > 0 ? (int) round( 100 * $memories / ( $memories + (int) $node['passing'] ) ) : 0,
			'overlap'             => $overlap,
		);
		if ( ! empty( $node['registry']['known'] ) ) {
			$signals['registry_total']          = (int) $node['registry']['total'];
			$signals['registry_with_documents'] = (int) $node['registry']['with_documents'];
		}
		$needs = $node['needs'];
		if ( 'subject' === $needs['kind'] ) {
			$name           = (string) ( $needs['name'] ?? $node['title'] );
			$other_names    = array_values( array_filter( array_map( array( ProposalFactory::class, 'title_case' ), (array) $needs['phrases'] ), static fn( string $other ): bool => 0 !== strcasecmp( $other, $name ) ) );
			$needs['entry'] = array_merge(
				$this->proposals->dictionary_entry( $needs['entry_key'], $name, '', $other_names, array(), 'Scouting Memories Analysis: the recommended hierarchy', $needs['entry_key'] ),
				array( 'exclusion_terms' => array_values( (array) $needs['exclude'] ) ),
				'' !== (string) ( $needs['domain'] ?? '' ) ? array( 'domain' => (string) $needs['domain'] ) : array()
			);
			$needs['rule']  = $this->proposals->rule( $needs['entry_key'], (array) $needs['phrases'], $needs['entry_key'], (array) ( $needs['with'] ?? array() ), array_values( (array) ( $needs['patterns'] ?? array() ) ) );
			if ( $needs['exclude'] ) {
				$needs['rule']['conditions']['none'][] = array(
					'type'  => 'phrase',
					'field' => 'any',
					'value' => array_values( (array) $needs['exclude'] ),
				);
			}
		}
		$proposal = array(
			'schema'                   => ProposalFactory::COLLECTION_SCHEMA,
			'title'                    => $node['title'],
			'description'              => ProposalFactory::NO_CARD_TEXT,
			'placement'                => $node['placement'],
			'parent_collection_id'     => 0,
			'parent_recommendation_id' => (int) ( $ids[ $node['parent_key'] ] ?? 0 ),
			'collection_type'          => Presentation::collection_type( $node['presentation'], ProposalFactory::TAXONOMY === ( $node['source']['terms'][0]['taxonomy'] ?? '' ) ),
			'source'                   => $node['source'],
			'show_categories'          => Presentation::HISTORICAL_ENTITY === $node['presentation'],
			'expected_public_count'    => null === $node['filed'] ? $memories : (int) $node['filed'],
			'presentation'             => $node['presentation'],
			'inherit_parent_source'    => (bool) $node['inherit'] && '' !== $node['parent_key'],
			'when_empty'               => 'hide',
			'featured'                 => ! empty( $node['featured'] ),
			'directory_link'           => 'names' === $node['examine'],
			'search_box'               => 'names' === $node['examine'],
		);
		return array(
			'title'    => $node['title'],
			'score'    => Verdict::RECOMMENDED === $node['verdict'] ? $signals['reliability'] : 0,
			'signals'  => $signals,
			'evidence' => array(
				'terms'           => array(),
				'sample_post_ids' => array_slice( $ordered, 0, $rules['supporting_memories'] ),
			),
			'proposal' => $proposal,
			'details'  => array(
				'placement'    => $node['placement'],
				'parent_key'   => $node['parent_key'],
				'position'     => $position,
				'depth'        => (int) $node['depth'],
				'examine'      => $node['examine'],
				'origin'       => $node['origin'],
				'section'      => (string) ( $node['section'] ?? '' ),
				'verdict'      => $node['verdict'],
				'smallest'     => $smallest,
				'reasons'      => array_values( $node['reasons'] ),
				'missing_data' => array_values( array_unique( $node['missing_data'] ) ),
				'needs'        => $needs,
				'groups'       => array_slice( $node['groups'], 0, $rules['groups_shown'] ),
				'groups_total' => count( $node['groups'] ),
				'found'        => $node['found'],
				'by_pattern'   => $node['patterns'],
				'pdf_once'     => (int) $node['pdf_once'],
				'filed'        => $node['filed'],
				'split'        => $node['split'],
				'registry'     => $node['registry'],
				'under'        => $node['under'] ?? null,
				'siblings'     => array_values( (array) ( $node['siblings'] ?? array() ) ),
				'published'    => array_values( (array) ( $node['published'] ?? array() ) ),
				'exists_as'    => $node['exists_as'] ?? null,
				'by'           => $this->split( $set ),
			),
		);
	}

	/**
	 * The public memories with no council, camp or lodge: what they are about, and under
	 * which recommended lines they would be found.
	 *
	 * @return array{title:string,score:int,signals:array<string,mixed>,evidence:array<string,mixed>,proposal:array<string,mixed>,details:array<string,mixed>}
	 */
	private function account( int $run_id, array $rules ): array {
		$all      = $this->sets->everything();
		$placed   = MemorySets::any( array( $this->sets->any( 'council' ), $this->sets->any( 'camp' ), $this->sets->any( 'lodge' ) ) );
		$unplaced = MemorySets::without( $all, $placed );
		$found_in = array();
		$covered  = array();
		foreach ( $this->nodes as $key => $node ) {
			if ( Verdict::RECOMMENDED !== $node['verdict'] ) {
				continue;
			}
			$shared = MemorySets::both( $unplaced, $node['set'] );
			if ( $shared ) {
				$found_in[] = array(
					'key'    => (string) $key,
					'title'  => $node['title'],
					'shared' => count( $shared ),
				);
				$covered[]  = $shared;
			}
		}
		usort( $found_in, static fn( array $a, array $b ): int => $b['shared'] <=> $a['shared'] ?: strcmp( $a['title'], $b['title'] ) );
		$nowhere  = MemorySets::without( $unplaced, MemorySets::any( $covered ) );
		$subjects = array();
		foreach ( Breakdown::count( $unplaced, $this->sets->filed_under( $unplaced, ProposalFactory::TAXONOMY ) ) as $slug => $memories ) {
			$subjects[] = array(
				'label'    => $this->sets->term_name( ProposalFactory::TAXONOMY, (string) $slug ),
				'memories' => $memories,
			);
		}
		$phrases = array();
		foreach ( $this->phrases->named_most_in( $run_id, array_keys( $unplaced ), 60 ) as $phrase ) {
			if ( 'general' === $phrase['known_as'] || count( $phrases ) >= 25 ) {
				continue;
			}
			$phrases[] = array(
				'phrase'   => $phrase['term'],
				'memories' => $phrase['memories'],
				'known_as' => $phrase['known_as'],
			);
		}
		$sample = array_keys( $nowhere ? $nowhere : $unplaced );
		rsort( $sample, SORT_NUMERIC );
		return array(
			'title'    => 'Memories with no council, camp or lodge',
			'score'    => 0,
			'signals'  => array( 'public_documents' => count( $unplaced ) ),
			'evidence' => array(
				'terms'           => array(),
				'sample_post_ids' => array_slice( $sample, 0, $rules['supporting_memories'] ),
			),
			'proposal' => array(),
			'details'  => array(
				'placement'  => '',
				'parent_key' => '',
				'examine'    => 'account',
				'origin'     => 'scan',
				'verdict'    => '',
				'account'    => array(
					'public'   => count( $all ),
					'unplaced' => count( $unplaced ),
					'nowhere'  => count( $nowhere ),
					'found_in' => array_slice( $found_in, 0, 15 ),
					'subjects' => array_slice( $subjects, 0, 12 ),
					'phrases'  => $phrases,
					'by'       => $this->split( $unplaced ),
				),
			),
		);
	}

	/**
	 * A set of memories split by archival category, by decade and by state.
	 *
	 * @param array<int,mixed> $set
	 * @return array{category:array<string,int>,decade:array<string,int>,state:array<string,int>}
	 */
	private function split( array $set ): array {
		return array(
			'category' => Breakdown::count( $set, $this->sets->filed_under( $set, 'category' ) ),
			'decade'   => Breakdown::count( $set, $this->sets->filed_under( $set, FilingRows::DECADE ) ),
			'state'    => Breakdown::count( $set, $this->sets->filed_under( $set, 'state' ) ),
		);
	}

	/**
	 * A line a historian wrote, as a line to examine.
	 *
	 * @param array{tree_key:string,parent_key:string,title:string,presentation:string,source:array<string,mixed>} $written
	 * @return array<string,mixed>
	 */
	private static function manual_line( array $written ): array {
		$source = $written['source'];
		return array(
			'key'          => $written['tree_key'],
			'title'        => $written['title'],
			'examine'      => 'phrases' === ( $source['lists'] ?? '' ) ? 'phrases' : ( (array) ( $source['conditions'] ?? array() ) ? 'terms' : 'card' ),
			'origin'       => 'manual',
			'presentation' => $written['presentation'],
			'phrases'      => (array) ( $source['phrases'] ?? array() ),
			'conditions'   => (array) ( $source['conditions'] ?? array() ),
			'inherit'      => ! isset( $source['inherit'] ) || (bool) $source['inherit'],
		);
	}

	/** @param string[] $names */
	private static function list_in_words( array $names ): string {
		$last = array_pop( $names );
		return $names ? implode( ', ', $names ) . ' and ' . $last : (string) $last;
	}
}
