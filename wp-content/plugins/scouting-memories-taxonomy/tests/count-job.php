<?php
// Prints the numbers of one job: results by kind, by rule, by review reason. Usage: ddev wp eval-file …/tests/count-job.php <job id>
global $wpdb;
$job = (int) ( $args[0] ?? 0 );
$p   = $wpdb->prefix . 'smt_';
$row = $wpdb->get_row( "SELECT mode, dry_run, status, total, done, failed, started_at, finished_at FROM {$p}jobs WHERE id={$job}", ARRAY_A );
echo wp_json_encode( $row ) . "\n";
echo 'results: ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$p}results WHERE job_id={$job}" ) . ' in ' . $wpdb->get_var( "SELECT COUNT(DISTINCT post_id) FROM {$p}results WHERE job_id={$job}" ) . " memories\n";
echo "== by kind\n";
foreach ( $wpdb->get_results( "SELECT relationship, COUNT(*) n, COUNT(DISTINCT post_id) m FROM {$p}results WHERE job_id={$job} GROUP BY relationship ORDER BY FIELD(relationship,'primary','secondary','incidental','ambiguous')" ) as $r ) {
	echo "  {$r->relationship}: {$r->n} results, {$r->m} memories\n";
}
echo "== by rule\n";
foreach ( $wpdb->get_results( "SELECT SUBSTRING_INDEX(ru.rule_key,'/',-1) k, COUNT(*) n FROM {$p}results r JOIN {$p}rules ru ON ru.id=r.rule_id WHERE job_id={$job} GROUP BY k ORDER BY n DESC" ) as $r ) {
	echo "  {$r->k}: {$r->n}\n";
}
echo "== by review reason\n";
$reasons = array();
foreach ( $wpdb->get_col( "SELECT reasons FROM {$p}results WHERE job_id={$job}" ) as $json ) {
	foreach ( (array) json_decode( (string) $json, true ) as $reason ) {
		$reasons[ $reason ] = ( $reasons[ $reason ] ?? 0 ) + 1;
	}
}
arsort( $reasons );
foreach ( $reasons as $reason => $n ) {
	echo "  {$reason}: {$n}\n";
}
