<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The queue's jobs, in the plugin's own table wp_smt_jobs.
 *
 * One job: keep and find jobs, as plain arrays. It decides nothing about what a job does.
 */
final class JobRepository {

	/**
	 * @param array<string,mixed> $scope
	 * @return int The new job's number.
	 */
	public function add( string $mode, array $scope, bool $dry_run, int $batch_size, int $user_id ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'jobs' ),
			array(
				'mode'         => $mode,
				'scope'        => wp_json_encode( $scope ),
				'dry_run'      => $dry_run ? 1 : 0,
				'status'       => JobStatus::PENDING,
				'batch_size'   => $batch_size,
				'failed_posts' => '{}',
				'created_by'   => $user_id,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** @return array<string,mixed>|null */
	public function find( int $job_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'jobs' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $job_id ), ARRAY_A );
		return $row ? self::job( $row ) : null;
	}

	/**
	 * @param string[] $statuses Only jobs in these states; all when empty.
	 * @return array<int,array<string,mixed>> Newest first.
	 */
	public function find_all( array $statuses = array(), int $limit = 50, int $offset = 0 ): array {
		global $wpdb;
		$table  = Schema::table( 'jobs' );
		$where  = '1=1';
		$values = array();
		if ( $statuses ) {
			$where  = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values = array_values( $statuses );
		}
		$values[] = max( 1, min( 200, $limit ) );
		$values[] = max( 0, $offset );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $values ), ARRAY_A );
		return array_map( array( self::class, 'job' ), $rows );
	}

	/** @param array<string,mixed> $changes Column => value. Lists are stored as JSON. */
	public function update( int $job_id, array $changes ): void {
		global $wpdb;
		foreach ( array( 'scope', 'failed_posts' ) as $json ) {
			if ( isset( $changes[ $json ] ) && is_array( $changes[ $json ] ) ) {
				$changes[ $json ] = wp_json_encode( (object) $changes[ $json ] );
			}
		}
		$wpdb->update( Schema::table( 'jobs' ), $changes, array( 'id' => $job_id ) );
	}

	/** Move a job from one state to another, only if it is still in the first. True when it moved. */
	public function move( int $job_id, string $from, string $to ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->update(
			Schema::table( 'jobs' ),
			array( 'status' => $to ),
			array(
				'id'     => $job_id,
				'status' => $from,
			)
		);
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function job( array $row ): array {
		return array(
			'job_id'         => (int) $row['id'],
			'mode'           => (string) $row['mode'],
			'scope'          => json_decode( (string) $row['scope'], true ) ?: array(),
			'dry_run'        => (bool) $row['dry_run'],
			'status'         => (string) $row['status'],
			'batch_size'     => (int) $row['batch_size'],
			'total'          => (int) $row['total'],
			'done'           => (int) $row['done'],
			'failed'         => (int) $row['failed'],
			'rule_set_hash'  => (string) $row['rule_set_hash'],
			'cursor_post_id' => (int) $row['cursor_post_id'],
			'paused'         => (bool) $row['paused'],
			'failed_posts'   => json_decode( (string) $row['failed_posts'], true ) ?: array(),
			'created_by'     => (int) $row['created_by'],
			'created_at'     => (string) $row['created_at'],
			'started_at'     => (string) ( $row['started_at'] ?? '' ),
			'finished_at'    => (string) ( $row['finished_at'] ?? '' ),
		);
	}
}
