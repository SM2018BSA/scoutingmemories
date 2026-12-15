<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Only one at a time" (contract section 9), in the plugin's own table wp_smt_locks.
 *
 * One job: let exactly one piece of work hold a named lock. A lock is a row; the database
 * refuses a second row with the same name, so two requests can never both get it. A lock
 * that was never given back (a request that died) stops counting after its time is up.
 */
final class Locks {

	public const FILING = 'filing';

	/** @return string|null The holder's token when the lock was won; null when someone else holds it. */
	public function acquire( string $name, int $seconds ): ?string {
		global $wpdb;
		$table = Schema::table( 'locks' );
		$now   = time();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE name = %s AND expires_at < %s", $name, gmdate( 'Y-m-d H:i:s', $now ) ) );

		$owner = wp_generate_uuid4();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$won = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (name, owner, expires_at) VALUES (%s, %s, %s)", $name, $owner, gmdate( 'Y-m-d H:i:s', $now + $seconds ) ) );
		return 1 === (int) $won ? $owner : null;
	}

	public function release( string $name, string $owner ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'locks' ),
			array(
				'name'  => $name,
				'owner' => $owner,
			)
		);
	}

	public function is_held( string $name ): bool {
		global $wpdb;
		$table = Schema::table( 'locks' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE name = %s AND expires_at >= %s", $name, gmdate( 'Y-m-d H:i:s' ) ) );
	}
}
