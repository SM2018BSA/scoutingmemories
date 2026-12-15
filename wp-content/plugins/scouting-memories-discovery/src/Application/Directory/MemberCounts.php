<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\Collection\CountStore;
use ScoutingMemories\Discovery\Domain\Collection\PendingChanges;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressQueryAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many public memories a collection opens, and how many each of its names opens.
 *
 * One job: count distinct public memories. A memory is counted once however many names,
 * groups or collections lead to it. Every number keeps to the conditions the collection
 * has and inherits, and to who may see a memory (published, no password, not limited to a
 * role): the same rule the lists themselves follow, because the same question is asked.
 */
final class MemberCounts {

	/** The name a collection's own total is remembered under. */
	private const TOTAL_KEY = 'members';

	/** @var array<int,NameTally> By collection, for this page view. */
	private array $tallies = array();

	/** @var array<string,NameTally> Every name of a kind, for this page view. */
	private array $whole = array();

	/** @var array<int,int[]> A collection's memories, by collection, for this page view. */
	private array $members = array();

	public function __construct(
		private CollectionRepository $collections,
		private CollectionQueryService $queries,
		private WordPressQueryAdapter $wordpress,
		private EntityProvider $entities,
		private CountStore $store,
		private ?PendingChanges $changes = null
	) {}

	/**
	 * The names of a list of councils, camps, lodges or states, each with the number of
	 * public memories it opens in this collection.
	 *
	 * @param CollectionDefinition[] $ancestors The collections above it, top first.
	 */
	public function tally( CollectionDefinition $collection, array $ancestors ): NameTally {
		if ( isset( $this->tallies[ $collection->id ] ) && $collection->id > 0 ) {
			return $this->tallies[ $collection->id ];
		}
		$type = $collection->entity_type;
		if ( '' === $type || ! $this->entities->supports( $type ) ) {
			return new NameTally( array(), array(), 0 );
		}
		$tally = $this->tally_of( $type, $this->queries->for_collection( $collection, $ancestors ) );
		if ( $collection->id > 0 ) {
			$this->tallies[ $collection->id ] = $tally;
		}
		return $tally;
	}

	/**
	 * Every name of one kind on record, each with the number of public memories it opens on
	 * the whole site (no collection's conditions): what the General Index lists.
	 */
	public function of_kind( string $type ): NameTally {
		if ( ! $this->entities->supports( $type ) ) {
			return new NameTally( array(), array(), 0 );
		}
		$this->whole[ $type ] ??= $this->tally_of( $type, new CollectionQuery( array(), array(), 1, 1, CollectionDefinition::ORDER_NEWEST ) );
		return $this->whole[ $type ];
	}

	/**
	 * How many public memories the names of one kind open under a question, each memory once.
	 * Worked out afresh; nothing is remembered.
	 */
	public function memories_of( string $type, CollectionQuery $base ): int {
		return $this->entities->supports( $type ) ? $this->tally_of( $type, $base )->total : 0;
	}

	private function tally_of( string $type, CollectionQuery $base ): NameTally {
		// The public memories the conditions allow that carry any name of the list.
		$allowed = array_fill_keys( $this->wordpress->ids( $base->with_any_term_of( $type ) ), true );
		$links   = $this->wordpress->term_links( $type );

		$names    = array();
		$memories = array();
		$all      = array();
		foreach ( $this->entities->all( $type ) as $name ) {
			$found = array();
			foreach ( $name->terms() as $term_id ) {
				foreach ( $links[ $term_id ] ?? array() as $post_id ) {
					if ( isset( $allowed[ $post_id ] ) ) {
						$found[ $post_id ] = true;
						$all[ $post_id ]   = true;
					}
				}
			}
			if ( $found ) {
				$memories[ $name->source_entry_id ] = array_keys( $found );
			}
			$names[] = $name->with_count( count( $found ) );
		}

		return new NameTally( $names, $memories, count( $all ) );
	}

	/**
	 * How many public memories a collection opens: its own, and those of the published
	 * collections under it, each memory once. Remembered until something changes.
	 */
	public function of_collection( \WP_Post $post ): int {
		if ( $this->changes ) {
			$this->changes->settle();
		}
		// A preview counts drafts too: its numbers are worked out afresh and never remembered.
		if ( $this->collections->showing_drafts() ) {
			return count( $this->member_ids( $post, 0 ) );
		}
		$known = $this->store->get( (int) $post->ID, self::TOTAL_KEY );
		if ( null !== $known ) {
			return $known;
		}
		$count = count( $this->member_ids( $post, 0 ) );
		$this->store->set( (int) $post->ID, self::TOTAL_KEY, $count );
		return $count;
	}

	/** @return int[] The numbers of the memories, each once. */
	private function member_ids( \WP_Post $post, int $depth ): array {
		if ( isset( $this->members[ $post->ID ] ) ) {
			return $this->members[ $post->ID ];
		}
		$definition = $this->collections->from_post( $post );
		if ( ! $definition || $depth >= CollectionRepository::MAX_DEPTH ) {
			return array();
		}
		$ancestors = array_values( array_filter( array_map( array( $this->collections, 'from_post' ), $this->collections->ancestors( $post ) ) ) );
		if ( $definition->is_entity_directory() ) {
			// A page of names opens the memories of the names on record, and no others: a
			// memory whose tag stands for no name in the index cannot be reached from it.
			$found = array_fill_keys( $this->tally( $definition, $ancestors )->memory_ids(), true );
		} else {
			$query = $this->queries->for_everything_in( $definition, $ancestors );
			$found = $query instanceof CollectionQuery ? array_fill_keys( $this->wordpress->ids( $query ), true ) : array();
		}

		foreach ( $this->collections->published_children( (int) $post->ID ) as $child ) {
			$found += array_fill_keys( $this->member_ids( $child, $depth + 1 ), true );
		}
		$this->members[ $post->ID ] = array_keys( $found );
		return $this->members[ $post->ID ];
	}
}
