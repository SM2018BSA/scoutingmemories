<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record of every link the plugin added or took away, in its own table
 * wp_smt_assignment_log.
 *
 * One job: write down, before it happens, each link between a memory and a subject that a
 * batch adds, with whether the link was already there; and each link an undo takes away.
 * Rows are only ever added. This record is what makes an undo exact.
 */
final class AssignmentLog {

	public const ADDED   = 'added';
	public const REMOVED = 'removed';

	/** Written by an undo for a link it left alone, because the link was there before the batch. */
	public const KEPT = 'kept';

	public function record( string $batch_id, int $post_id, int $term_taxonomy_id, string $action, bool $was_present_before, int $result_id, int $user_id ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'assignment_log' ),
			array(
				'batch_id'           => $batch_id,
				'post_id'            => $post_id,
				'term_taxonomy_id'   => $term_taxonomy_id,
				'action'             => $action,
				'was_present_before' => $was_present_before ? 1 : 0,
				'result_id'          => $result_id,
				'user_id'            => $user_id,
				'created_at'         => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Take back a row written for a link that could then not be made. */
	public function withdraw( int $log_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'assignment_log' ), array( 'id' => $log_id ) );
	}

	/** A memory was deleted for good: its links went with it, so what was written down about them goes too. */
	public function forget_for_post( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'assignment_log' ), array( 'post_id' => $post_id ) );
	}

	/** @return int How many rows about memories that are no longer there were removed. */
	public function forget_gone(): int {
		global $wpdb;
		$table = Schema::table( 'assignment_log' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table name of this plugin's own.
		return (int) $wpdb->query( "DELETE l FROM {$table} l LEFT JOIN {$wpdb->posts} p ON p.ID = l.post_id WHERE p.ID IS NULL" );
	}

	/** @return array<int,array<string,mixed>> Every row of a batch, oldest first. */
	public function batch( string $batch_id ): array {
		global $wpdb;
		$table = Schema::table( 'assignment_log' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch_id = %s ORDER BY id", $batch_id ), ARRAY_A );
		return array_map(
			static fn( array $row ): array => array(
				'log_id'             => (int) $row['id'],
				'batch_id'           => (string) $row['batch_id'],
				'post_id'            => (int) $row['post_id'],
				'term_taxonomy_id'   => (int) $row['term_taxonomy_id'],
				'action'             => (string) $row['action'],
				'was_present_before' => (bool) $row['was_present_before'],
				'result_id'          => (int) $row['result_id'],
				'user_id'            => (int) $row['user_id'],
				'created_at'         => (string) $row['created_at'],
			),
			$rows
		);
	}

	/**
	 * The batches, newest first, each with what it did.
	 *
	 * @return array<int,array<string,mixed>> batch_id, filed_at, user_id, memories, links_added, already_there, links_removed, undone_at.
	 */
	public function batches( int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		$table = Schema::table( 'assignment_log' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT batch_id,
					MIN(created_at) filed_at,
					MIN(user_id) user_id,
					COUNT(DISTINCT post_id) memories,
					SUM(action = 'added' AND was_present_before = 0) links_added,
					SUM(action = 'added' AND was_present_before = 1) already_there,
					SUM(action = 'removed' AND was_present_before = 1) links_removed,
					MAX(CASE WHEN action IN ('removed','kept') THEN created_at END) undone_at
				FROM {$table} GROUP BY batch_id ORDER BY MIN(id) DESC LIMIT %d OFFSET %d",
				max( 1, min( 200, $limit ) ),
				max( 0, $offset )
			),
			ARRAY_A
		);
		return array_map(
			static fn( array $row ): array => array(
				'batch_id'      => (string) $row['batch_id'],
				'filed_at'      => (string) $row['filed_at'],
				'user_id'       => (int) $row['user_id'],
				'memories'      => (int) $row['memories'],
				'links_added'   => (int) $row['links_added'],
				'already_there' => (int) $row['already_there'],
				'links_removed' => (int) $row['links_removed'],
				'undone_at'     => (string) ( $row['undone_at'] ?? '' ),
			),
			$rows
		);
	}
}
