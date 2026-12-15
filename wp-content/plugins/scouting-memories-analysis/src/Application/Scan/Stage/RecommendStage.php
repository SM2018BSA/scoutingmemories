<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Application\Recommendation\RecommendationBuilder;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 8: candidate collections and recommendations.
 *
 * One job: clear this scan's recommendations (there are none, unless this step is being
 * done again), work them out, and write onto them what people already decided about the
 * same candidates on earlier scans. It looks at a few hundred candidates, so it is one step.
 */
final class RecommendStage implements Stage {

	public function __construct(
		private RecommendationBuilder $builder,
		private RecommendationRepository $recommendations
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$this->recommendations->delete_run( (int) $run['id'] );
		$this->builder->build( $run );
		$this->recommendations->apply_decisions( (int) $run['id'] );
		return new StageResult( true );
	}
}
