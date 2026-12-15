<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CooccurrenceStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 6: which phrases are found together.
 *
 * One job: for the strongest phrases of the scan (200 unless the scan's numbers say
 * otherwise), count the memories that are about both of two phrases. A few phrases at a
 * time; the list of the strongest is the same every time it is asked for, so the place
 * marker is simply how many have been done.
 */
final class TogetherStage implements Stage {

	private const AT_A_TIME = 20;

	public function __construct(
		private TermQueries $queries,
		private CooccurrenceStore $together
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$settings  = (array) $run['settings'];
		$run_id    = (int) $run['id'];
		$too_many  = (int) floor( (float) ( $settings['max_document_share'] ?? 0.25 ) * max( 1, (int) $run['public_documents'] ) );
		$strongest = $this->queries->strongest( $run_id, (int) ( $settings['cooccurrence_terms'] ?? 200 ), max( 1, $too_many ) );
		$done      = (int) $run['stage_cursor'];

		while ( $done < count( $strongest ) ) {
			$this->together->work_out(
				$run_id,
				array_slice( $strongest, $done, self::AT_A_TIME ),
				$strongest,
				(int) ( $settings['cooccurrence_min_documents'] ?? 2 )
			);
			$done += self::AT_A_TIME;
			if ( $budget->half_time_is_up() ) {
				break;
			}
		}

		return new StageResult( $done >= count( $strongest ), array( 'stage_cursor' => $done ) );
	}
}
