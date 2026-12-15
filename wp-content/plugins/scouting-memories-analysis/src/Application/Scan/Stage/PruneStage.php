<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 5: drops what is too rare to matter.
 *
 * One job: a phrase found in only one memory says nothing about the archive; it and its
 * list are removed from this plugin's own tables (never from a memory). A phrase that is
 * the name of an approved subject is always kept. A slice at a time.
 */
final class PruneStage implements Stage {

	private const SLICE = 5000;

	public function __construct( private TermStore $terms ) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$run_id  = (int) $run['id'];
		$done    = (int) $run['stage_cursor'];
		$minimum = (int) ( $run['settings']['min_document_frequency'] ?? 2 );

		do {
			$first = $this->terms->next_id( $run_id, $done );
			if ( $first < 1 ) {
				return new StageResult( true );
			}
			$done = $first + self::SLICE - 1;
			$this->terms->prune_range( $run_id, $first, $done, $minimum );
		} while ( ! $budget->half_time_is_up() );

		return new StageResult( false, array( 'stage_cursor' => $done ) );
	}
}
