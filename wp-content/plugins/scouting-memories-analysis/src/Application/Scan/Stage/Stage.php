<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Domain\Scan\StepBudget;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One stage of a scan.
 *
 * One job each: do a bounded piece of the stage's work and say whether the stage is
 * finished. A stage keeps its place in the scan's row, so the next step, in the next
 * request, goes on exactly where this one stopped.
 */
interface Stage {

	/**
	 * @param array<string,mixed> $run    The scan's row.
	 * @param StepBudget          $budget How much this step may do.
	 */
	public function run( array $run, StepBudget $budget ): StageResult;
}
