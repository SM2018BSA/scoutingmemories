<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Collection\CountService;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\Navigation\IndexEntry;
use ScoutingMemories\Discovery\Domain\Subject\SubjectFieldProvider;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The complete directories of the General Index (/explore/index/): Councils, Camps, Lodges,
 * States, Events, Awards and Historical Programs, and the collections themselves.
 *
 * One job: list every name on record of the kinds this site holds, with search, first
 * letters, pages and a filter by kind. A name with no public memory is listed too and says
 * "Nothing saved yet". Every name links to its own page. Nothing is kept: the lists are
 * read as they are now. It only reads.
 */
final class IndexDirectoryService {

	public const PER_PAGE = 48;

	public const COLLECTIONS = 'collection';

	/** @var array<string,array<int,array{name:string,count:int,ref:mixed}>> The names of a kind, for this page view. */
	private array $rows = array();

	/** @var array<string,CollectionDefinition|null> The collection a kind's names have their pages in. */
	private array $homes = array();

	public function __construct(
		private CollectionRepository $collections,
		private CollectionUrls $urls,
		private EntityProvider $entities,
		private SubjectTermProvider $subjects,
		private SubjectFieldProvider $fields,
		private MemberCounts $members,
		private CountService $counts,
		private CollectionQueryService $queries,
		private CardFactory $cards
	) {}

	/**
	 * The directories this site has something for, in the order they are offered.
	 *
	 * @return array<string,array{title:string,one:string,many:string,total:int,with_memories:int}>
	 */
	public function kinds(): array {
		$kinds = array();
		foreach ( $this->all_kinds() as $kind => $words ) {
			$rows = $this->rows( $kind );
			if ( $rows ) {
				$kinds[ $kind ] = $words + array(
					'total'         => count( $rows ),
					'with_memories' => count( array_filter( $rows, static fn( array $row ): bool => $row['count'] > 0 ) ),
				);
			}
		}
		return $kinds;
	}

	public function directory( string $kind, string $search, string $letter, int $page ): IndexDirectory {
		$kinds  = $this->kinds();
		$kind   = isset( $kinds[ $kind ] ) ? $kind : '';
		$search = trim( mb_substr( $search, 0, 60 ) );
		$letter = strtoupper( mb_substr( trim( $letter ), 0, 1 ) );
		$letter = 1 === preg_match( '/^[A-Z#]$/', $letter ) ? $letter : '';

		$found   = array();
		$letters = array();
		foreach ( '' !== $kind ? array( $kind ) : array_keys( $kinds ) as $one ) {
			foreach ( $this->rows( $one ) as $row ) {
				if ( '' !== $search && false === stripos( $row['name'], $search ) ) {
					continue;
				}
				$entry                       = new IndexEntry( $row['name'], '' );
				$letters[ $entry->letter() ] = true;
				if ( '' !== $letter && $entry->letter() !== $letter ) {
					continue;
				}
				$found[] = array( $entry->plain(), $one, $row );
			}
		}
		usort( $found, static fn( array $a, array $b ): int => strnatcasecmp( $a[0], $b[0] ) ?: strcmp( $a[1], $b[1] ) );
		ksort( $letters );
		if ( isset( $letters['#'] ) ) {
			unset( $letters['#'] );
			$letters['#'] = true;
		}

		$pages   = max( 1, (int) ceil( count( $found ) / self::PER_PAGE ) );
		$page    = min( max( 1, $page ), $pages );
		$entries = array();
		foreach ( array_slice( $found, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $item ) {
			list( , $one, $row ) = $item;
			$entries[]           = new IndexEntry( $row['name'], $this->url( $one, $row ), $this->note( $kinds[ $one ]['one'], $row ) );
		}

		return new IndexDirectory( $kinds, $kind, $search, $letter, $entries, array_map( 'strval', array_keys( $letters ) ), count( $found ), $page, $pages, self::PER_PAGE );
	}

	/**
	 * @return array<string,array{title:string,one:string,many:string}>
	 */
	private function all_kinds(): array {
		$kinds = array();
		foreach ( array( 'council', 'camp', 'lodge', 'state' ) as $type ) {
			$words = Config::entity_types()[ $type ] ?? null;
			if ( $words ) {
				$kinds[ $type ] = array(
					'title' => ucfirst( $words['many'] ),
					'one'   => $words['one'],
					'many'  => $words['many'],
				);
			}
		}
		foreach ( Config::subject_directories() as $kind => $words ) {
			$kinds[ $kind ] = array(
				'title' => (string) $words['title'],
				'one'   => (string) $words['one'],
				'many'  => (string) $words['many'],
			);
		}
		$kinds[ self::COLLECTIONS ] = array(
			'title' => __( 'Collections', 'scouting-memories-discovery' ),
			'one'   => __( 'collection', 'scouting-memories-discovery' ),
			'many'  => __( 'collections', 'scouting-memories-discovery' ),
		);
		return $kinds;
	}

	/**
	 * Every name of one kind: its name, its number of public memories, and what its link is made from.
	 *
	 * @return array<int,array{name:string,count:int,ref:mixed}>
	 */
	private function rows( string $kind ): array {
		if ( isset( $this->rows[ $kind ] ) ) {
			return $this->rows[ $kind ];
		}
		$rows = array();
		if ( self::COLLECTIONS === $kind ) {
			foreach ( $this->collections->published_tree() as $post ) {
				$rows[] = array(
					'name'  => get_the_title( $post ),
					'count' => $this->members->of_collection( $post ),
					'ref'   => $post,
				);
			}
		} elseif ( isset( Config::entity_types()[ $kind ] ) ) {
			foreach ( $this->members->of_kind( $kind )->names as $name ) {
				$rows[] = array(
					'name'  => $name->display_name,
					'count' => $name->memory_count,
					'ref'   => $name,
				);
			}
		} elseif ( isset( Config::subject_directories()[ $kind ] ) ) {
			$taxonomy = Config::subject_taxonomy();
			$by_field = $this->subjects->supports( $taxonomy ) ? $this->fields->slugs_by_field() : array();
			$base     = new CollectionQuery( array(), array(), 1, 1, CollectionDefinition::ORDER_NEWEST );
			foreach ( Config::subject_directories()[ $kind ]['domains'] as $field ) {
				foreach ( $by_field[ $field ] ?? array() as $slug ) {
					$term = $this->subjects->find_by_slug( $taxonomy, $slug );
					if ( $term ) {
						$rows[ $term->term_id ] = array(
							'name'  => $term->name,
							'count' => $this->counts->of( $base->with_term( $taxonomy, $term->term_id ) ),
							'ref'   => $term,
						);
					}
				}
			}
			$rows = array_values( $rows );
		}
		$this->rows[ $kind ] = $rows;
		return $rows;
	}

	/** @param array{name:string,count:int,ref:mixed} $row */
	private function note( string $one, array $row ): string {
		$count = $row['count'] > 0 ? $this->cards->memories_label( $row['count'] ) : __( 'Nothing saved yet', 'scouting-memories-discovery' );
		/* translators: 1: Council, Camp, Event ..., 2: "12 memories" or "Nothing saved yet". */
		return sprintf( __( '%1$s · %2$s', 'scouting-memories-discovery' ), ucfirst( $one ), $count );
	}

	/**
	 * A name's own page: inside the first published collection that shows names of its
	 * kind; with no such collection, the site's own page for the name's memories.
	 *
	 * @param array{name:string,count:int,ref:mixed} $row
	 */
	private function url( string $kind, array $row ): string {
		$ref = $row['ref'];
		if ( $ref instanceof \WP_Post ) {
			return $this->urls->collection( (int) $ref->ID );
		}
		if ( $ref instanceof SubjectTerm ) {
			foreach ( $this->collections->published_tree() as $post ) {
				$collection = $this->collections->from_post( $post );
				if ( $collection && $collection->is_term_directory() && $collection->parent_taxonomy === $ref->taxonomy && null !== $this->subjects->trail( $ref, $collection->parent_term_id ) && $ref->term_id !== $collection->parent_term_id ) {
					return $this->urls->term( $collection->id, $ref );
				}
			}
			return $row['count'] > 0 ? $this->term_link( $ref->term_id, $ref->taxonomy ) : '';
		}
		$home = $this->home( $kind );
		if ( $home ) {
			return $this->urls->entity( $home->id, $ref );
		}
		$terms = $ref->terms();
		return $row['count'] > 0 && $terms ? $this->term_link( (int) $terms[0], $kind ) : '';
	}

	/** The first published collection whose names are of this kind. */
	private function home( string $kind ): ?CollectionDefinition {
		if ( ! array_key_exists( $kind, $this->homes ) ) {
			$this->homes[ $kind ] = null;
			foreach ( $this->collections->published_tree() as $post ) {
				$collection = $this->collections->from_post( $post );
				if ( $collection && $collection->is_entity_directory() && $collection->entity_type === $kind ) {
					$this->homes[ $kind ] = $collection;
					break;
				}
			}
		}
		return $this->homes[ $kind ];
	}

	private function term_link( int $term_id, string $taxonomy ): string {
		$link = get_term_link( $term_id, $taxonomy );
		return is_string( $link ) ? $link : '';
	}
}
