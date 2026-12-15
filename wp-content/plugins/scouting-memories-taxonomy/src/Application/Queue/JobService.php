<?php
namespace ScoutingMemories\Taxonomy\Application\Queue;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\CollectionMemories;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\JobRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\MemoryScope;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue\JobScheduler;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a person may do with the processing queue.
 *
 * One job: start a job, and pause, resume, cancel or retry one, each time checking the
 * person's right first. (One job can start without a person: see enqueue_one_unasked().) A job is a dry run unless the caller says otherwise: a dry run
 * reads memories and reports what it would suggest, and changes nothing.
 */
final class JobService {

	private const RIGHT = 'smt_run_queue';

	/** The most memory numbers one job may be handed. */
	private const MOST_LISTED = 1000;

	/** A job's list of memories is kept in one row; this keeps that row's statement far under 16,000 characters. */
	private const LIST_ROOM = 7000;

	public function __construct(
		private JobRepository $jobs,
		private JobStates $states,
		private JobScheduler $scheduler,
		private MemoryScope $scope,
		private ResultRepository $results,
		private ClassificationService $classification,
		private Settings $settings,
		private JobRunner $runner
	) {}

	/**
	 * Start a job (contract 6.1, enqueue_scan).
	 *
	 * @param array<string,mixed> $scope mode, post_ids, collection_id, dry_run (default true), batch_size.
	 * @return array<string,mixed> Adds job_id.
	 */
	public function enqueue( array $scope ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		return $this->start( $scope, get_current_user_id() );
	}

	/**
	 * The plugin itself queues one memory for a real job, with no person asking: a memory whose
	 * PDF text has just become complete (CompletedPdfText). It can do nothing else: one memory,
	 * a real job, approved subjects and validated rules only. The job is kept as started by
	 * nobody (user 0).
	 *
	 * @return array<string,mixed> Adds job_id.
	 */
	public function enqueue_one_unasked( int $post_id ): array {
		return $this->start(
			array(
				'mode'     => JobMode::POSTS,
				'post_ids' => array( $post_id ),
				'dry_run'  => false,
			),
			0
		);
	}

	/**
	 * @param array<string,mixed> $scope
	 * @return array<string,mixed>
	 */
	private function start( array $scope, int $user_id ): array {
		if ( ! $this->scheduler->is_available() ) {
			return Answer::error( Answer::BUSY, 'The queue cannot run: Action Scheduler is not loaded on this website.' );
		}

		$mode = (string) ( $scope['mode'] ?? JobMode::FULL );
		if ( ! JobMode::is_mode( $mode ) ) {
			return Answer::error( Answer::INVALID, sprintf( 'There is no job mode called "%s".', $mode ) );
		}
		$dry_run  = ! array_key_exists( 'dry_run', $scope ) || ! empty( $scope['dry_run'] );
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $scope['post_ids'] ?? array() ) ) ) ) );
		sort( $post_ids );

		$collection_id = JobMode::COLLECTION === $mode ? (int) ( $scope['collection_id'] ?? 0 ) : 0;
		if ( JobMode::COLLECTION === $mode && ! $post_ids ) {
			// This plugin never reads a collection itself: it asks, and Discovery answers.
			$held = CollectionMemories::of( $collection_id );
			if ( null === $held ) {
				return Answer::error( Answer::INVALID, 'Nothing answers which memories that collection holds (Scouting Memories Discovery is switched off, or no collection number was given). Hand over the memory numbers as post_ids instead.' );
			}
			if ( ! $held ) {
				return Answer::error( Answer::INVALID, sprintf( 'Collection %d holds no memories.', $collection_id ) );
			}
		} elseif ( JobMode::needs_post_ids( $mode ) && ! $post_ids ) {
			return Answer::error( Answer::INVALID, 'Choose at least one memory.' );
		}
		if ( count( $post_ids ) > self::MOST_LISTED ) {
			return Answer::error( Answer::INVALID, sprintf( 'A job can be handed %d memories at most.', self::MOST_LISTED ) );
		}
		if ( ! $this->classification->rule_set( $dry_run )->rules() ) {
			return Answer::error(
				Answer::INVALID,
				$dry_run
					? 'There are no classification rules yet, so there is nothing to look for.'
					: 'There are no validated rules yet. A real job uses approved subjects and validated rules only. Run a dry run to try draft rules.'
			);
		}

		$kept = array(
			'post_ids'      => JobMode::needs_post_ids( $mode ) ? $post_ids : array(),
			'collection_id' => $collection_id,
		);
		if ( strlen( (string) wp_json_encode( $kept ) ) > self::LIST_ROOM ) {
			return Answer::error( Answer::INVALID, 'That list of memories is too long to keep for one job. Hand over fewer at a time.' );
		}
		foreach ( $this->jobs->find_all( JobStatus::WORKING, 200 ) as $other ) {
			if ( $other['mode'] === $mode && $other['dry_run'] === $dry_run && ( $other['scope']['post_ids'] ?? array() ) === $kept['post_ids'] && (int) ( $other['scope']['collection_id'] ?? 0 ) === $collection_id ) {
				return Answer::error( Answer::CONFLICT, sprintf( 'Job %d is already doing this. Wait for it, or cancel it first.', $other['job_id'] ) ) + array( 'job_id' => $other['job_id'] );
			}
		}

		$batch_size = (int) ( $scope['batch_size'] ?? 0 );
		$batch_size = $batch_size > 0 ? min( $batch_size, $this->settings->batch_size() ) : $this->settings->batch_size();

		$job_id = $this->jobs->add( $mode, $kept, $dry_run, $batch_size, $user_id );
		if ( ! $job_id ) {
			return Answer::error( Answer::BUSY, 'The job could not be kept. Try again.' );
		}
		$this->jobs->update( $job_id, array( 'total' => $this->scope->count( (array) $this->jobs->find( $job_id ) ) ) );

		if ( $dry_run ) {
			$this->forget_old_dry_runs();
		}
		$this->scheduler->schedule( $job_id );

		return Answer::ok( array( 'job_id' => $job_id ) );
	}

	/** @return array<string,mixed> */
	public function pause( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		if ( ! JobStatus::is_working( $job['status'] ) ) {
			return Answer::error( Answer::CONFLICT, 'Only a job that is still working can be paused.' );
		}
		if ( $job['paused'] ) {
			return Answer::error( Answer::CONFLICT, 'The job is already paused.' );
		}
		$this->jobs->update( $job_id, array( 'paused' => 1 ) );
		$this->scheduler->unschedule( $job_id );
		return Answer::ok( array( 'job_id' => $job_id ) );
	}

	/** @return array<string,mixed> */
	public function resume( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		if ( ! $job['paused'] || ! JobStatus::is_working( $job['status'] ) ) {
			return Answer::error( Answer::CONFLICT, 'The job is not paused.' );
		}
		$this->jobs->update( $job_id, array( 'paused' => 0 ) );
		$this->scheduler->schedule( $job_id );
		return Answer::ok( array( 'job_id' => $job_id ) );
	}

	/**
	 * Stop a job for good. What it already found stays as it is; nothing is filed by cancelling.
	 *
	 * @return array<string,mixed>
	 */
	public function cancel( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		if ( ! JobStatus::is_working( $job['status'] ) ) {
			return Answer::error( Answer::CONFLICT, 'Only a job that is still working can be cancelled.' );
		}
		if ( ! $this->states->move( $job_id, $job['status'], JobStatus::CANCELLED ) ) {
			return Answer::error( Answer::BUSY, 'The job moved on while you clicked. Look at it again.' );
		}
		$this->jobs->update( $job_id, array( 'paused' => 0 ) );
		$this->scheduler->unschedule( $job_id );
		return Answer::ok( array( 'job_id' => $job_id ) );
	}

	/**
	 * Try again: a failed job goes on from where it stopped, and the memories a job could
	 * not read are read once more.
	 *
	 * @return array<string,mixed>
	 */
	public function retry( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		$failed = array_values( array_filter( array_map( 'intval', array_keys( $job['failed_posts'] ) ) ) );
		$stuck  = JobStatus::FAILED === $job['status'];

		if ( ! in_array( $job['status'], array( JobStatus::FAILED, JobStatus::COMPLETED, JobStatus::AWAITING_REVIEW ), true ) ) {
			return Answer::error( Answer::CONFLICT, 'Only a job that has stopped can be tried again.' );
		}
		if ( ! $stuck && ! $failed ) {
			return Answer::error( Answer::CONFLICT, 'This job read every memory. There is nothing to try again.' );
		}
		if ( ! $this->states->move( $job_id, $job['status'], JobStatus::PENDING ) ) {
			return Answer::error( Answer::BUSY, 'The job moved on while you clicked. Look at it again.' );
		}

		$scope              = $job['scope'];
		$scope['retry_ids'] = array_values( array_unique( array_merge( (array) ( $scope['retry_ids'] ?? array() ), $failed ) ) );
		$this->jobs->update(
			$job_id,
			array(
				'scope'        => $scope,
				'failed_posts' => array(),
				'failed'       => 0,
				'paused'       => 0,
				'finished_at'  => null,
			)
		);
		$this->scheduler->schedule( $job_id );
		return Answer::ok(
			array(
				'job_id'   => $job_id,
				'retrying' => count( $scope['retry_ids'] ),
			)
		);
	}

	/** @return array<string,mixed> Adds job. */
	public function get( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		return Answer::ok( array( 'job' => $this->described( $job ) ) );
	}

	/**
	 * Run a working job's next step now, in this request: the Processing Queue page asks for
	 * this while a person has it open, so a job moves on even on a website whose timetable is
	 * slow or stands still. It is the very step the background queue runs, under the same
	 * lock: when the background queue has the step already, this does nothing.
	 *
	 * @return array<string,mixed> Adds job, as it is after the step.
	 */
	public function step_now( int $job_id ): array {
		$job = $this->changeable( $job_id );
		if ( isset( $job['ok'] ) ) {
			return $job;
		}
		if ( JobStatus::is_working( $job['status'] ) && ! $job['paused'] ) {
			$this->runner->step( $job_id );
		}
		return $this->get( $job_id );
	}

	/** @return array<string,mixed> Adds jobs, newest first. */
	public function list( int $limit = 30, int $offset = 0 ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$this->ensure_running();
		return Answer::ok( array( 'jobs' => array_map( array( $this, 'described' ), $this->jobs->find_all( array(), $limit, $offset ) ) ) );
	}

	/**
	 * A job that should be working but has no step waiting (the website was restarted in the
	 * middle of one, say) gets its next step queued again.
	 */
	public function ensure_running(): void {
		if ( ! $this->scheduler->is_available() ) {
			return;
		}
		foreach ( $this->jobs->find_all( JobStatus::WORKING, 50 ) as $job ) {
			if ( ! $job['paused'] && ! $this->scheduler->is_waiting( $job['job_id'] ) && ! $this->scheduler->is_running( $job['job_id'] ) ) {
				$this->scheduler->schedule( $job['job_id'] );
			}
		}
	}

	/**
	 * The plugin is being switched off: take its waiting steps out of the queue and mark its
	 * unfinished jobs paused. Nothing is deleted; Resume carries on after it is switched on again.
	 */
	public function stand_down(): void {
		$this->scheduler->unschedule_all();
		foreach ( $this->jobs->find_all( JobStatus::WORKING, 200 ) as $job ) {
			$this->jobs->update( $job['job_id'], array( 'paused' => 1 ) );
		}
	}

	/**
	 * @param array<string,mixed> $job
	 * @return array<string,mixed> The job with what a screen also shows.
	 */
	private function described( array $job ): array {
		$job['mode_label']      = JobMode::LABELS[ $job['mode'] ] ?? $job['mode'];
		$job['found']           = $this->results->job_summary( $job['job_id'] );
		$job['pending_results'] = $job['dry_run'] ? 0 : $this->results->pending_in_job( $job['job_id'] );
		$job['problem']         = (string) ( $job['failed_posts'][0] ?? '' );
		$job['retrying']        = count( (array) ( $job['scope']['retry_ids'] ?? array() ) );
		$job['posts_listed']    = count( (array) ( $job['scope']['post_ids'] ?? array() ) );
		unset( $job['failed_posts'][0], $job['scope'] );
		return $job;
	}

	/** A dry run's results are a report; only the newest few reports are kept. */
	private function forget_old_dry_runs(): void {
		$kept = 0;
		foreach ( $this->jobs->find_all( array( JobStatus::COMPLETED, JobStatus::CANCELLED, JobStatus::FAILED ), 200 ) as $job ) {
			if ( $job['dry_run'] && ++$kept > Config::limit( 'dry_runs_kept' ) ) {
				$this->results->forget_job( $job['job_id'] );
			}
		}
	}

	/** @return array<string,mixed> The job, or the answer that says why not. */
	private function changeable( int $job_id ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		return $this->jobs->find( $job_id ) ?? Answer::error( Answer::NOT_FOUND, sprintf( 'There is no job %d.', $job_id ) );
	}

	/** @return array<string,mixed> */
	private static function not_allowed(): array {
		return Answer::error( Answer::NOT_ALLOWED, 'You may not run the processing queue.' );
	}
}
