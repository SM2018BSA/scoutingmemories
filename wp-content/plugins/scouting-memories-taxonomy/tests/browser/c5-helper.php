<?php
/**
 * Reads for step C5 (changes nothing).
 *   job <id>      one line of JSON: the job's state
 *   counts <id>   what the job found for each subject that is not a National Jamboree: by kind, with reasons
 */
global $wpdb;
$p    = $wpdb->prefix;
$what = (string) ( $args[0] ?? '' );
$job  = (int) ( $args[1] ?? 0 );
if ( 'job' === $what ) {
	echo wp_json_encode( $wpdb->get_row( $wpdb->prepare( "SELECT id, status, dry_run, done, total, failed FROM {$p}smt_jobs WHERE id = %d", $job ), ARRAY_A ) ) . "\n";
	return;
}
if ( 'counts' === $what ) {
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT e.entry_key, r.relationship, r.review_status, COUNT(*) n, COUNT(DISTINCT r.post_id) memories FROM {$p}smt_results r JOIN {$p}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d GROUP BY 1, 2, 3 ORDER BY 1, 2, 3", $job ) );
	foreach ( $rows as $row ) {
		printf( "%-32s %-11s %-9s %5d results %5d memories\n", $row->entry_key, $row->relationship, $row->review_status, $row->n, $row->memories );
	}
}
if ( 'samples' === $what ) {
	// For looking with one's own eyes: titles, what was found where, how often.
	$kind  = (string) ( $args[2] ?? 'primary' );
	$most  = (int) ( $args[3] ?? 12 );
	$only  = (string) ( $args[4] ?? '' );
	$keys  = $wpdb->get_col( "SELECT entry_key FROM {$p}smt_entries WHERE entry_key NOT LIKE 'national-jamboree%' AND status = 'approved' ORDER BY entry_key" );
	foreach ( $keys as $key ) {
		if ( '' !== $only && $only !== $key ) {
			continue;
		}
		echo "== {$key} ({$kind})\n";
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.post_id, r.score, r.reasons, r.evidence, p.post_title FROM {$p}smt_results r JOIN {$p}smt_entries e ON e.id = r.entry_id JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE r.job_id = %d AND e.entry_key = %s AND r.relationship = %s ORDER BY RAND(%d) LIMIT %d", $job, $key, $kind, $job, $most ) );
		foreach ( $rows as $row ) {
			$e     = json_decode( (string) $row->evidence, true );
			$first = $e['items'][0] ?? array();
			$text  = $e['text'] ?? $e['counts'] ?? null;
			printf( "  %5d %3d %-34.34s | %s: \"%s\" | %s %s\n", $row->post_id, $row->score, $row->post_title, $first['field'] ?? '', str_replace( "\n", ' ', (string) ( $first['matched'] ?? '' ) ), implode( ',', (array) json_decode( (string) $row->reasons, true ) ), $text ? wp_json_encode( $text ) : '' );
		}
	}
}
if ( 'partly' === $what ) {
	// The "partly about" results of the nine subjects, with their counts, and whether they pass the rule of approval:
	// found at least 10 times, on at least 3 PDF pages, and on at least two thirds of the pages read.
	$show = (int) ( $args[2] ?? 0 );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT r.id, r.post_id, r.score, r.reasons, r.evidence, e.entry_key, p.post_title FROM {$p}smt_results r JOIN {$p}smt_entries e ON e.id = r.entry_id JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE r.job_id = %d AND r.relationship = 'secondary' AND e.entry_key NOT LIKE %s ORDER BY e.entry_key, r.score DESC, r.id", $job, 'national-jamboree%' ) );
	$by   = array();
	foreach ( $rows as $row ) {
		$c = array();
		foreach ( (array) ( json_decode( (string) $row->evidence, true )['items'] ?? array() ) as $item ) {
			if ( 'counts' === ( $item['field'] ?? '' ) ) {
				$c = $item;
			}
		}
		$passes = $c && false === strpos( (string) $row->reasons, 'fuzzy' ) && $c['occurrences'] >= 10 && $c['pages'] >= 3 && 3 * $c["pages"] >= 2 * $c["pages_read"];
		$by[ $row->entry_key ][ $passes ? 'pass' : 'wait' ][] = sprintf( '  %5d %3d %-44.44s | %d times, %d of %d pages', $row->post_id, $row->score, $row->post_title, $c['occurrences'] ?? 0, $c['pages'] ?? 0, $c['pages_read'] ?? 0 );
	}
	foreach ( $by as $key => $sets ) {
		printf( "== %s: %d pass the rule, %d wait\n", $key, count( $sets['pass'] ?? array() ), count( $sets['wait'] ?? array() ) );
		$list = $sets['pass'] ?? array();
		mt_srand( 7 );
		shuffle( $list );
		echo implode( "\n", array_slice( $list, 0, $show ) ) . ( $show && $list ? "\n" : '' );
	}
}
