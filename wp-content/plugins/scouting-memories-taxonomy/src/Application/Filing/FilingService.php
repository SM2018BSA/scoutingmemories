<?php
namespace ScoutingMemories\Taxonomy\Application\Filing;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\AssignmentLog;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Locks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectLinks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectTaxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filing: approved results become links between memories and subjects.
 *
 * One job: file one batch. This is the system's one change to existing memories, so it is
 * fenced in:
 *   - only results a historian approved, or that a validated rule with automatic filing
 *     found as "primary" with no open question, are filed;
 *   - a passing mention ("incidental") and an "ambiguous" result are never filed;
 *   - one batch at a time, and no more than 200 links in a batch;
 *   - each link is written to the log BEFORE it is made, with whether it was already there;
 *   - links are made only in the taxonomy sm_subject, and nothing else about the memory is
 *     touched;
 *   - the rest of the site is told once per batch (sm_taxonomy_assignments_changed).
 */
final class FilingService {

	private const RIGHT        = 'smt_apply_classifications';
	private const LOCK_SECONDS = 300;

	public function __construct(
		private ResultRepository $results,
		private SubjectTaxonomy $taxonomy,
		private SubjectLinks $links,
		private AssignmentLog $log,
		private Locks $locks
	) {}

	/**
	 * A person files approved results: the ones named, or the next batch of all that wait.
	 *
	 * @param int[] $result_ids
	 * @return array<string,mixed> Adds batch_id, links_added, already_there, skipped, remaining.
	 */
	public function file_approved( array $result_ids = array() ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return Answer::error( Answer::NOT_ALLOWED, 'You may not file memories under subjects.' );
		}
		$waiting = $this->waiting( ResultRepository::APPROVED, $result_ids, 0 );
		return $this->file( $waiting['items'], $waiting['more'], ResultRepository::APPROVED, get_current_user_id() );
	}

	/**
	 * The queue files what a validated rule with automatic filing found in one job.
	 *
	 * @return array<string,mixed>
	 */
	public function file_automatic( int $job_id ): array {
		$waiting = $this->waiting( ResultRepository::AUTO, array(), $job_id );
		return $this->file( $waiting['items'], $waiting['more'], ResultRepository::AUTO, 0 );
	}

	/**
	 * File the subjects a contributor ticked while adding a memory through a form.
	 *
	 * The caller (FormSuggestions) has checked that the memory was just made by that person's
	 * own submission and has kept each choice as an approved result. There is no rights check
	 * here because the contributor is not a historian: they may only say what their own new
	 * memory is about. Every other fence of a batch holds: approved subjects only, logged
	 * before the link is made, one batch at a time, Rollback can undo it.
	 *
	 * @param int[] $result_ids The results made for this one memory. Never empty.
	 * @return array<string,mixed>
	 */
	public function file_chosen( array $result_ids, int $user_id ): array {
		$result_ids = array_values( array_filter( array_map( 'intval', $result_ids ) ) );
		if ( ! $result_ids ) {
			return Answer::error( Answer::INVALID, 'No subject was chosen.' );
		}
		$waiting = $this->waiting( ResultRepository::APPROVED, $result_ids, 0 );
		return $this->file( $waiting['items'], 0, ResultRepository::APPROVED, $user_id );
	}

	/** How many automatic results of a job are not filed yet. */
	public function automatic_waiting( int $job_id ): int {
		$waiting = $this->waiting( ResultRepository::AUTO, array(), $job_id );
		return count( $waiting['items'] ) + $waiting['more'];
	}

	/**
	 * @param int[] $result_ids
	 * @return array{items:array<int,array<string,mixed>>,more:int} The next results to file, and how many wait behind them.
	 */
	private function waiting( string $review_status, array $result_ids, int $job_id ): array {
		if ( $result_ids ) {
			return array(
				'items' => $this->results->find_by_ids( array_slice( $result_ids, 0, Config::limit( 'ids_per_statement' ) ) ),
				'more'  => 0,
			);
		}
		$page = $this->results->query(
			array(
				'review_status' => $review_status,
				'dry_run'       => false,
				'unfiled'       => true,
				'job_id'        => $job_id,
				'per_page'      => 100,
			)
		);
		return array(
			'items' => $page['items'],
			'more'  => max( 0, $page['total'] - count( $page['items'] ) ),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $results
	 * @return array<string,mixed>
	 */
	private function file( array $results, int $more, string $review_status, int $user_id ): array {
		$skipped = array();
		$ready   = array();
		foreach ( $results as $result ) {
			$why = self::refusal( $result, $review_status );
			if ( '' !== $why ) {
				$skipped[] = array(
					'result_id' => $result['result_id'],
					'post_id'   => $result['post_id'],
					'reason'    => $why,
				);
				continue;
			}
			$ready[] = $result;
		}
		if ( ! $ready ) {
			return $skipped
				? Answer::error( Answer::INVALID, array_values( array_unique( array_column( $skipped, 'reason' ) ) ) ) + array( 'skipped' => $skipped )
				: Answer::error( Answer::NOT_FOUND, 'No approved results are waiting to be filed.' );
		}

		$remaining = $more + max( 0, count( $ready ) - Config::limit( 'filing_batch' ) );
		$ready     = array_slice( $ready, 0, Config::limit( 'filing_batch' ) );

		$owner = $this->locks->acquire( Locks::FILING, self::LOCK_SECONDS );
		if ( null === $owner ) {
			return Answer::error( Answer::BUSY, 'Another batch is being filed or undone right now. Try again in a minute.' );
		}

		$batch_id = wp_generate_uuid4();
		$filed    = array();
		$posts    = array();
		$slugs    = array();
		$added    = 0;
		$there    = 0;

		try {
			foreach ( $ready as $result ) {
				$post_id = (int) $result['post_id'];
				$term_id = (int) $result['term_id'];
				$link_id = $this->taxonomy->term_taxonomy_id( $term_id );
				if ( ! $link_id ) {
					$skipped[] = array(
						'result_id' => $result['result_id'],
						'post_id'   => $post_id,
						'reason'    => 'The subject has no term.',
					);
					continue;
				}

				$present = $this->links->has( $post_id, $term_id );
				$log_id  = $this->log->record( $batch_id, $post_id, $link_id, AssignmentLog::ADDED, $present, (int) $result['result_id'], $user_id );

				if ( ! $present && ! $this->links->add( $post_id, $term_id ) ) {
					$this->log->withdraw( $log_id );
					$skipped[] = array(
						'result_id' => $result['result_id'],
						'post_id'   => $post_id,
						'reason'    => 'WordPress could not add the link.',
					);
					continue;
				}

				$filed[]                      = (int) $result['result_id'];
				$posts[ $post_id ]            = $post_id;
				$slugs[ $result['term_slug'] ] = (string) $result['term_slug'];
				$present ? ++$there : ++$added;
			}
			$this->results->set_batch( $filed, $batch_id );
		} finally {
			$this->locks->release( Locks::FILING, $owner );
		}

		if ( $filed ) {
			do_action( 'sm_taxonomy_assignments_changed', array_values( $posts ), array_values( $slugs ), $batch_id, 'applied' );
		}

		return Answer::ok(
			array(
				'batch_id'      => $filed ? $batch_id : '',
				'filed'         => count( $filed ),
				'links_added'   => $added,
				'already_there' => $there,
				'skipped'       => $skipped,
				'remaining'     => $remaining,
			)
		);
	}

	/**
	 * Why a result may not be filed; '' when it may.
	 *
	 * @param array<string,mixed> $result
	 */
	private static function refusal( array $result, string $review_status ): string {
		if ( $result['dry_run'] ) {
			return 'A dry run\'s results are a report. They are never filed.';
		}
		if ( $review_status !== $result['review_status'] ) {
			return 'The result is not approved.';
		}
		if ( '' !== $result['batch_id'] ) {
			return 'The result is already filed.';
		}
		if ( ! in_array( $result['relationship'], array( Classifier::PRIMARY, Classifier::SECONDARY ), true ) ) {
			return 'A passing mention or an ambiguous match is never filed.';
		}
		if ( ! $result['entry_approved'] || ! $result['term_id'] ) {
			return 'The subject is not approved, so it has no term to file under.';
		}
		return '';
	}
}
