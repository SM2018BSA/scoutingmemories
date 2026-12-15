<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Directory\ActiveStatusGrouping;
use ScoutingMemories\Discovery\Domain\Directory\Grouping;
use ScoutingMemories\Discovery\Domain\Directory\NameGroup;
use ScoutingMemories\Discovery\Domain\Directory\PeriodGrouping;
use ScoutingMemories\Discovery\Domain\Directory\StateGrouping;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The ways names can be put in groups on this site.
 *
 * One job: say which ways exist for a kind of name, and which of them the site really has
 * something to show for (two or more groups with memories). Region, programme, kind of
 * organisation and "merged into" are not here: the index does not hold them.
 */
final class GroupingCatalogue {

	/** A way is offered only when at least this many of its groups have memories. */
	public const GROUPS_NEEDED = 2;

	/** @var array<string,Grouping>|null */
	private ?array $ways = null;

	public function __construct( private EntityProvider $entities ) {}

	/**
	 * Every way a kind of name could be grouped, by its stored value.
	 *
	 * @return array<string,Grouping>
	 */
	public function for_source( string $source ): array {
		// A state has no state above it, no years and no "active": nothing to group states by.
		// Subjects are grouped by the subject they sit under, which the list of subjects shows.
		if ( ! in_array( $source, array( 'council', 'camp', 'lodge' ), true ) ) {
			return array();
		}
		if ( null === $this->ways ) {
			$this->ways = array();
			if ( $this->entities->states() ) {
				$this->ways[ CollectionDefinition::GROUP_STATE ] = new StateGrouping( $this->entities->states() );
			}
			$this->ways[ CollectionDefinition::GROUP_PERIOD ] = new PeriodGrouping( (int) gmdate( 'Y' ) );
			$this->ways[ CollectionDefinition::GROUP_ACTIVE ] = new ActiveStatusGrouping();
		}
		return $this->ways;
	}

	/**
	 * A way's groups with their numbers, groups with no memory left in.
	 *
	 * @return array<string,NameGroup>
	 */
	public function counted( Grouping $way, NameTally $tally ): array {
		$groups = array();
		foreach ( $way->groups( $tally->names ) as $slug => $group ) {
			$first = $group->first_year;
			if ( null === $first ) {
				// "Oldest first": a group is as old as the earliest of its names that has a memory.
				foreach ( $group->records as $name ) {
					if ( $name->memory_count > 0 && null !== $name->start_year && ( null === $first || $name->start_year < $first ) ) {
						$first = $name->start_year;
					}
				}
			}
			$groups[ $slug ] = $group->counted( $tally->having_memories( $group->records ), $tally->distinct( $group->records ), $first );
		}
		return $groups;
	}

	/**
	 * The ways this site has something to show for, for the names of one collection.
	 *
	 * @return array<string,Grouping>
	 */
	public function offered( string $source, NameTally $tally ): array {
		$offered = array();
		foreach ( $this->for_source( $source ) as $method => $way ) {
			if ( $this->groups_with_memories( $way, $tally ) >= self::GROUPS_NEEDED ) {
				$offered[ $method ] = $way;
			}
		}
		return $offered;
	}

	/** How many of a way's groups (the "not recorded" group is not one) have a memory. */
	public function groups_with_memories( Grouping $way, NameTally $tally ): int {
		$count = 0;
		foreach ( $way->groups( $tally->names ) as $group ) {
			if ( ! $group->unknown && $tally->having_memories( $group->records ) > 0 ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * The way a collection's names are grouped: the chosen one when the site offers it,
	 * otherwise the first one offered; null when there is none.
	 */
	public function chosen( CollectionDefinition $collection, NameTally $tally ): ?Grouping {
		$offered = $this->offered( $collection->source, $tally );
		// A list switched to "show even while empty" may be grouped before anything is filed.
		if ( ! $offered && $collection->show_when_empty ) {
			$offered = $this->for_source( $collection->source );
		}
		if ( '' !== $collection->group_by && isset( $offered[ $collection->group_by ] ) ) {
			return $offered[ $collection->group_by ];
		}
		return $offered ? reset( $offered ) : null;
	}

	/**
	 * A way's groups in the order chosen for a collection.
	 *
	 * @param array<string,NameGroup> $groups In the way's own order.
	 * @return array<string,NameGroup>
	 */
	public function ordered( array $groups, CollectionDefinition $collection ): array {
		$unknown = array_filter( $groups, static fn( NameGroup $group ): bool => $group->unknown );
		$known   = array_filter( $groups, static fn( NameGroup $group ): bool => ! $group->unknown );

		switch ( $collection->group_order ) {
			case CollectionDefinition::GROUPS_BY_COUNT:
				uasort( $known, static fn( NameGroup $a, NameGroup $b ): int => ( $b->memories <=> $a->memories ) ?: strnatcasecmp( $a->label, $b->label ) );
				break;
			case CollectionDefinition::GROUPS_BY_OLDEST:
				uasort(
					$known,
					static fn( NameGroup $a, NameGroup $b ): int => ( ( $a->first_year ?? PHP_INT_MAX ) <=> ( $b->first_year ?? PHP_INT_MAX ) ) ?: strnatcasecmp( $a->label, $b->label )
				);
				break;
			case CollectionDefinition::GROUPS_BY_HAND:
				$place = array();
				foreach ( $collection->group_manual as $position => $label ) {
					$place[ mb_strtolower( $label ) ] ??= $position;
				}
				// The groups named come first, in the order written; the others keep their own order after them.
				$named = array_filter( $known, static fn( NameGroup $group ): bool => isset( $place[ mb_strtolower( $group->label ) ] ) );
				$rest  = array_diff_key( $known, $named );
				uasort( $named, static fn( NameGroup $a, NameGroup $b ): int => $place[ mb_strtolower( $a->label ) ] <=> $place[ mb_strtolower( $b->label ) ] );
				$known = $named + $rest;
				break;
			default:
				// A to Z is the way's own order (the decades read oldest first).
				break;
		}
		return $known + $unknown;
	}
}
