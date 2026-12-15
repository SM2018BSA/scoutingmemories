<?php
/**
 * What tests/clicks.mjs needs to know about this plugin's own data, and the one thing it
 * cannot put back by clicking.
 *
 * Run by tests/clicks.mjs (from the site's folder):
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/clicks-state.php show
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/clicks-state.php forget-settings
 *
 * "show" prints one line of JSON: how many decisions, everyday words and hand-written
 * recommendations ("manual") there are, the
 * setting "sma_settings" (null when it was never saved), the newest scans, the time now
 * (UTC), and the names of up to five candidates of the newest finished scan that an approved
 * subject of the historical dictionary already covers.
 * "forget-settings" removes the setting "sma_settings" again, for a site where nobody had
 * pressed Save before the test did.
 * "forget-since" with a moment (2026-12-08T11:00:00, UTC) is for the sending click-through
 * (tests/clicks-send.mjs): it forgets the decisions that test users (logins that begin
 * "smtest_") made at or after that moment, on the scans too, so those lines read "Not
 * decided" again. Decisions of anybody else, and older ones, stay.
 * It reads and writes this plugin's own data only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$sma_ask = (string) ( $args[0] ?? 'show' );

if ( 'forget-settings' === $sma_ask ) {
	delete_option( 'sma_settings' );
}

$sma_since = str_replace( 'T', ' ', (string) ( $args[1] ?? '' ) );
if ( 'forget-since' === $sma_ask && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $sma_since ) ) {
	$sma_users = implode( ',', array_map( 'intval', (array) get_users( array( 'search' => 'smtest_*', 'search_columns' => array( 'user_login' ), 'fields' => 'ID' ) ) ) );
	if ( '' !== $sma_users ) {
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own tables; whole numbers only.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}sma_recommendations r JOIN {$wpdb->prefix}sma_decisions d ON d.type = r.type AND d.subject_key = r.subject_key
				SET r.status = 'new', r.decided_by = 0, r.decided_at = NULL, r.sent_ref = '', r.sent_note = ''
				WHERE d.decided_at >= %s AND d.decided_by IN ({$sma_users})",
				$sma_since
			)
		);
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sma_decisions WHERE decided_at >= %s AND decided_by IN ({$sma_users})", $sma_since ) );
		// phpcs:enable
	}
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own tables.
$sma_newest = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}sma_runs WHERE status = 'completed'" );
echo wp_json_encode(
	array(
		'decisions' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_decisions" ),
		'words'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_everyday_words" ),
		'manual'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_manual" ),
		'settings'  => get_option( 'sma_settings', null ),
		'scans'     => $wpdb->get_results( "SELECT id, mode, status FROM {$wpdb->prefix}sma_runs ORDER BY id DESC LIMIT 5", ARRAY_A ),
		'version'   => defined( 'SMA_VERSION' ) ? SMA_VERSION : '',
		'now'       => gmdate( 'Y-m-d H:i:s' ),
		'covered'   => $wpdb->get_col( "SELECT title FROM {$wpdb->prefix}sma_recommendations WHERE run_id = {$sma_newest} AND type = 'discovery_card' AND details REGEXP '\"approved_subject\":\"[^\"]' ORDER BY score DESC, id LIMIT 5" ),
	)
) . "\n";
// phpcs:enable
