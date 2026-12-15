<?php
/**
 * Puts this plugin's test data back to its resting state on the local test website, after a
 * check was stopped half way or left something behind.
 *
 * Without the word "yes" it only says what is there and what it would do. With "yes" it:
 *
 *   1. undoes every batch of links that is not undone yet (Rollback, as on the Rollback page);
 *   2. returns every approved or deprecated entry of the example (keys beginning
 *      "national-jamboree" or "smt-test-") to a candidate, children before parents;
 *   3. makes every validated rule a draft again: a rule of the example is saved as the draft
 *      the example holds, and any other rule (one another plugin proposed for an entry of the
 *      example, say) is saved again as it is, as a draft;
 *   4. removes every job with its waiting steps, every result, every "memory was read" note,
 *      every "queued for this PDF text" note and every lock, and the note of a form check
 *      that was begun and never finished (option smt_test_forms_check).
 *
 * It never touches an entry another plugin proposed, a memory, or any table that is
 * not this plugin's own (but for the sm_subject links and terms its own Rollback and
 * "return to candidate" remove). Rule versions and the log stay: they are the record.
 * It refuses to run anywhere but on an address ending in .ddev.site.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/reset.php
 *      ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/reset.php yes
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Plugin;

require __DIR__ . '/state.php';

global $wpdb;
$p = $wpdb->prefix;
$s = Plugin::services();

if ( ! SmtTestState::is_test_site() ) {
	echo 'NOT RUN  This is for the local test website only (an address ending in .ddev.site). This website is ' . home_url() . ". Nothing was changed.\n";
	return;
}

$open    = array_values( array_filter( $s->log()->batches( 500 ), static fn( $batch ): bool => '' === $batch['undone_at'] ) );
$entries = $wpdb->get_col( "SELECT entry_key FROM {$p}smt_entries WHERE ( entry_key LIKE 'national-jamboree%' OR entry_key LIKE 'smt-test-%' ) AND status <> 'candidate' ORDER BY id" );
$example = array_column( Config::national_jamborees()['rules'], null, 'rule_key' );
$rules   = array();
foreach ( $s->rules()->current( array( 'validated' ) ) as $rule ) {
	$rules[ (string) $rule->rule_key ] = $example[ (string) $rule->rule_key ] ?? $rule->to_array();
}
$rows    = array();
foreach ( array( 'jobs', 'results', 'documents', 'pdf_text_jobs', 'locks' ) as $table ) {
	$rows[ $table ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_{$table}" );
}

echo "What is there now:\n";
foreach ( SmtTestState::problems() ?: array( 'Nothing stands in the way of the checks.' ) as $line ) {
	echo "  - {$line}\n";
}
echo '  - Batches of links not undone: ' . count( $open ) . "\n";
echo '  - Entries of the example that are not candidates: ' . ( $entries ? implode( ', ', $entries ) : 'none' ) . "\n";
echo '  - Validated rules: ' . ( $rules ? implode( ', ', array_keys( $rules ) ) : 'none' ) . "\n";
echo '  - Rows: ' . implode( ', ', array_map( static fn( $table, $n ): string => "wp_smt_{$table} {$n}", array_keys( $rows ), $rows ) ) . "\n";

if ( 'yes' !== ( $args[0] ?? '' ) ) {
	echo "\nNothing was changed. To undo those batches, return those entries to candidates, make those rules drafts and empty those five tables, run this again with the word yes at the end.\n";
	return;
}

$failed = 0;
$did    = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'DONE  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
echo "\n";
foreach ( $open as $batch ) {
	$undo = $s->rollback()->undo( (string) $batch['batch_id'] );
	$did( "Rollback of batch {$batch['batch_id']}", ! empty( $undo['ok'] ), $undo );
}
// Children first: an entry with approved children cannot go back. A few rounds settle any depth.
for ( $round = 0; $round < 5 && $entries; $round++ ) {
	foreach ( $entries as $index => $key ) {
		if ( ! empty( $s->dictionary()->return_to_candidate( $key )['ok'] ) ) {
			$did( "{$key} returned to candidate", true );
			unset( $entries[ $index ] );
		}
	}
}
foreach ( $entries as $key ) {
	$did( "{$key} returned to candidate", false, $s->dictionary()->return_to_candidate( $key ) );
}
foreach ( $rules as $key => $as_draft ) {
	$saved = $s->rule_service()->save( $as_draft );
	$did( "{$key} saved as a draft", ! empty( $saved['ok'] ), $saved );
}
foreach ( $wpdb->get_col( "SELECT id FROM {$p}smt_jobs" ) as $job_id ) {
	$s->scheduler()->unschedule( (int) $job_id );
}
foreach ( array_keys( $rows ) as $table ) {
	$wpdb->query( "DELETE FROM {$p}smt_{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- this plugin's own table names.
	$did( "wp_smt_{$table} emptied ({$rows[ $table ]} rows)", 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_{$table}" ) );
}
delete_option( 'smt_test_forms_check' ); // The note of a form check that was never finished.
$left = SmtTestState::problems();
$did( 'the test database is in its resting state', ! $left, $left );
echo $failed ? "\n{$failed} STEPS FAILED\n" : "\nALL PUT BACK\n";
