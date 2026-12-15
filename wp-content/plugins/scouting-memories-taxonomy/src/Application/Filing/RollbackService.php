<?php
namespace ScoutingMemories\Taxonomy\Application\Filing;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\AssignmentLog;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Locks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectLinks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectTaxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rollback: undo one filing batch, exactly.
 *
 * One job: take away the links a batch added, and nothing else. A link is removed only when
 * the log shows that batch added it and that it was not there before. A link that was
 * already there when the batch ran (a person made it, or an earlier batch did) is left
 * alone. Every removal is written to the log first. Afterwards the batch's results wait
 * for a historian again, and the rest of the site is told once.
 */
final class RollbackService {

	private const RIGHT        = 'smt_apply_classifications';
	private const LOCK_SECONDS = 300;

	public function __construct(
		private ResultRepository $results,
		private SubjectTaxonomy $taxonomy,
		private SubjectLinks $links,
		private AssignmentLog $log,
		private Locks $locks
	) {}

	/** @return array<string,mixed> Adds batch_id, links_removed, left_alone. */
	public function undo( string $batch_id ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return Answer::error( Answer::NOT_ALLOWED, 'You may not undo a filing batch.' );
		}
		$rows = $this->log->batch( $batch_id );
		if ( ! $rows ) {
			return Answer::error( Answer::NOT_FOUND, 'There is no filing batch with that number.' );
		}
		if ( array_intersect( array( AssignmentLog::REMOVED, AssignmentLog::KEPT ), array_column( $rows, 'action' ) ) ) {
			return Answer::error( Answer::CONFLICT, 'This batch was already undone.' );
		}

		$owner = $this->locks->acquire( Locks::FILING, self::LOCK_SECONDS );
		if ( null === $owner ) {
			return Answer::error( Answer::BUSY, 'Another batch is being filed or undone right now. Try again in a minute.' );
		}

		$removed = 0;
		$left    = 0;
		$posts   = array();
		$slugs   = array();
		$user_id = get_current_user_id();

		try {
			foreach ( $rows as $row ) {
				if ( AssignmentLog::ADDED !== $row['action'] ) {
					continue;
				}
				if ( $row['was_present_before'] ) {
					// Not this batch's link: it was there before. It stays, and the log says so.
					$this->log->record( $batch_id, $row['post_id'], $row['term_taxonomy_id'], AssignmentLog::KEPT, true, $row['result_id'], $user_id );
					++$left;
					continue;
				}
				$term    = $this->taxonomy->term_by_taxonomy_id( $row['term_taxonomy_id'] );
				$present = $term && $this->links->has( $row['post_id'], (int) $term->term_id );
				$log_id  = $this->log->record( $batch_id, $row['post_id'], $row['term_taxonomy_id'], AssignmentLog::REMOVED, (bool) $present, $row['result_id'], $user_id );

				if ( ! $present ) {
					continue; // Already gone (a person took it away): nothing to remove.
				}
				if ( ! $this->links->remove( $row['post_id'], (int) $term->term_id ) ) {
					$this->log->withdraw( $log_id );
					continue;
				}
				++$removed;
				$posts[ $row['post_id'] ] = $row['post_id'];
				$slugs[ $term->slug ]     = (string) $term->slug;
			}
			$this->results->reopen_batch( $batch_id );
		} finally {
			$this->locks->release( Locks::FILING, $owner );
		}

		do_action( 'sm_taxonomy_assignments_changed', array_values( $posts ), array_values( $slugs ), $batch_id, 'rolled_back' );

		return Answer::ok(
			array(
				'batch_id'      => $batch_id,
				'links_removed' => $removed,
				'left_alone'    => $left,
			)
		);
	}
}
