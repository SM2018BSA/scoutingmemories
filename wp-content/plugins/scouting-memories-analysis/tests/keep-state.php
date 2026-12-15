<?php
/**
 * Keeps, and puts back, what people decided in this plugin (its decisions, the hand-written
 * recommendations, the everyday words and the settings), so a suite can run beside real
 * approvals and leave them as found. It touches this plugin's own three tables and its one
 * settings option, nothing else. Test sites on this PC only.
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/keep-state.php take
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/keep-state.php restore
 *
 * "take" writes tests/kept-state.json (it refuses when one is there already: restore first).
 * "restore" empties the three tables, writes the kept rows back with their own numbers, puts
 * the settings back, builds the tree of the newest finished scan again and removes the file.
 */
if ( ! defined( 'ABSPATH' ) || ! defined( 'SMA_DIR' ) ) {
	exit;
}
if ( '.ddev.site' !== substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), -10 ) ) {
	echo "This runs only on a test site on this PC.\n";
	exit( 1 );
}
global $wpdb;
$sma_file   = SMA_DIR . 'tests/kept-state.json';
$sma_tables = array( 'decisions', 'manual', 'everyday_words' );
$sma_ask    = (string) ( $args[0] ?? '' );

if ( 'take' === $sma_ask ) {
	if ( file_exists( $sma_file ) ) {
		echo "A kept state is there already. Run \"restore\" first.\n";
		exit( 1 );
	}
	$sma_kept = array( 'settings' => get_option( 'sma_settings', null ), 'tables' => array() );
	foreach ( $sma_tables as $sma_table ) {
		$sma_rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sma_{$sma_table}", ARRAY_A );
		// Nothing is kept unless every row was read: a kept state that is short would lose decisions on "restore".
		if ( ! is_array( $sma_rows ) || '' !== (string) $wpdb->last_error || count( $sma_rows ) !== (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_{$sma_table}" ) ) {
			echo "Could not read {$sma_table}: nothing is kept. " . $wpdb->last_error . "\n";
			exit( 1 );
		}
		$sma_kept['tables'][ $sma_table ] = $sma_rows;
	}
	$sma_kept['complete'] = true;
	file_put_contents( $sma_file, wp_json_encode( $sma_kept ) );
	echo 'Kept: ' . implode( ', ', array_map( static fn( string $t ): string => count( $sma_kept['tables'][ $t ] ) . ' ' . $t, $sma_tables ) ) . "\n";
	return;
}
if ( 'restore' === $sma_ask ) {
	if ( ! file_exists( $sma_file ) ) {
		echo "Nothing is kept.\n";
		exit( 1 );
	}
	$sma_kept = json_decode( (string) file_get_contents( $sma_file ), true );
	if ( ! is_array( $sma_kept ) || true !== ( $sma_kept['complete'] ?? false ) || array_diff( $sma_tables, array_keys( (array) ( $sma_kept['tables'] ?? array() ) ) ) ) {
		echo "The kept state is not whole. Nothing was changed.\n";
		exit( 1 );
	}
	foreach ( $sma_tables as $sma_table ) {
		$wpdb->query( "DELETE FROM {$wpdb->prefix}sma_{$sma_table}" );
		foreach ( (array) $sma_kept['tables'][ $sma_table ] as $sma_row ) {
			$wpdb->insert( "{$wpdb->prefix}sma_{$sma_table}", $sma_row );
		}
		if ( count( (array) $sma_kept['tables'][ $sma_table ] ) !== (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sma_{$sma_table}" ) ) {
			echo "NOT ALL ROWS of {$sma_table} are back. The kept file stays: tests/kept-state.json\n";
			exit( 1 );
		}
	}
	if ( null === $sma_kept['settings'] ) {
		delete_option( 'sma_settings' );
	} else {
		update_option( 'sma_settings', $sma_kept['settings'] );
	}
	$sma_services = new \ScoutingMemories\Analysis\Services();
	$sma_run      = $sma_services->runs()->latest_with_status( 'completed' );
	if ( $sma_run ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}sma_recommendations SET status = 'new', decided_by = 0, decided_at = NULL, sent_ref = '', sent_note = '' WHERE run_id = %d", (int) $sma_run['id'] ) );
		$sma_services->hierarchy_builder()->build( $sma_run );
		$sma_services->recommendations()->apply_decisions( (int) $sma_run['id'] );
	}
	unlink( $sma_file );
	echo "Put back.\n";
	return;
}
echo "Say take or restore.\n";
exit( 1 );
