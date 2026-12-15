<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * One lodge, camp or council, as a pointer to its record in the index.
 *
 * One job: the record's identity and the few facts a page shows. The record itself stays
 * where it is (a Scouting Forms entry); this is never saved anywhere.
 */
final class EntityReference {

	public const SOURCE_SCOUTING_FORMS = 'scouting_forms';

	/**
	 * @param string   $entity_type        lodge, camp or council.
	 * @param int      $source_entry_id    The entry's id: the stable identifier in addresses.
	 * @param string   $display_name       For example "Mikanakawa Lodge (#101)".
	 * @param string   $legacy_index_value The slug memories are tagged with.
	 * @param int|null $resolved_term_id   The tag's term, when a memory carries it.
	 * @param int      $memory_count       Published memories carrying the tag.
	 * @param int[]    $parent_entry_ids   council and state entry ids, when the record has them
	 *                                     (council: only when the record names exactly one).
	 * @param int[]    $council_entry_ids  Every council the record names (a camp may name several).
	 * @param int[]    $term_ids           Every term memories carry for this record, when there is
	 *                                     more than one (a state: its code and its entry number).
	 */
	public function __construct(
		public readonly string $entity_type,
		public readonly int $source_entry_id,
		public readonly string $display_name,
		public readonly string $legacy_index_value,
		public readonly ?int $resolved_term_id,
		public readonly int $memory_count,
		public readonly ?int $start_year,
		public readonly ?int $end_year,
		public readonly ?bool $active,
		public readonly array $parent_entry_ids = array(),
		public readonly string $source_system = self::SOURCE_SCOUTING_FORMS,
		public readonly array $council_entry_ids = array(),
		public readonly array $term_ids = array()
	) {}

	/**
	 * The terms memories carry for this record; empty when no memory carries one yet.
	 *
	 * @return int[]
	 */
	public function terms(): array {
		if ( $this->term_ids ) {
			return $this->term_ids;
		}
		return null !== $this->resolved_term_id ? array( $this->resolved_term_id ) : array();
	}

	/** The same record with another number of memories (the number counted for one collection). */
	public function with_count( int $memory_count ): self {
		return new self(
			$this->entity_type,
			$this->source_entry_id,
			$this->display_name,
			$this->legacy_index_value,
			$this->resolved_term_id,
			max( 0, $memory_count ),
			$this->start_year,
			$this->end_year,
			$this->active,
			$this->parent_entry_ids,
			$this->source_system,
			$this->council_entry_ids,
			$this->term_ids
		);
	}

	/** The entry id of the record's state; 0 when none is recorded. */
	public function state_id(): int {
		return (int) ( $this->parent_entry_ids['state'] ?? 0 );
	}

	/** "1937 – 2023", "Since 1937", "Until 2023" or nothing. */
	public function years(): string {
		if ( $this->start_year && $this->end_year ) {
			return $this->start_year === $this->end_year ? (string) $this->start_year : $this->start_year . ' – ' . $this->end_year;
		}
		if ( $this->start_year ) {
			return 'Since ' . $this->start_year;
		}
		if ( $this->end_year ) {
			return 'Until ' . $this->end_year;
		}
		return '';
	}

	/** The letter the record is filed under: A to Z, or # for anything else. */
	public function initial(): string {
		$first = strtoupper( substr( ltrim( $this->display_name ), 0, 1 ) );
		return ( $first >= 'A' && $first <= 'Z' ) ? $first : '#';
	}
}
