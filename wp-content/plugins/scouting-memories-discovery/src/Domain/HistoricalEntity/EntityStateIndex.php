<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * A list of lodges, camps or councils, sorted into states.
 *
 * One job: take every record of one type and the states the index knows, and put each record
 * under its state. A record whose state is missing, or points at a state the index does not
 * hold, goes into one last group: "state not recorded". Nothing is read or stored here.
 */
final class EntityStateIndex {

	/** The address word of the group of records with no state recorded. */
	public const NOT_RECORDED = 'not-recorded';

	/** @var array<string,EntityStateGroup> By address word: the states by name, then "not recorded" last. Only groups that hold a record. */
	public readonly array $groups;

	/** How many records the whole list holds. */
	public readonly int $total;

	/** How many of them have at least one memory. */
	public readonly int $with_memories;

	/** @var array<int,string> A state's entry id => the address word of its group. */
	private array $slug_of_state = array();

	/**
	 * @param EntityReference[] $all    Every record of one type, by name.
	 * @param StateReference[]  $states The states of the index, by name.
	 */
	public function __construct( array $all, array $states ) {
		$sorted = array();
		$named  = array();
		foreach ( $states as $state ) {
			// "not-recorded" is kept for the records with no state; two states that would share an
			// address word share a group, under the first one's name.
			if ( '' === $state->slug || self::NOT_RECORDED === $state->slug ) {
				continue;
			}
			if ( ! isset( $named[ $state->slug ] ) ) {
				$named[ $state->slug ]  = $state;
				$sorted[ $state->slug ] = array();
			}
			$this->slug_of_state[ $state->entry_id ] = $state->slug;
		}

		$unknown = array();
		foreach ( $all as $entity ) {
			$slug = $this->slug_of_state[ $entity->state_id() ] ?? '';
			if ( '' === $slug ) {
				$unknown[] = $entity;
			} else {
				$sorted[ $slug ][] = $entity;
			}
		}

		$groups        = array();
		$with_memories = 0;
		foreach ( $sorted as $slug => $records ) {
			if ( $records ) {
				$groups[ $slug ] = new EntityStateGroup( $named[ $slug ], $records, self::having_memories( $records ) );
				$with_memories  += $groups[ $slug ]->with_memories;
			}
		}
		if ( $unknown ) {
			$groups[ self::NOT_RECORDED ] = new EntityStateGroup( null, $unknown, self::having_memories( $unknown ) );
			$with_memories               += $groups[ self::NOT_RECORDED ]->with_memories;
		}

		$this->groups        = $groups;
		$this->total         = count( $all );
		$this->with_memories = $with_memories;
	}

	/** The group an address word names; null when the list holds no record under it. */
	public function find( string $slug ): ?EntityStateGroup {
		return $this->groups[ $slug ] ?? null;
	}

	/** The group a record sits in. */
	public function group_of( EntityReference $entity ): ?EntityStateGroup {
		return $this->find( $this->slug_of_state[ $entity->state_id() ] ?? self::NOT_RECORDED );
	}

	/** The name of a record's state; empty when none is recorded. */
	public function state_name( EntityReference $entity ): string {
		$group = $this->group_of( $entity );
		return $group && $group->state ? $group->state->name : '';
	}

	/**
	 * How many states (the "not recorded" group is not one) hold a record.
	 *
	 * @param bool $only_with_memories Count only the states where a record has a memory.
	 */
	public function states( bool $only_with_memories ): int {
		$count = 0;
		foreach ( $this->groups as $group ) {
			if ( $group->state && ( ! $only_with_memories || $group->with_memories > 0 ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @param EntityReference[] $records
	 */
	private static function having_memories( array $records ): int {
		$count = 0;
		foreach ( $records as $entity ) {
			if ( $entity->memory_count > 0 ) {
				++$count;
			}
		}
		return $count;
	}
}
