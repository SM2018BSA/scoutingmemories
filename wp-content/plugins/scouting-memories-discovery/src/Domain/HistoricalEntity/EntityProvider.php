<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * Where lodges, camps and councils come from.
 *
 * The plugin only ever reads through this. Today one provider exists (the Scouting Forms
 * index); a later registry (events, awards) is one more class that implements it.
 */
interface EntityProvider {

	/** True when this provider can list the type right now (its plugin is on, the data is there). */
	public function supports( string $entity_type ): bool;

	/**
	 * Every record of one type, by name.
	 *
	 * @return EntityReference[]
	 */
	public function all( string $entity_type ): array;

	public function find( string $entity_type, int $source_entry_id ): ?EntityReference;

	/**
	 * What the record belongs to, ready to show: label => name, for example
	 * array( 'Council' => 'Circle Ten Council (#571)', 'State' => 'Texas' ).
	 *
	 * @return array<string,string>
	 */
	public function associations( EntityReference $entity ): array;

	/**
	 * The states the records are filed under, by name. Empty when the index has none.
	 *
	 * @return StateReference[]
	 */
	public function states(): array;

	/**
	 * The record memories carry a term for; null when the term stands for no record.
	 */
	public function by_term( string $entity_type, int $term_id ): ?EntityReference;

	/**
	 * The records of one type (lodges or camps) whose own record names a council, by name.
	 *
	 * @return EntityReference[]
	 */
	public function of_council( string $entity_type, int $council_entry_id ): array;
}
