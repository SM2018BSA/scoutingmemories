<?php
namespace ScoutingMemories\Taxonomy\Application\Review;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Queue\JobStates;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\JobRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a historian may do with a suggestion.
 *
 * One job: show the review queues, and approve, reject or correct a result, each time
 * checking the person's right first. Approving files nothing: it only says "yes, this is
 * right". Filing approved results is a separate step by a person with the right to file.
 */
final class ReviewService {

	private const RIGHT = 'smt_review';

	public function __construct(
		private ResultRepository $results,
		private EntryRepository $entries,
		private JobRepository $jobs,
		private JobStates $states
	) {}

	/**
	 * A page of results, with what the screen needs to show each memory.
	 *
	 * @param array<string,mixed> $args queue, review_status, job_id, dry_run, entry_key, page, per_page.
	 * @return array<string,mixed> Adds items, total and counts.
	 */
	public function queue( array $args ): array {
		if ( ! current_user_can( self::RIGHT ) && ! current_user_can( 'smt_run_queue' ) ) {
			return self::not_allowed();
		}
		if ( ! empty( $args['entry_key'] ) ) {
			$entry            = $this->entries->find_by_key( (string) $args['entry_key'] );
			$args['entry_id'] = $entry ? $entry->id : -1;
		}
		$page = $this->results->query( $args );
		return Answer::ok(
			array(
				'items'  => array_map( array( self::class, 'shown' ), $page['items'] ),
				'total'  => $page['total'],
				'counts' => $this->results->queue_counts(),
			)
		);
	}

	/** @return array<string,mixed> */
	public function approve( int $result_id ): array {
		$result = $this->open( $result_id );
		if ( isset( $result['ok'] ) ) {
			return $result;
		}
		if ( ! in_array( $result['relationship'], array( Classifier::PRIMARY, Classifier::SECONDARY ), true ) ) {
			return Answer::error( Answer::CONFLICT, 'First say whether the memory is mainly about this subject or partly about it. A passing mention or an unclear match cannot be approved.' );
		}
		if ( ! $result['entry_approved'] ) {
			return Answer::error( Answer::CONFLICT, 'The subject is not approved yet. Approve it in Historical Dictionaries first.' );
		}
		return $this->decide( $result, ResultRepository::APPROVED );
	}

	/** @return array<string,mixed> */
	public function reject( int $result_id ): array {
		$result = $this->open( $result_id, true );
		return isset( $result['ok'] ) ? $result : $this->decide( $result, ResultRepository::REJECTED );
	}

	/**
	 * Take back a decision that has not been filed: the result waits for a historian again.
	 *
	 * @return array<string,mixed>
	 */
	public function reopen( int $result_id ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$result = $this->results->find( $result_id );
		if ( ! $result || $result['dry_run'] ) {
			return self::not_found();
		}
		if ( ! in_array( $result['review_status'], array( ResultRepository::APPROVED, ResultRepository::REJECTED ), true ) || '' !== $result['batch_id'] ) {
			return Answer::error( Answer::CONFLICT, 'Only a decision that has not been filed can be taken back. To take back a filed one, undo its batch on the Rollback screen.' );
		}
		$this->results->update(
			$result_id,
			array(
				'review_status' => ResultRepository::PENDING,
				'reviewed_by'   => get_current_user_id(),
				'reviewed_at'   => current_time( 'mysql', true ),
			)
		);
		return Answer::ok( array( 'result_id' => $result_id ) );
	}

	/**
	 * Correct a result: another subject, or another relationship. It stays in the queue,
	 * marked as corrected, until a historian approves or rejects it.
	 *
	 * @param array<string,mixed> $changes entry_key and/or relationship (primary, secondary, incidental).
	 * @return array<string,mixed>
	 */
	public function correct( int $result_id, array $changes ): array {
		$result = $this->open( $result_id );
		if ( isset( $result['ok'] ) ) {
			return $result;
		}
		$update = array();

		$entry_key = strtolower( trim( (string) ( $changes['entry_key'] ?? '' ) ) );
		if ( '' !== $entry_key && $entry_key !== $result['entry_key'] ) {
			$entry = $this->entries->find_by_key( $entry_key );
			if ( ! $entry || Entry::DEPRECATED === $entry->status ) {
				return Answer::error( Answer::INVALID, sprintf( 'The dictionary has no subject in use with the key %s.', $entry_key ) );
			}
			$update['entry_id'] = $entry->id;
		}

		$relationship = (string) ( $changes['relationship'] ?? '' );
		if ( '' !== $relationship && $relationship !== $result['relationship'] ) {
			if ( ! in_array( $relationship, array( Classifier::PRIMARY, Classifier::SECONDARY, Classifier::INCIDENTAL ), true ) ) {
				return Answer::error( Answer::INVALID, 'Choose one: mainly about the subject, partly about it, or a passing mention.' );
			}
			$update['relationship'] = $relationship;
		}
		if ( ! $update ) {
			return Answer::error( Answer::INVALID, 'Nothing was changed.' );
		}

		// A corrected result no longer carries the questions the correction answered.
		$answered           = isset( $update['entry_id'] ) ? array( 'ambiguous_match', 'unknown_entity', 'entry_not_approved' ) : array( 'ambiguous_match' );
		$update['reasons']  = array_values( array_unique( array_merge( array_diff( $result['reasons'], $answered ), array( 'corrected' ) ) ) );
		$update['needs_review'] = 1;
		$update['reviewed_by']  = get_current_user_id();
		$update['reviewed_at']  = current_time( 'mysql', true );
		$this->results->update( $result_id, $update );

		return Answer::ok( array( 'result' => self::shown( (array) $this->results->find( $result_id ) ) ) );
	}

	/**
	 * Approve several results at once. Each is checked as if it were approved alone.
	 *
	 * @param int[] $result_ids
	 * @return array<string,mixed> Adds approved (how many) and refused (result => why).
	 */
	public function approve_batch( array $result_ids ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$approved = 0;
		$refused  = array();
		foreach ( array_slice( array_values( array_unique( array_filter( array_map( 'intval', $result_ids ) ) ) ), 0, 100 ) as $result_id ) {
			// Found in the text only: a long document that names a subject many times is not
			// thereby about it. Such a result is approved on its own card, by a person who read
			// it, never as one of many ticked.
			$result = $this->results->find( $result_id );
			if ( $result && in_array( Classifier::TEXT_ONLY, (array) $result['reasons'], true ) && ! in_array( 'corrected', (array) $result['reasons'], true ) ) {
				$refused[ $result_id ] = 'Found in the text only, not in the title or the Subject field: read it, then press Approve on its own card.';
				continue;
			}
			$answer = $this->approve( $result_id );
			if ( $answer['ok'] ) {
				++$approved;
			} else {
				$refused[ $result_id ] = Answer::first_message( $answer );
			}
		}
		return Answer::ok(
			array(
				'approved' => $approved,
				'refused'  => $refused,
			)
		);
	}

	/**
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	private function decide( array $result, string $review_status ): array {
		$this->results->update(
			$result['result_id'],
			array(
				'review_status' => $review_status,
				'reviewed_by'   => get_current_user_id(),
				'reviewed_at'   => current_time( 'mysql', true ),
			)
		);

		// A job that was waiting for a historian is complete once its last result is decided.
		$job = $this->jobs->find( $result['job_id'] );
		if ( $job && JobStatus::AWAITING_REVIEW === $job['status'] && 0 === $this->results->pending_in_job( $result['job_id'] ) ) {
			$this->states->move( $result['job_id'], JobStatus::AWAITING_REVIEW, JobStatus::COMPLETED );
		}
		return Answer::ok( array( 'result_id' => $result['result_id'] ) );
	}

	/**
	 * A result a historian may still decide, or the answer that says why not.
	 *
	 * @param bool $or_approved Also a result that was approved but is not filed yet.
	 * @return array<string,mixed>
	 */
	private function open( int $result_id, bool $or_approved = false ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$result = $this->results->find( $result_id );
		if ( ! $result ) {
			return self::not_found();
		}
		if ( $result['dry_run'] ) {
			return Answer::error( Answer::CONFLICT, 'This is a dry run\'s report. There is nothing to decide: run a real job to get results you can approve.' );
		}
		$open = ResultRepository::PENDING === $result['review_status']
			|| ( $or_approved && ResultRepository::APPROVED === $result['review_status'] && '' === $result['batch_id'] );
		if ( ! $open ) {
			return Answer::error( Answer::CONFLICT, 'This result was already decided.' );
		}
		return $result;
	}

	/**
	 * A result as a screen shows it: with the memory's title and links, and with its
	 * evidence only for a person who may edit that memory (contract section 4).
	 *
	 * @param array<string,mixed> $result
	 * @return array<string,mixed>
	 */
	public static function shown( array $result ): array {
		$post_id  = (int) $result['post_id'];
		$may_edit = current_user_can( 'edit_post', $post_id );

		$result['memory'] = array(
			'title'    => html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), // The screen escapes it itself.
			'status'   => (string) get_post_status( $post_id ),
			'edit_url' => $may_edit ? (string) get_edit_post_link( $post_id, 'raw' ) : '',
			'view_url' => (string) get_permalink( $post_id ),
		);
		if ( ! $may_edit ) {
			$result['evidence']        = array();
			$result['evidence_hidden'] = true;
		}
		return $result;
	}

	/** @return array<string,mixed> */
	private static function not_allowed(): array {
		return Answer::error( Answer::NOT_ALLOWED, 'You may not review suggestions.' );
	}

	/** @return array<string,mixed> */
	private static function not_found(): array {
		return Answer::error( Answer::NOT_FOUND, 'There is no such result.' );
	}
}
