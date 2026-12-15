<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * One state (or other place the index files lodges, camps and councils under, such as
 * "Europe"), as a pointer to its record in the index.
 *
 * One job: the state's identity and the two things a page needs of it, its name and the word
 * that stands for it in an address ("new-york"). Never saved anywhere.
 */
final class StateReference {

	/**
	 * @param int    $entry_id The state's entry id in the index (what a lodge, camp or council points at).
	 * @param string $name     For example "New York".
	 * @param string $slug     The name as an address word: "new-york".
	 */
	public function __construct(
		public readonly int $entry_id,
		public readonly string $name,
		public readonly string $slug
	) {}
}
