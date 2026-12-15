<?php
/**
 * Lists what the approved subjects' validated rules find in every memory, one line per find.
 *
 * It only reads: nothing is stored, no job is made, no memory is changed. It is for
 * comparing the classifier before and after a change to it: run it, keep the output, change
 * the code, run it again, and compare the two files.
 *
 * Each line: memory number, subject key, relationship, score, reasons, how many finds.
 * The last line says how many memories were read and how long it took.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/what-the-rules-find.php > before.txt
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$smt_services = Plugin::services();
$smt_began    = microtime( true );
$smt_set      = $smt_services->classification()->rule_set( false );
$smt_statuses = "'" . implode( "','", array_map( 'esc_sql', Config::memory_statuses() ) ) . "'";
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the states come from the plugin's own configuration.
$smt_ids      = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status IN ({$smt_statuses}) ORDER BY ID" ) );
$smt_lines    = 0;

foreach ( $smt_ids as $smt_id ) {
	$smt_document = $smt_services->documents()->build( $smt_id, true );
	if ( null === $smt_document ) {
		continue;
	}
	foreach ( $smt_services->classification()->classify( $smt_document, $smt_set ) as $smt_result ) {
		$smt_reasons = (array) $smt_result['reasons'];
		sort( $smt_reasons );
		echo implode( "\t", array( $smt_id, $smt_result['entry_key'], $smt_result['relationship'], $smt_result['score'], implode( ',', $smt_reasons ), (int) ( $smt_result['matches'] ?? 0 ), $smt_result['needs_review'] ? 'review' : 'no-review' ) ), "\n";
		++$smt_lines;
	}
	wp_cache_flush_runtime();
}
printf( "# %d memories read, %d finds, %d subjects, %d rules, %.1f seconds\n", count( $smt_ids ), $smt_lines, count( $smt_set->entries() ), count( $smt_set->rules() ), microtime( true ) - $smt_began );
