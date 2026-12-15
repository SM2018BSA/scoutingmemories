<?php
/**
 * One line that says what the real data of the test site is, to compare before and after a
 * run of the suites. It reads only.
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/state-line.php
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
global $wpdb;
$sma_s    = \ScoutingMemories\Analysis\Plugin::services();
$sma_run  = $sma_s->runs()->latest_with_status( 'completed' );
$sma_tree = $sma_s->hierarchy_view()->tree();
$sma_p    = $wpdb->prefix;
$sma_one  = static fn( string $sql ): string => (string) $wpdb->get_var( $sql );
$sma_sum  = array();
foreach ( $sma_tree['lines'] as $sma_line ) {
	$sma_sum[] = $sma_line['key'] . ':' . $sma_line['status'] . ':' . $sma_line['memories'] . ':' . ( $sma_line['exists_as']['collection_id'] ?? 0 );
}
echo wp_json_encode(
	array(
		'collections'   => $wpdb->get_results( "SELECT post_status s, COUNT(*) n, MAX(ID) newest FROM {$wpdb->posts} WHERE post_type = 'sm_collection' GROUP BY post_status ORDER BY post_status" ),
		'collections_fp'=> md5( wp_json_encode( $wpdb->get_results( "SELECT ID, post_status, post_title, post_parent, post_modified, post_excerpt, (SELECT MD5(GROUP_CONCAT(CONCAT(meta_key, '=', MD5(meta_value)) ORDER BY meta_key, meta_id)) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key NOT IN ('_edit_lock', '_edit_last')) meta FROM {$wpdb->posts} p WHERE post_type = 'sm_collection' ORDER BY ID", ARRAY_A ) ) ),
		'posts'         => $sma_one( "SELECT CONCAT(COUNT(*), ' newest ', MAX(ID)) FROM {$wpdb->posts}" ),
		'terms'         => $sma_one( "SELECT CONCAT(COUNT(*), ' links ', (SELECT COUNT(*) FROM {$wpdb->term_relationships})) FROM {$wpdb->term_taxonomy}" ),
		'decisions'     => $wpdb->get_results( "SELECT type, status, COUNT(*) n FROM {$sma_p}sma_decisions GROUP BY type, status ORDER BY type, status" ),
		'decisions_fp'  => md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM {$sma_p}sma_decisions ORDER BY type, subject_key", ARRAY_A ) ) ),
		'manual'        => $sma_one( "SELECT COUNT(*) FROM {$sma_p}sma_manual" ),
		'settings'      => false === get_option( 'sma_settings' ) ? 'not there' : md5( wp_json_encode( get_option( 'sma_settings' ) ) ),
		'scan'          => array( (int) $sma_run['id'], $sma_run['mode'], (int) $sma_run['public_documents'] ),
		'tree'          => $sma_tree['counts'],
		'tree_fp'       => md5( implode( ';', $sma_sum ) ),
		'dictionary'    => array(
			'entries' => $wpdb->get_results( "SELECT status, COUNT(*) n FROM {$sma_p}smt_entries GROUP BY status ORDER BY status" ),
			'rules'   => $sma_one( "SELECT COUNT(*) FROM {$sma_p}smt_rules" ),
			'results' => $sma_one( "SELECT COUNT(*) FROM {$sma_p}smt_results" ),
			'log'     => $sma_one( "SELECT COUNT(*) FROM {$sma_p}smt_assignment_log" ),
			'subject_links' => $sma_one( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt USING(term_taxonomy_id) WHERE tt.taxonomy = 'sm_subject'" ),
		),
	)
) . "\n";
