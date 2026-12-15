<?php
/**
 * Many entries at once, and how long the queue takes with them.
 *
 *   1. sixty topical entries are proposed, given the usual rules with one call, approved with
 *      one call, and their rules validated a hundred at a time;
 *   2. Historical Dictionaries still draws with them in the list;
 *   3. the Processing Queue reads every memory of the archive with those sixty subjects and
 *      their rules beside whatever the site already holds, and the time is printed.
 *
 * The queue is timed as a DRY RUN: it reads and matches exactly as a run that files does,
 * and stores its results as a report, apart from Historian Review. A run that files would
 * replace what waits for a historian on the test site, so a check never starts one over
 * memories it did not make. The sixty entries are everyday phrases ("the camp staff", "a
 * merit badge") that are found in many memories, not names somebody would give a subject, so
 * the load is a fair one and no real proposal can clash with them while the check runs.
 *
 * Everything the check makes is removed at its end; it proves that the rest is as it was.
 * It takes a few minutes.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/many.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;
use ScoutingMemories\Taxonomy\Presentation\Admin;

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'many.php' ) ) {
	return;
}

global $wpdb;
$s       = Plugin::services();
$api     = apply_filters( 'sm_taxonomy_api', null );
$fixture = new SmtTestFixture();
$failed  = 0;
$check   = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
$as      = static function ( string $login ): void {
	wp_set_current_user( (int) get_user_by( 'login', $login )->ID );
};
$timed   = static function ( callable $work ): array {
	$began  = hrtime( true );
	$answer = $work();
	return array( $answer, ( hrtime( true ) - $began ) / 1e9 );
};

$phrases = array(
	'the camp staff', 'the order of the arrow', 'an eagle scout', 'a merit badge', 'the wood badge', 'at summer camp',
	'the council camp', 'the scout executive', 'the lodge chief', 'the vigil honor', 'the brotherhood', 'the ordeal',
	'the camporee', 'the jamboree troop', 'the district', 'the troop committee', 'the scoutmaster', 'the cub scouts',
	'the explorers', 'the sea scouts', 'the dining hall', 'the waterfront', 'the trading post', 'the campfire',
	'the court of honor', 'the silver beaver', 'the eagle badge', 'the patch', 'the neckerchief', 'the newsletter',
	'the annual banquet', 'the fellowship', 'the conclave', 'the section', 'the region', 'the national council',
	'the executive board', 'the camp director', 'the ranger', 'the chapel', 'the rifle range', 'the swimming pool',
	'the lake', 'the mess hall', 'the handbook', 'the uniform', 'the flag ceremony', 'the service project',
	'the work weekend', 'the dance team', 'the ceremonies team', 'the chapter', 'the charter', 'the merger',
	'the anniversary', 'the reunion', 'the alumni', 'the staff reunion', 'the camp song', 'the totem',
);
$kinds   = array( 'council-history', 'camp-life', 'units', 'local-events' );
$keys    = array();
foreach ( $phrases as $index => $phrase ) {
	$keys[] = sprintf( 'smt-test-many-%02d', $index + 1 );
}

$as( 'smtest_admin' );
$swept  = $fixture->sweep();
$before = SmtTestFixture::picture();
echo 'The site as found: ' . wp_json_encode( array_intersect_key( $before, array_flip( array( 'subjects', 'links', 'entries' ) ) ) ) . ( $swept ? "  ({$swept} things an earlier check left were taken away first)" : '' ) . "\n";

// ---- 1. Sixty entries, in bulk.
$as( 'smtest_historian' );
list( $added, $seconds ) = $timed(
	static function () use ( $api, $phrases, $keys, $kinds ): int {
		$added = 0;
		foreach ( $phrases as $index => $phrase ) {
			$answer = $api->propose_entry(
				array(
					'entry_key'      => $keys[ $index ],
					'canonical_name' => $phrase,
					'domain'         => $kinds[ $index % 4 ],
				)
			);
			$added += empty( $answer['ok'] ) ? 0 : 1;
		}
		return $added;
	}
);
$check( sprintf( 'sixty topical entries are proposed (%.1f seconds)', $seconds ), 60 === $added, $added );

$as( 'smtest_admin' );
list( $answer, $seconds ) = $timed( static fn() => $s->rule_service()->make_usual_many( $keys ) );
$rule_keys = array_merge( ...array_values( (array) ( $answer['made'] ?? array() ) ) );
$check( sprintf( 'the usual rules for all sixty with one call: %d draft rules (%.1f seconds)', count( $rule_keys ), $seconds ), ! empty( $answer['ok'] ) && 60 === count( $answer['made'] ) && array() === $answer['refused'] && count( $rule_keys ) >= 60, $answer['refused'] ?? $answer );

$as( 'smtest_historian' );
list( $answer, $seconds ) = $timed( static fn() => $s->dictionary()->approve_many( $keys ) );
$check( sprintf( 'sixty entries are approved with one call (%.1f seconds)', $seconds ), ! empty( $answer['ok'] ) && 60 === count( $answer['approved'] ) && array() === $answer['refused'], $answer['refused'] ?? $answer );
$terms = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug LIKE %s", 'smt-test-many-%' ) );
$check( 'each is a subject now', 60 === $terms, $terms );

$as( 'smtest_admin' );
list( $answers, $seconds ) = $timed(
	static function () use ( $s, $rule_keys ): array {
		$answers = array();
		foreach ( array_chunk( $rule_keys, 100 ) as $hundred ) {
			$answers[] = $s->rule_service()->validate_many( $hundred );
		}
		return $answers;
	}
);
$validated = array_sum( array_map( static fn( array $one ): int => count( (array) ( $one['validated'] ?? array() ) ), $answers ) );
$refused   = array_merge( ...array_map( static fn( array $one ): array => (array) ( $one['refused'] ?? array() ), $answers ) );
$check( sprintf( 'their %d rules are validated, a hundred with each call, in %d calls (%.1f seconds)', count( $rule_keys ), count( $answers ), $seconds ), count( $rule_keys ) === $validated && array() === $refused, $refused );
$check( 'the first call took a full hundred', 100 === count( (array) ( $answers[0]['validated'] ?? array() ) ) || count( $rule_keys ) < 100 );

// ---- 2. The page with them in the list.
list( $html, $seconds ) = $timed(
	static function () use ( $s ): string {
		ob_start();
		( new Admin\DictionaryPage( $s ) )->render();
		return (string) ob_get_clean();
	}
);
$check( sprintf( 'Historical Dictionaries draws with them in the list (%.2f seconds, %d characters)', $seconds, strlen( $html ) ), 60 === substr_count( $html, '<code>smt-test-many-' ) && false === strpos( $html, 'No rule yet:' ) && substr_count( $html, '<form' ) === substr_count( $html, '</form>' ) );

// ---- 3. The queue over the whole archive.
$set = $s->classification()->rule_set( true );
printf( "The run works with %d subjects and %d rules (the site's own, and this check's 60 subjects and %d rules).\n", count( $set->entries() ), count( $set->rules() ), count( $rule_keys ) );
$job = $fixture->job( array( 'mode' => 'full' ), 600 );
$check( 'the queue reads every memory and finishes', 'completed' === ( $job['status'] ?? '' ) && (int) ( $job['done'] ?? 0 ) === (int) ( $job['total'] ?? -1 ) && (int) $job['total'] > 2000 && 0 === (int) ( $job['failed'] ?? 1 ), $job );
$mine = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d AND e.entry_key LIKE %s", (int) ( $job['job_id'] ?? 0 ), 'smt-test-many-%' ) );
$all  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE job_id = %d", (int) ( $job['job_id'] ?? 0 ) ) );
printf(
	"QUEUE TIME  %d memories in %.0f seconds of work (%d steps of at most %d memories, %.2f seconds a step; on the Processing Queue page the steps follow each other, so the page takes a little longer than the work). It found %d results, %d of them for this check's 60 subjects: %s\n",
	(int) ( $job['total'] ?? 0 ),
	(float) ( $job['seconds'] ?? 0 ),
	(int) ( $job['steps'] ?? 0 ),
	(int) ( $job['batch_size'] ?? 0 ),
	(float) ( $job['seconds'] ?? 0 ) / max( 1, (int) ( $job['steps'] ?? 1 ) ),
	$all,
	$mine,
	wp_json_encode( $job['found'] ?? array() )
);
$check( 'the sixty subjects were found in the archive, so the time is for a real load', $mine > 1000, $mine );

// ---- Put everything back.
$as( 'smtest_admin' );
list( , $seconds ) = $timed(
	static function () use ( $fixture ): bool {
		$fixture->remove();
		return true;
	}
);
$after = SmtTestFixture::picture();
$check( sprintf( 'end: this check\'s sixty entries, their rules and subjects, and its job are gone (%.1f seconds)', $seconds ), null === $api->find_entry( 'smt-test-many-01' ) && null === $s->rules()->find_current( 'smt-test-many-01/names' ) && false === get_term_by( 'slug', 'smt-test-many-01', 'sm_subject' ) );
$check( 'end: everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
