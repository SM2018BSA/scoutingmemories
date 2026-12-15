<?php
namespace ScoutingMemories\Taxonomy\Application\Queue;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Application\Filing\FilingService;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Classification\RuleSet;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentStates;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\JobRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Locks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\MemoryScope;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue\JobScheduler;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One step of one job.
 *
 * One job: read the next few memories of a job (25 at most, 20 seconds at most), classify
 * them, keep the results, and queue the next step. Each step is safe to run twice: what a
 * step kept for a memory is removed before it is kept again, and the job only moves past a
 * memory once that memory is done. One memory that cannot be read is noted and skipped; it
 * never stops the job.
 *
 * A dry run keeps its results as a report and nothing else. A real job puts results in
 * front of a historian; the only results it files by itself are the ones a validated rule
 * with automatic filing found as "primary" with no open question.
 */
final class JobRunner {

	/** Extra seconds a step's lock outlives the step's own time limit. */
	private const LOCK_SLACK = 120;

	/** A job stops when this many of its memories could not be read. */
	private const MOST_UNREADABLE = 50;

	public function __construct(
		private JobRepository $jobs,
		private JobStates $states,
		private JobScheduler $scheduler,
		private MemoryScope $scope,
		private ClassificationService $classification,
		private DocumentBuilder $documents,
		private DocumentStates $document_states,
		private ResultRepository $results,
		private FilingService $filing,
		private Locks $locks,
		private Settings $settings
	) {}

	public function step( int $job_id ): void {
		$job = $this->jobs->find( $job_id );
		if ( ! $job || $job['paused'] || ! JobStatus::is_working( $job['status'] ) ) {
			return;
		}
		$lock  = 'job:' . $job_id;
		$owner = $this->locks->acquire( $lock, $this->settings->batch_seconds() + self::LOCK_SLACK );
		if ( null === $owner ) {
			return; // Another worker has this job's step.
		}

		$again = false;
		try {
			// The job is read again now that the lock is held. Between the first look and the
			// lock another worker may have finished a step (the page that keeps a job moving and
			// the background queue ask at the same time): the place to go on from is the one
			// that worker left, not the one seen before. Otherwise 25 memories are read twice.
			$job = $this->jobs->find( $job_id );
			if ( $job && ! $job['paused'] && JobStatus::is_working( $job['status'] ) ) {
				$again = JobStatus::APPLYING === $job['status'] ? $this->finish( $job ) : $this->read_batch( $job );
			}
		} catch ( \Throwable $problem ) {
			$this->fail( $job_id, $problem->getMessage() );
		} finally {
			$this->locks->release( $lock, $owner );
		}

		if ( $again ) {
			$now = $this->jobs->find( $job_id );
			if ( $now && ! $now['paused'] && JobStatus::is_working( $now['status'] ) ) {
				$this->scheduler->schedule( $job_id );
			}
		}
	}

	/**
	 * @param array<string,mixed> $job
	 * @return bool Whether another step is needed.
	 */
	private function read_batch( array $job ): bool {
		$job_id = $job['job_id'];
		$set    = $this->classification->rule_set( $job['dry_run'] );
		$hash   = $set->hash();

		if ( JobStatus::PENDING === $job['status'] || $hash !== $job['rule_set_hash'] ) {
			$this->jobs->update(
				$job_id,
				array_filter(
					array(
						'rule_set_hash' => $hash,
						'started_at'    => '' === $job['started_at'] ? current_time( 'mysql', true ) : null,
					)
				)
			);
		}

		$retry = array_values( array_filter( array_map( 'intval', (array) ( $job['scope']['retry_ids'] ?? array() ) ) ) );
		$ids   = $retry ? array_slice( $retry, 0, $job['batch_size'] ) : $this->scope->next( $job, $job['cursor_post_id'], $job['batch_size'] );
		if ( ! $ids ) {
			return $this->finish( $job );
		}

		$deadline = microtime( true ) + $this->settings->batch_seconds();
		$with_ocr = JobMode::reads_pdf_text( $job['mode'] );
		$failed   = array();
		$handled  = array();
		$status   = $job['status'];

		// Extracting: read each memory's words (its own text, its Subject field, its PDF text).
		$status = $this->phase( $job_id, $status, JobStatus::EXTRACTING );
		$read   = array();
		foreach ( $ids as $post_id ) {
			if ( $read && microtime( true ) > $deadline ) {
				break; // Out of time: the rest wait for the next step.
			}
			try {
				$read[ $post_id ] = $this->documents->build( $post_id, $with_ocr );
			} catch ( \Throwable $problem ) {
				$failed[ $post_id ] = $problem->getMessage();
			}
			$handled[] = $post_id;
		}

		// A memory that has not changed since it was last classified with these same rules is not read again.
		$known = $job['dry_run'] || JobMode::ignores_unchanged( $job['mode'] ) || $retry ? array() : $this->document_states->get( array_keys( $read ) );

		// Normalizing: cut the text into words.
		$status   = $this->phase( $job_id, $status, JobStatus::NORMALIZING );
		$prepared = array();
		foreach ( $read as $post_id => $document ) {
			if ( null === $document ) {
				// Not a memory. When a person handed the numbers over, the job says so; otherwise the
				// memory was deleted since the job began, and is passed over.
				if ( ! empty( $job['scope']['post_ids'] ) ) {
					$failed[ $post_id ] = 'There is no memory with this number that can be read.';
				}
				continue;
			}
			if ( isset( $known[ $post_id ] ) && $known[ $post_id ]['content_hash'] === $document['content_hash'] && $known[ $post_id ]['rule_set_hash'] === $hash ) {
				continue;
			}
			try {
				$prepared[ $post_id ] = $this->classification->prepare( $document );
			} catch ( \Throwable $problem ) {
				$failed[ $post_id ] = $problem->getMessage();
			}
		}

		// Matching: run the rules.
		$status = $this->phase( $job_id, $status, JobStatus::MATCHING );
		$found  = array();
		foreach ( $prepared as $post_id => $document ) {
			try {
				$found[ $post_id ] = $this->classification->classify_prepared( $document, $set );
			} catch ( \Throwable $problem ) {
				$failed[ $post_id ] = $problem->getMessage();
			}
		}

		// Validating: decide what each result is, and keep it.
		$status = $this->phase( $job_id, $status, JobStatus::VALIDATING );
		foreach ( $found as $post_id => $results ) {
			try {
				$results = (array) apply_filters( 'sm_taxonomy_results', $results, $read[ $post_id ] );
				$this->keep( $job, $post_id, $results, $set );
				if ( ! $job['dry_run'] ) {
					$this->document_states->remember( $post_id, (string) $read[ $post_id ]['content_hash'], $hash );
				}
			} catch ( \Throwable $problem ) {
				$failed[ $post_id ] = $problem->getMessage();
			}
		}

		$this->note_progress( $job, $handled, $failed, (bool) $retry );
		return true;
	}

	/**
	 * @param array<string,mixed>            $job
	 * @param array<int,array<string,mixed>> $results
	 */
	private function keep( array $job, int $post_id, array $results, RuleSet $set ): void {
		$job_id = $job['job_id'];
		$rules  = array();
		foreach ( $set->rules() as $rule ) {
			$rules[ $rule->rule_key ] = $rule;
		}

		$this->results->forget_for_job_post( $job_id, $post_id );
		if ( ! $job['dry_run'] ) {
			$this->results->forget_pending_for_post( $post_id ); // An older job's open suggestions are replaced by this one's.
		}

		foreach ( $results as $result ) {
			$entry = $set->entry( (string) ( $result['entry_key'] ?? '' ) );
			$rule  = $rules[ (string) ( $result['rule_key'] ?? '' ) ] ?? null;
			if ( ! $entry || ! $rule ) {
				continue;
			}
			$review_status = ResultRepository::PENDING;

			if ( ! $job['dry_run'] ) {
				$decided = $this->results->decided( $post_id, $entry->id );
				if ( $decided && in_array( $decided['review_status'], array( ResultRepository::APPROVED, ResultRepository::AUTO ), true ) ) {
					continue; // Already approved: not suggested twice.
				}
				if ( $decided && ResultRepository::REJECTED === $decided['review_status'] && $decided['content_hash'] === $result['content_hash'] && (int) $decided['rule_version'] === (int) $result['rule_version'] && (int) $decided['rule_id'] === $rule->id ) {
					continue; // A historian said no, and neither the memory nor the rule has changed since.
				}
				$alone = $rule->is_validated() && $rule->auto_apply && $entry->is_approved()
					&& Classifier::PRIMARY === $result['relationship'] && empty( $result['needs_review'] );
				if ( $alone && true === apply_filters( 'sm_taxonomy_auto_apply_allowed', true, $result ) ) {
					$review_status = ResultRepository::AUTO;
				}
			}
			$this->results->add( $job_id, $result, $entry->id, $rule->id, $review_status );
		}
	}

	/**
	 * @param array<string,mixed> $job
	 * @param int[]               $handled The memories this step got to, in order.
	 * @param array<int,string>   $failed  Memory => why it could not be read.
	 */
	private function note_progress( array $job, array $handled, array $failed, bool $retrying ): void {
		$fresh        = $this->jobs->find( $job['job_id'] ) ?? $job;
		$failed_posts = $fresh['failed_posts'];
		foreach ( $failed as $post_id => $why ) {
			$failed_posts[ $post_id ] = self::reason( $why );
		}
		$changes = array(
			'failed_posts' => $failed_posts,
			'failed'       => count( array_filter( array_keys( $failed_posts ) ) ),
		);
		if ( $retrying ) {
			$scope              = $fresh['scope'];
			$scope['retry_ids'] = array_values( array_diff( array_map( 'intval', (array) ( $scope['retry_ids'] ?? array() ) ), $handled ) );
			$changes['scope']   = $scope;
		} else {
			$changes['cursor_post_id'] = max( $fresh['cursor_post_id'], $handled ? max( $handled ) : 0 );
		}
		$changes['done'] = $fresh['done'] + count( $handled ) - count( $failed );
		$this->jobs->update( $job['job_id'], $changes );

		// So many unreadable memories mean one cause, not many: stop, so a person can look.
		if ( $changes['failed'] >= self::MOST_UNREADABLE ) {
			throw new \RuntimeException( sprintf( '%d memories could not be read, so the job stopped. Find the cause, then press Retry: it reads them again and goes on.', (int) $changes['failed'] ) );
		}
	}

	/**
	 * Every memory is read. A dry run is complete. A real job files what may be filed
	 * automatically, one batch a step, and then waits for a historian if anything is open.
	 *
	 * @param array<string,mixed> $job
	 * @return bool Whether another step is needed.
	 */
	private function finish( array $job ): bool {
		$job_id = $job['job_id'];
		if ( $job['dry_run'] ) {
			$this->states->move( $job_id, $job['status'], JobStatus::COMPLETED );
			return false;
		}
		if ( ! $this->states->move( $job_id, $job['status'], JobStatus::APPLYING ) ) {
			return false;
		}
		if ( $this->filing->automatic_waiting( $job_id ) > 0 ) {
			$answer = $this->filing->file_automatic( $job_id );
			$busy   = ! $answer['ok'] && Answer::BUSY === ( $answer['errors'][0]['code'] ?? '' );
			$moved  = $answer['ok'] && $answer['filed'] > 0;
			if ( $busy || ( $moved && $this->filing->automatic_waiting( $job_id ) > 0 ) ) {
				return true; // Another batch held the lock, or there is more to file: the next step goes on.
			}
		}
		$this->states->move( $job_id, JobStatus::APPLYING, $this->results->pending_in_job( $job_id ) > 0 ? JobStatus::AWAITING_REVIEW : JobStatus::COMPLETED );
		return false;
	}

	/** Move the job to the next phase. A job that was cancelled in the meantime stops here. */
	private function phase( int $job_id, string $from, string $to ): string {
		if ( ! $this->states->move( $job_id, $from, $to ) ) {
			throw new \RuntimeException( 'The job was stopped while a step was running.' );
		}
		return $to;
	}

	private function fail( int $job_id, string $why ): void {
		$job = $this->jobs->find( $job_id );
		if ( ! $job || ! JobStatus::is_working( $job['status'] ) ) {
			return;
		}
		$failed_posts    = $job['failed_posts'];
		$failed_posts[0] = self::reason( $why, 200 );
		$this->jobs->update( $job_id, array( 'failed_posts' => $failed_posts ) );
		$this->states->move( $job_id, $job['status'], JobStatus::FAILED );
	}

	/**
	 * Why something failed, short and in plain letters only. The reasons of one job are kept
	 * together in one row, and no SQL statement may pass 16,000 characters.
	 */
	private static function reason( string $why, int $length = 100 ): string {
		$plain = (string) preg_replace( '/[^A-Za-z0-9 .,:;()_\/#%-]+/', ' ', $why );
		return trim( substr( (string) preg_replace( '/\s+/', ' ', $plain ), 0, $length ) );
	}
}
