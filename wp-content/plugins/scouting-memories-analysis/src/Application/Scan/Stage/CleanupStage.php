<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CooccurrenceStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\SubjectValueStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 10: clears out old scans.
 *
 * One job: the newest three finished scans are kept (this one included). Older ones, and
 * scans that were cancelled, are removed from this plugin's own tables, a slice at a time.
 * Nothing outside those tables is touched.
 */
final class CleanupStage implements Stage {

	private const SLICE = 5000;

	public function __construct(
		private RunRepository $runs,
		private TermStore $terms,
		private DocumentStore $documents,
		private SubjectValueStore $subject_values,
		private CooccurrenceStore $together,
		private RecommendationRepository $recommendations,
		private FilingStore $filings,
		private CoverageStore $coverage
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		// This scan is still "running" while it cleans up, so it counts as one of the kept.
		$keep = max( 1, (int) ( $run['settings']['runs_kept'] ?? 3 ) ) - 1;

		foreach ( $this->runs->unwanted( $keep ) as $old_run_id ) {
			while ( $this->terms->delete_slice( $old_run_id, self::SLICE ) ) {
				if ( $budget->half_time_is_up() ) {
					return new StageResult( false );
				}
			}
			while ( $this->documents->delete_slice( $old_run_id, self::SLICE ) ) {
				if ( $budget->half_time_is_up() ) {
					return new StageResult( false );
				}
			}
			while ( $this->filings->delete_slice( $old_run_id, self::SLICE ) ) {
				if ( $budget->half_time_is_up() ) {
					return new StageResult( false );
				}
			}
			$this->coverage->delete_run( $old_run_id );
			$this->together->delete_run( $old_run_id );
			$this->subject_values->delete_run( $old_run_id );
			$this->recommendations->delete_run( $old_run_id );
			$this->runs->delete( $old_run_id );
		}
		return new StageResult( true );
	}
}
