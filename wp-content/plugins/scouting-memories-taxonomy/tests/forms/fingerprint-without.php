<?php
/**
 * Recomputes the data fingerprint's numbers for five WordPress tables while leaving named
 * rows out, to show that those rows are the whole difference between two fingerprints.
 *
 * The fingerprint (scouting-memories-discovery/tests/data-fingerprint.php) gives one checksum
 * per table, so it says that a table changed, not which rows. This script copies each table
 * into a temporary table of the same build without the named rows and prints the copy's
 * checksum. A temporary table lives only inside this one run and is gone when it ends; the
 * real tables are only read.
 *
 * Arguments: posts=6905 terms=1098 term_taxonomy=1098 term_relationships=6905 comments=501
 * (posts by ID, terms by term_id, term_taxonomy by term_taxonomy_id, term_relationships by
 * object_id, comments by comment_ID; several numbers with commas).
 *
 * Run: ddev wp eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/fingerprint-without.php posts=6905 terms=1098
 *
 * @package ScoutingMemories\Taxonomy
 */

global $wpdb;

$columns = array(
	'posts'              => 'ID',
	'terms'              => 'term_id',
	'term_taxonomy'      => 'term_taxonomy_id',
	'term_relationships' => 'object_id',
	'comments'           => 'comment_ID',
);
$without = array_fill_keys( array_keys( $columns ), array( 0 ) );
foreach ( $args as $arg ) {
	if ( preg_match( '/^([a-z_]+)=([\d,]+)$/', (string) $arg, $found ) && isset( $columns[ $found[1] ] ) ) {
		$without[ $found[1] ] = array_values( array_filter( array_map( 'intval', explode( ',', $found[2] ) ) ) ) ?: array( 0 );
	}
}

$out  = array();
$list = implode( ',', $without['posts'] );
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- whole numbers and WordPress's own table names; temporary tables only.
$out['posts'] = $wpdb->get_row(
	"SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',ID,post_title,post_status,post_modified,post_name,post_parent,CRC32(post_content),CRC32(post_excerpt)))) c
	FROM {$wpdb->posts} WHERE post_type NOT IN ('sm_collection','revision') AND ID NOT IN ({$list})",
	ARRAY_A
);
foreach ( array( 'terms', 'term_taxonomy', 'term_relationships', 'comments' ) as $table ) {
	$real = $wpdb->prefix . $table;
	$copy = 'smt_tmp_' . $table;
	$list = implode( ',', $without[ $table ] );
	$wpdb->query( "CREATE TEMPORARY TABLE {$copy} LIKE {$real}" );
	$wpdb->query( "INSERT INTO {$copy} SELECT * FROM {$real} WHERE {$columns[ $table ]} NOT IN ({$list})" );
	$row           = $wpdb->get_row( "CHECKSUM TABLE {$copy}", ARRAY_A );
	$out[ $table ] = $row['Checksum'] ?? null;
	$wpdb->query( "DROP TEMPORARY TABLE {$copy}" );
}
// phpcs:enable
echo wp_json_encode( $out ) . "\n";
