<?php
namespace ScoutingMemories\Discovery\Domain\Directory;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Names by whether the index says they are active today.
 */
final class ActiveStatusGrouping implements Grouping {

	public const ACTIVE       = 'active';
	public const FORMER       = 'former';
	public const NOT_RECORDED = 'not-recorded';

	public function method(): string {
		return CollectionDefinition::GROUP_ACTIVE;
	}

	public function label(): string {
		return __( 'Active today, or no longer active', 'scouting-memories-discovery' );
	}

	public function words(): array {
		return array(
			'one'  => __( 'group', 'scouting-memories-discovery' ),
			'many' => __( 'groups', 'scouting-memories-discovery' ),
		);
	}

	public function groups( array $names ): array {
		$sorted = array(
			self::ACTIVE       => array(),
			self::FORMER       => array(),
			self::NOT_RECORDED => array(),
		);
		foreach ( $names as $name ) {
			$sorted[ null === $name->active ? self::NOT_RECORDED : ( $name->active ? self::ACTIVE : self::FORMER ) ][] = $name;
		}
		$labels = array(
			self::ACTIVE       => __( 'Active today', 'scouting-memories-discovery' ),
			self::FORMER       => __( 'No longer active', 'scouting-memories-discovery' ),
			self::NOT_RECORDED => __( 'Not recorded', 'scouting-memories-discovery' ),
		);

		$groups = array();
		foreach ( $sorted as $slug => $records ) {
			if ( $records ) {
				$groups[ $slug ] = new NameGroup( $slug, $labels[ $slug ], $records, self::NOT_RECORDED === $slug );
			}
		}
		return $groups;
	}

	public function place( NameGroup $group ): string {
		if ( $group->unknown ) {
			return __( 'with nothing recorded about being active', 'scouting-memories-discovery' );
		}
		return self::ACTIVE === $group->slug
			? __( 'that are active today', 'scouting-memories-discovery' )
			: __( 'that are no longer active', 'scouting-memories-discovery' );
	}

	public function knows( EntityReference $name ): bool {
		return null !== $name->active;
	}
}
