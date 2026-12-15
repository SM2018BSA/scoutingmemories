<?php
namespace ScoutingMemories\Analysis\Application\Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One report of a finished scan.
 *
 * A report only reads this plugin's own tables (and, for titles and present settings, the
 * memories themselves). The dashboard screen, the CSV file and the command line all show
 * the same rows.
 *
 * A cell of a row is a number, a piece of text, or an array with "text" and one of:
 * "url" (a link), or "view" and "id" (a link to another view of the Archive Analysis page).
 */
interface Report {

	/** The short name in addresses and on the command line. */
	public function key(): string;

	/** The name a person reads. */
	public function title(): string;

	/** One or two plain sentences on what the report shows and how to read it. */
	public function intro(): string;

	/** @return array<string,string> Column key => heading. */
	public function columns(): array;

	/** @return array<string,string> The choices of the report's drop-down list: value => words. Empty when it has none. */
	public function choices(): array;

	/** Whether the search box means anything for this report. */
	public function has_search(): bool;

	/**
	 * One page of the report.
	 *
	 * @param array<string,mixed>                                         $run  The scan's row.
	 * @param array{search?:string,show?:string,limit?:int,offset?:int}   $args
	 * @return array{total:int,rows:array<int,array<string,mixed>>,summary?:string[]}
	 */
	public function page( array $run, array $args ): array;
}
