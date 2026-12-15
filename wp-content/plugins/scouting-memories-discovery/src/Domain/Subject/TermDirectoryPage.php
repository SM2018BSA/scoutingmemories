<?php
namespace ScoutingMemories\Discovery\Domain\Subject;

/**
 * One page of a list of terms.
 *
 * One job: take the whole list (each term with how many memories it holds), leave out the
 * empty ones when asked, and work out what this page shows. Nothing is read or stored.
 */
final class TermDirectoryPage {

	public const PER_PAGE = 48;

	/** @var array<int,array{term:SubjectTerm,count:int}> The terms on this page. */
	public readonly array $items;

	/** How many terms the list shows, on all pages together. */
	public readonly int $matching;

	/** How many terms sit under the chosen term, shown or not. */
	public readonly int $total;

	public readonly int $pages;

	/**
	 * @param array<int,array{term:SubjectTerm,count:int}> $all
	 */
	public function __construct( array $all, bool $hide_empty, public readonly int $page ) {
		$this->total = count( $all );

		$shown = $hide_empty
			? array_values( array_filter( $all, static fn( array $row ): bool => $row['count'] > 0 ) )
			: array_values( $all );

		$this->matching = count( $shown );
		$this->pages    = max( 1, (int) ceil( $this->matching / self::PER_PAGE ) );
		$this->items    = array_slice( $shown, ( min( max( 1, $page ), $this->pages ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
	}

	/** The number of the first term on this page (1 when the list is empty). */
	public function first_number(): int {
		return ( min( max( 1, $this->page ), $this->pages ) - 1 ) * self::PER_PAGE + 1;
	}

	public function last_number(): int {
		return $this->first_number() + count( $this->items ) - 1;
	}
}
