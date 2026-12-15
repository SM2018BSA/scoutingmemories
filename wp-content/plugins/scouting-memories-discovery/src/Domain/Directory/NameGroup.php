<?php
namespace ScoutingMemories\Discovery\Domain\Directory;

use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One group of names: the councils of one state, the camps active in one decade, the lodges
 * that are active today.
 *
 * One job: hold the group's address word, its name, its names, and what its order is worked
 * out from.
 */
final class NameGroup {

	/**
	 * @param string            $slug          The word that stands for the group in an address.
	 * @param string            $label         The group's name: "Texas", "1930s", "Active today".
	 * @param EntityReference[] $records       The names in it, by name.
	 * @param bool              $unknown       True for the group of names where the fact is not recorded.
	 * @param int|null          $first_year    The year "oldest first" sorts by; null when there is none.
	 * @param int               $with_memories How many of its names have at least one memory.
	 * @param int               $memories      How many memories its names open together, each counted once.
	 */
	public function __construct(
		public readonly string $slug,
		public readonly string $label,
		public readonly array $records,
		public readonly bool $unknown = false,
		public readonly ?int $first_year = null,
		public readonly int $with_memories = 0,
		public readonly int $memories = 0
	) {}

	public function total(): int {
		return count( $this->records );
	}

	/** The same group with its numbers filled in. */
	public function counted( int $with_memories, int $memories, ?int $first_year ): self {
		return new self( $this->slug, $this->label, $this->records, $this->unknown, $first_year, $with_memories, $memories );
	}
}
