<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyBuilder;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 9: the recommended collections and sub-collections.
 *
 * One job: work out the tree of recommendations from this scan's numbers and write onto it
 * what people already decided about the same lines on earlier scans. It looks at a few
 * dozen lines, so it is one step; a step done again starts by clearing what it wrote.
 */
final class HierarchyStage implements Stage {

	public function __construct( private HierarchyBuilder $builder ) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$this->builder->build( $run );
		return new StageResult( true );
	}
}
