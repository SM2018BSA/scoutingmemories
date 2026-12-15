<?php
namespace ScoutingMemories\Discovery\Domain\Directory;

use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One way to put names in groups: by state, by period, by whether they are active today.
 *
 * A way exists only for a fact the index really holds for a name. A name may sit in several
 * groups (a council that lasted from 1915 to 1962 is in six decades).
 */
interface Grouping {

	/** The value stored for this way: state, period, active_status. */
	public function method(): string;

	/** What a person reads on the edit screen: "State", "Period (by decade)". */
	public function label(): string;

	/** @return array{one:string,many:string} The word for a group: state / states. */
	public function words(): array;

	/**
	 * The names sorted into groups, in the way's own order (A to Z, or oldest first), the
	 * group of names where the fact is missing last. Only groups that hold a name.
	 *
	 * @param EntityReference[] $names By name.
	 * @return array<string,NameGroup> By address word.
	 */
	public function groups( array $names ): array;

	/** How a group places its names in a sentence: "in Texas", "active in the 1930s", "active today". */
	public function place( NameGroup $group ): string;

	/** True when the name has the fact this way groups by. */
	public function knows( EntityReference $name ): bool;
}
