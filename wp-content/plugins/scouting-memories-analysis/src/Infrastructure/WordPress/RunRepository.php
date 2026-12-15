<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scans (table sma_runs).
 *
 * One job: keep each scan's row: its mode, where it has got to (the stage and the place
 * marker), its totals and its state. A scan is "running" from its start until it is
 * "completed" or "cancelled"; a scan that was stopped part-way simply waits as "running"
 * until someone lets it go on. Only one step of a scan runs at a time (lock_until).
 */
final class RunRepository {

	public const RUNNING   = 'running';
	public const COMPLETED = 'completed';
	public const CANCELLED = 'cancelled';

	/**
	 * @param string[]            $sources  The sources this scan reads.
	 * @param array<string,mixed> $settings The numbers this scan works with.
	 */
	public function create( string $mode, string $stage, array $sources, array $settings, int $user_id ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Schema::table( 'runs' ),
			array(
				'mode'       => $mode,
				'sources'    => (string) wp_json_encode( array_values( $sources ) ),
				'status'     => self::RUNNING,
				'stage'      => $stage,
				'settings'   => (string) wp_json_encode( $settings ),
				'created_by' => $user_id,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** @return array<string,mixed>|null */
	public function find( int $run_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is this plugin's own.
		return self::shape( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'runs' ) . ' WHERE id = %d', $run_id ), ARRAY_A ) );
	}

	/** The newest scan, whatever its state. @return array<string,mixed>|null */
	public function latest(): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return self::shape( $wpdb->get_row( 'SELECT * FROM ' . Schema::table( 'runs' ) . ' ORDER BY id DESC LIMIT 1', ARRAY_A ) );
	}

	/** The newest scan in the given state. @return array<string,mixed>|null */
	public function latest_with_status( string $status ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::shape( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'runs' ) . ' WHERE status = %s ORDER BY id DESC LIMIT 1', $status ), ARRAY_A ) );
	}

	/** @param array<string,mixed> $fields Columns to change. */
	public function update( int $run_id, array $fields ): void {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( Schema::table( 'runs' ), $fields, array( 'id' => $run_id ) );
	}

	/**
	 * Takes the scan for one step. False when another step of it is running right now.
	 * The hold ends by itself after the given seconds, so a step that died cannot block
	 * the scan for ever.
	 */
	public function take( int $run_id, int $seconds ): bool {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$taken = $wpdb->query(
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'runs' ) . ' SET lock_until = DATE_ADD( %s, INTERVAL %d SECOND ) WHERE id = %d AND status = %s AND ( lock_until IS NULL OR lock_until < %s )',
				$now,
				$seconds,
				$run_id,
				self::RUNNING,
				$now
			)
		);
		return 1 === (int) $taken;
	}

	public function release( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Schema::table( 'runs' ) . ' SET lock_until = NULL WHERE id = %d', $run_id ) );
	}

	/**
	 * Scans that are no longer wanted: every cancelled scan, and the finished scans beyond
	 * the newest ones kept. Never a scan that is still running.
	 *
	 * @param int $keep How many finished scans to keep.
	 * @return int[]
	 */
	public function unwanted( int $keep ): array {
		global $wpdb;
		$table = Schema::table( 'runs' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cancelled = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s ORDER BY id ASC", self::CANCELLED ) ) );
		$finished  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = %s ORDER BY id DESC", self::COMPLETED ) ) );
		// phpcs:enable
		return array_merge( $cancelled, array_slice( $finished, max( 0, $keep ) ) );
	}

	public function delete( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'runs' ), array( 'id' => $run_id ) );
	}

	/**
	 * @param array<string,mixed>|null $row
	 * @return array<string,mixed>|null
	 */
	private static function shape( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		foreach ( array( 'id', 'cursor_post_id', 'stage_cursor', 'documents', 'public_documents', 'created_by' ) as $number ) {
			$row[ $number ] = (int) $row[ $number ];
		}
		$row['sources']  = array_map( 'strval', (array) json_decode( (string) $row['sources'], true ) );
		$row['settings'] = (array) json_decode( (string) $row['settings'], true );
		return $row;
	}
}
