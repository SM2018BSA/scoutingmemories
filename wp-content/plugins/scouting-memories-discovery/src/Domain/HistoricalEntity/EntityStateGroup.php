<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * The lodges, camps or councils of one state.
 *
 * One job: hold one state's records and say how many of them have a memory. The group with
 * no state is the one for records whose state was never recorded in the index.
 */
final class EntityStateGroup {

	/**
	 * @param StateReference|null $state         Null: the records with no state recorded.
	 * @param EntityReference[]   $records       The state's records, by name.
	 * @param int                 $with_memories How many of them have at least one memory.
	 */
	public function __construct(
		public readonly ?StateReference $state,
		public readonly array $records,
		public readonly int $with_memories
	) {}

	/** The word that stands for this group in an address. */
	public function slug(): string {
		return $this->state ? $this->state->slug : EntityStateIndex::NOT_RECORDED;
	}

	public function total(): int {
		return count( $this->records );
	}
}
