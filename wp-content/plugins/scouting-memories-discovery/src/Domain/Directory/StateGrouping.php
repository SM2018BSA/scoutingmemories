<?php
namespace ScoutingMemories\Discovery\Domain\Directory;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityStateIndex;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\StateReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Names by the state their record names.
 */
final class StateGrouping implements Grouping {

	/** @var array<int,bool> The entry ids of the states the index knows. */
	private array $known = array();

	/**
	 * @param StateReference[] $states The states of the index, by name.
	 */
	public function __construct( private array $states ) {
		foreach ( $states as $state ) {
			$this->known[ $state->entry_id ] = true;
		}
	}

	public function method(): string {
		return CollectionDefinition::GROUP_STATE;
	}

	public function label(): string {
		return __( 'State', 'scouting-memories-discovery' );
	}

	public function words(): array {
		return array(
			'one'  => __( 'state', 'scouting-memories-discovery' ),
			'many' => __( 'states', 'scouting-memories-discovery' ),
		);
	}

	public function groups( array $names ): array {
		$groups = array();
		foreach ( ( new EntityStateIndex( $names, $this->states ) )->groups as $slug => $group ) {
			$groups[ (string) $slug ] = new NameGroup(
				(string) $slug,
				$group->state ? $group->state->name : __( 'State not recorded', 'scouting-memories-discovery' ),
				$group->records,
				null === $group->state
			);
		}
		return $groups;
	}

	public function place( NameGroup $group ): string {
		return $group->unknown
			? __( 'with no state recorded', 'scouting-memories-discovery' )
			/* translators: %s: a state, for example Texas. */
			: sprintf( __( 'in %s', 'scouting-memories-discovery' ), $group->label );
	}

	public function knows( EntityReference $name ): bool {
		return isset( $this->known[ $name->state_id() ] );
	}
}
