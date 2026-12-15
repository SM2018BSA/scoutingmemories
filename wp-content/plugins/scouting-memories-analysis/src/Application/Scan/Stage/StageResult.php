<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What one step of a stage did.
 *
 * One job: carry "is the stage finished?" and the columns of the scan's row to change
 * (the place markers and the totals).
 */
final class StageResult {

	/** @param array<string,int|string> $fields Columns of the scan's row => new values. */
	public function __construct(
		public readonly bool $finished,
		public readonly array $fields = array()
	) {}
}
