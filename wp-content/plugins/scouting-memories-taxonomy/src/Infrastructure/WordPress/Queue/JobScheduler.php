<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks Action Scheduler to run the next step of a job.
 *
 * One job: put "run the next step of job N" in the queue (group sm-taxonomy, hook
 * smt_run_job_step), never twice for the same job, and take it out again when a job is
 * paused or cancelled. It touches only actions of its own hook in its own group.
 */
final class JobScheduler {

	public function is_available(): bool {
		return ActionSchedulerLoader::is_available();
	}

	/** Queue the next step, unless one is already waiting. */
	public function schedule( int $job_id ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}
		if ( $this->is_waiting( $job_id ) ) {
			return true;
		}
		return (bool) as_enqueue_async_action( Config::queue_hook(), array( $job_id ), Config::queue_group() );
	}

	/** Whether a step for this job is waiting in the queue. */
	public function is_waiting( int $job_id ): bool {
		return $this->has( $job_id, \ActionScheduler_Store::STATUS_PENDING );
	}

	/** Whether a step for this job is being worked on right now. */
	public function is_running( int $job_id ): bool {
		return $this->has( $job_id, \ActionScheduler_Store::STATUS_RUNNING );
	}

	/** Take this job's waiting steps out of the queue. */
	public function unschedule( int $job_id ): void {
		if ( $this->is_available() ) {
			as_unschedule_all_actions( Config::queue_hook(), array( $job_id ), Config::queue_group() );
		}
	}

	/** Take every waiting step of every job out of the queue (the plugin is being switched off). */
	public function unschedule_all(): void {
		if ( $this->is_available() ) {
			// By hook alone: the hook is this plugin's own, so nothing else can be caught.
			as_unschedule_all_actions( Config::queue_hook() );
		}
	}

	private function has( int $job_id, string $status ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}
		return (bool) as_get_scheduled_actions(
			array(
				'hook'     => Config::queue_hook(),
				'args'     => array( $job_id ),
				'group'    => Config::queue_group(),
				'status'   => $status,
				'per_page' => 1,
			),
			'ids'
		);
	}
}
