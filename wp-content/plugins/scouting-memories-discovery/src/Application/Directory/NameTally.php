<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The names of one collection with the public memories each one opens there.
 *
 * One job: answer "how many memories", for one name and for several names together, with
 * every memory counted once.
 */
final class NameTally {

	/** @var array<int,EntityReference> The names by entry id, each with its own number of memories. */
	private array $by_id = array();

	/**
	 * @param EntityReference[]  $names    Every name of the list, by name, each with the number counted for this collection.
	 * @param array<int,int[]>   $memories Entry id => the numbers of the public memories the name opens.
	 * @param int                $total    How many memories all the names open together, each once.
	 */
	public function __construct(
		public readonly array $names,
		private array $memories,
		public readonly int $total
	) {
		foreach ( $names as $name ) {
			$this->by_id[ $name->source_entry_id ] = $name;
		}
	}

	/** The name with its number counted for this collection; null when the list does not hold it. */
	public function find( int $entry_id ): ?EntityReference {
		return $this->by_id[ $entry_id ] ?? null;
	}

	/**
	 * The numbers of every memory the names open, each once.
	 *
	 * @return int[]
	 */
	public function memory_ids(): array {
		$seen = array();
		foreach ( $this->memories as $post_ids ) {
			$seen += array_fill_keys( $post_ids, true );
		}
		return array_keys( $seen );
	}

	/** How many names have at least one memory. */
	public function with_memories(): int {
		return count( $this->memories );
	}

	/**
	 * How many memories several names open together, each memory counted once.
	 *
	 * @param EntityReference[] $names
	 */
	public function distinct( array $names ): int {
		$seen = array();
		foreach ( $names as $name ) {
			foreach ( $this->memories[ $name->source_entry_id ] ?? array() as $post_id ) {
				$seen[ $post_id ] = true;
			}
		}
		return count( $seen );
	}

	/**
	 * How many of several names have at least one memory.
	 *
	 * @param EntityReference[] $names
	 */
	public function having_memories( array $names ): int {
		$count = 0;
		foreach ( $names as $name ) {
			if ( isset( $this->memories[ $name->source_entry_id ] ) ) {
				++$count;
			}
		}
		return $count;
	}
}
