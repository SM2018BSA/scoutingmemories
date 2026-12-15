<?php
namespace ScoutingMemories\Discovery\Domain\Directory;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Names by the decades they were active in.
 *
 * A name is in every decade from its start year to its end year. A name that is still
 * active and has no end year runs to this year. A name with an end year only is in that one
 * decade. A name with neither year is under "Years not recorded".
 */
final class PeriodGrouping implements Grouping {

	public const NOT_RECORDED = 'not-recorded';

	public function __construct( private int $this_year ) {}

	public function method(): string {
		return CollectionDefinition::GROUP_PERIOD;
	}

	public function label(): string {
		return __( 'Period (the decades it was active in)', 'scouting-memories-discovery' );
	}

	public function words(): array {
		return array(
			'one'  => __( 'decade', 'scouting-memories-discovery' ),
			'many' => __( 'decades', 'scouting-memories-discovery' ),
		);
	}

	public function groups( array $names ): array {
		$sorted  = array();
		$unknown = array();
		foreach ( $names as $name ) {
			$decades = $this->decades( $name );
			if ( ! $decades ) {
				$unknown[] = $name;
			}
			foreach ( $decades as $decade ) {
				$sorted[ $decade ][] = $name;
			}
		}
		ksort( $sorted );

		$groups = array();
		foreach ( $sorted as $decade => $records ) {
			$slug            = $decade . 's';
			$groups[ $slug ] = new NameGroup( $slug, $slug, $records, false, (int) $decade );
		}
		if ( $unknown ) {
			$groups[ self::NOT_RECORDED ] = new NameGroup( self::NOT_RECORDED, __( 'Years not recorded', 'scouting-memories-discovery' ), $unknown, true );
		}
		return $groups;
	}

	public function place( NameGroup $group ): string {
		return $group->unknown
			? __( 'with no years recorded', 'scouting-memories-discovery' )
			/* translators: %s: a decade, for example 1930s. */
			: sprintf( __( 'active in the %s', 'scouting-memories-discovery' ), $group->label );
	}

	public function knows( EntityReference $name ): bool {
		return array() !== $this->decades( $name );
	}

	/**
	 * @return int[] The first year of every decade the name was active in.
	 */
	private function decades( EntityReference $name ): array {
		$start = $name->start_year;
		$end   = $name->end_year;
		if ( null === $start && null === $end ) {
			return array();
		}
		if ( null === $start ) {
			$start = $end;
		}
		if ( null === $end ) {
			// Still active: to this year. Not active, with no end year: the start is all that is known.
			$end = true === $name->active ? $this->this_year : $start;
		}
		if ( $end < $start ) {
			$end = $start;
		}
		$decades = array();
		for ( $decade = intdiv( $start, 10 ) * 10; $decade <= $end; $decade += 10 ) {
			$decades[] = $decade;
		}
		return $decades;
	}
}
