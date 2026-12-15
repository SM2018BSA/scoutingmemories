<?php
namespace ScoutingMemories\Discovery\Domain\HistoricalEntity;

/**
 * One page of a list of lodges, camps or councils, after the visitor's choices.
 *
 * One job: take a list (all of one type, or one state's) and the choices (words to look for,
 * a letter, whether the ones with no memories are shown too, the page) and work out what
 * this page shows. Nothing is read or stored.
 */
final class EntityDirectoryPage {

	public const PER_PAGE = 48;

	/** @var EntityReference[] The records on this page. */
	public readonly array $items;

	/** How many records match the choices, on all pages together. */
	public readonly int $matching;

	/** How many records the list holds before any choice. */
	public readonly int $total;

	/** How many of them have at least one memory. */
	public readonly int $with_memories;

	/** How many records match the words typed (all of them when none are typed) and have no memory. */
	public readonly int $without;

	public readonly int $pages;

	/** @var string[] The letters that have at least one record, in order. */
	public readonly array $letters;

	/** True when the list, before a letter is chosen, does not fit on one page. */
	public readonly bool $long;

	/**
	 * @param EntityReference[] $all
	 * @param bool              $with_empty Also show the records with no memories.
	 */
	public function __construct(
		array $all,
		public readonly string $search,
		public readonly string $letter,
		public readonly bool $with_empty,
		public readonly int $page
	) {
		$this->total = count( $all );

		$with_memories = 0;
		$without       = 0;
		$listed        = 0;
		$letters       = array();
		$matching      = array();
		foreach ( $all as $entity ) {
			$has_memories = $entity->memory_count > 0;
			if ( $has_memories ) {
				++$with_memories;
			}
			if ( '' !== $search && false === stripos( $entity->display_name, $search ) ) {
				continue;
			}
			if ( ! $has_memories ) {
				++$without;
				if ( ! $with_empty ) {
					continue;
				}
			}
			++$listed;
			// The letter row shows what the other choices leave, so no letter leads nowhere.
			$letters[ $entity->initial() ] = true;
			if ( '' !== $letter && $entity->initial() !== $letter ) {
				continue;
			}
			$matching[] = $entity;
		}
		ksort( $letters );
		// "#" (names that start with a number) reads best at the end.
		if ( isset( $letters['#'] ) ) {
			unset( $letters['#'] );
			$letters['#'] = true;
		}

		$this->with_memories = $with_memories;
		$this->without       = $without;
		$this->long          = $listed > self::PER_PAGE;
		$this->letters       = array_map( 'strval', array_keys( $letters ) );
		$this->matching      = count( $matching );
		$this->pages         = max( 1, (int) ceil( $this->matching / self::PER_PAGE ) );
		$this->items         = array_slice( $matching, ( min( $page, $this->pages ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
	}

	/** How many matching records are not shown because they have no memory. */
	public function left_out(): int {
		return $this->with_empty ? 0 : $this->without;
	}

	/** The number of the first record on this page (1 when the list is empty). */
	public function first_number(): int {
		return ( min( $this->page, $this->pages ) - 1 ) * self::PER_PAGE + 1;
	}

	public function last_number(): int {
		return $this->first_number() + count( $this->items ) - 1;
	}
}
