<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 4: counts.
 *
 * One job: work out, for every phrase, in how many memories it is, how many of those are
 * public, in how many titles, Subject fields and PDFs, and its weight. A slice of phrases
 * at a time, until half the step's time is gone (see StepBudget::half_time_is_up).
 */
final class CountStage implements Stage {

	private const SLICE = 5000;

	public function __construct( private TermStore $terms ) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$run_id = (int) $run['id'];
		$done   = (int) $run['stage_cursor'];

		do {
			$first = $this->terms->next_id( $run_id, $done );
			if ( $first < 1 ) {
				return new StageResult( true );
			}
			$done = $first + self::SLICE - 1;
			$this->terms->count_range( $run_id, $first, $done, (int) $run['documents'] );
		} while ( ! $budget->half_time_is_up() );

		return new StageResult( false, array( 'stage_cursor' => $done ) );
	}
}
