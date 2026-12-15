<?php
// Prints a plain report of what one job found. Usage: ddev wp eval-file …/tests/report-job.php <job id>
global $wpdb;
$job = (int) ( $args[0] ?? 0 );
$p   = $wpdb->prefix . 'smt_';
echo "== memories by number of subjects found\n";
foreach ( $wpdb->get_results( "SELECT c, COUNT(*) n FROM (SELECT post_id, COUNT(*) c FROM {$p}results WHERE job_id={$job} GROUP BY post_id) x GROUP BY c ORDER BY c" ) as $r ) {
	echo "  {$r->c} subjects: {$r->n} memories\n";
}
echo "== the memories with the most subjects\n";
foreach ( $wpdb->get_results( "SELECT r.post_id, COUNT(*) c, p.post_title FROM {$p}results r JOIN {$wpdb->posts} p ON p.ID=r.post_id WHERE job_id={$job} GROUP BY r.post_id ORDER BY c DESC LIMIT 12" ) as $r ) {
	echo "  {$r->c}  #{$r->post_id} {$r->post_title}\n";
}
foreach ( array( 'primary', 'ambiguous' ) as $rel ) {
	echo "== {$rel}\n";
	foreach ( $wpdb->get_results( "SELECT r.post_id, r.score, e.entry_key, ru.rule_key, r.reasons, r.evidence, p.post_title FROM {$p}results r JOIN {$p}entries e ON e.id=r.entry_id JOIN {$p}rules ru ON ru.id=r.rule_id JOIN {$wpdb->posts} p ON p.ID=r.post_id WHERE job_id={$job} AND relationship='{$rel}' ORDER BY r.post_id, e.entry_key LIMIT 40" ) as $r ) {
		$e = json_decode( $r->evidence, true )['items'][0] ?? array();
		printf( "  #%d %s | %s %d | %s | [%s%s] %s\n", $r->post_id, mb_substr( $r->post_title, 0, 60 ), $r->entry_key, $r->score, substr( strrchr( $r->rule_key, '/' ), 1 ), $e['field'] ?? '', isset( $e['page'] ) ? ' p' . $e['page'] : '', mb_substr( preg_replace( '/\s+/', ' ', $e['snippet'] ?? '' ), 0, 110 ) );
	}
}
echo "== a sample of secondary and incidental, by field of first evidence\n";
foreach ( $wpdb->get_results( "SELECT r.post_id, r.score, r.relationship, e.entry_key, ru.rule_key, r.evidence, p.post_title FROM {$p}results r JOIN {$p}entries e ON e.id=r.entry_id JOIN {$p}rules ru ON ru.id=r.rule_id JOIN {$wpdb->posts} p ON p.ID=r.post_id WHERE job_id={$job} AND relationship IN ('secondary','incidental') ORDER BY CRC32(CONCAT(r.id,'x')) LIMIT 28" ) as $r ) {
	$e = json_decode( $r->evidence, true )['items'][0] ?? array();
	printf( "  #%d %s | %s %d %s | %s | [%s%s] %s\n", $r->post_id, mb_substr( $r->post_title, 0, 45 ), $r->entry_key, $r->score, $r->relationship, substr( strrchr( $r->rule_key, '/' ), 1 ), $e['field'] ?? '', isset( $e['page'] ) ? ' p' . $e['page'] : '', mb_substr( preg_replace( '/\s+/', ' ', $e['snippet'] ?? '' ), 0, 120 ) );
}
echo "== unknown year (parent entry)\n";
foreach ( $wpdb->get_results( "SELECT r.post_id, r.evidence, p.post_title FROM {$p}results r JOIN {$wpdb->posts} p ON p.ID=r.post_id WHERE job_id={$job} AND r.reasons LIKE '%unknown_entity%' LIMIT 12" ) as $r ) {
	$e = json_decode( $r->evidence, true )['items'][0] ?? array();
	printf( "  #%d %s | [%s] %s\n", $r->post_id, mb_substr( $r->post_title, 0, 50 ), $e['field'] ?? '', mb_substr( preg_replace( '/\s+/', ' ', $e['snippet'] ?? '' ), 0, 130 ) );
}
