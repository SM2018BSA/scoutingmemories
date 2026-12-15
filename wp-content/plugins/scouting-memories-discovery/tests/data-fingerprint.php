<?php
/**
 * A fingerprint of everything the site already had: the proof that this plugin adds on and
 * changes nothing. It only reads.
 *
 * Take one before and one after whatever you want to check, then compare the two:
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/data-fingerprint.php > before.json
 *   ... switch the plugin on, add collections, browse the pages ...
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/data-fingerprint.php > after.json
 *   node wp-content/plugins/scouting-memories-discovery/tests/compare-fingerprints.mjs before.json after.json
 *
 * What is fingerprinted: every post that is not a discovery collection (and not a revision),
 * with all of its settings; every term, every link between a post and a term; every Scouting
 * Forms record; users; comments; and every site setting, one by one.
 *
 * @package ScoutingMemories\Discovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;

$smd_out = array();

$smd_out['posts'] = $wpdb->get_row(
	"SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',ID,post_title,post_status,post_modified,post_name,post_parent,CRC32(post_content),CRC32(post_excerpt)))) c
	FROM {$wpdb->posts} WHERE post_type NOT IN ('sm_collection','revision')",
	ARRAY_A
);

$smd_out['post_meta'] = $wpdb->get_row(
	"SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',m.meta_id,m.post_id,m.meta_key,CRC32(IFNULL(m.meta_value,''))))) c
	FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id
	WHERE p.post_type NOT IN ('sm_collection','revision')",
	ARRAY_A
);

// User settings, leaving out WordPress's own record of who is logged in (it changes with
// every login and every dashboard visit, with or without this plugin).
$smd_out['usermeta'] = $wpdb->get_row(
	"SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',umeta_id,user_id,meta_key,CRC32(IFNULL(meta_value,''))))) c
	FROM {$wpdb->usermeta} WHERE meta_key <> 'session_tokens'",
	ARRAY_A
);

foreach ( array( 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'frm_items', 'frm_item_metas', 'frm_fields', 'frm_forms', 'users', 'comments' ) as $smd_table ) {
	$smd_row               = $wpdb->get_row( "CHECKSUM TABLE {$wpdb->prefix}{$smd_table}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$smd_out[ $smd_table ] = $smd_row['Checksum'] ?? null;
}

$smd_options = $wpdb->get_results(
	"SELECT option_name, CRC32(option_value) c FROM {$wpdb->options}
	WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%'
	ORDER BY option_name",
	ARRAY_A
);

$smd_out['options'] = array_column( $smd_options, 'c', 'option_name' );

echo wp_json_encode( $smd_out );
