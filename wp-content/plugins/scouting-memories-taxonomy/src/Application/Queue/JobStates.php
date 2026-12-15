<?php
namespace ScoutingMemories\Taxonomy\Application\Queue;

use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\JobRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Moving a job from one state to the next.
 *
 * One job: change a job's state, only when it is still in the state the caller saw, and
 * tell the rest of the site each time (sm_taxonomy_job_status_changed).
 */
final class JobStates {

	public function __construct( private JobRepository $jobs ) {}

	/** True when the job moved. False when it was no longer in $from (someone else moved it first). */
	public function move( int $job_id, string $from, string $to ): bool {
		if ( $from === $to ) {
			return true;
		}
		if ( ! $this->jobs->move( $job_id, $from, $to ) ) {
			return false;
		}
		if ( JobStatus::is_final( $to ) ) {
			$this->jobs->update( $job_id, array( 'finished_at' => current_time( 'mysql', true ) ) );
		}
		do_action( 'sm_taxonomy_job_status_changed', $job_id, $from, $to );
		return true;
	}
}
