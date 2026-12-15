<?php
/**
 * What the browser check of topical subjects (topical.mjs) asks the test website outside the
 * browser: its own entries and draft memories, the one job that reads them, where things
 * stand, and the removal of all of it. The new buttons and screens are clicked in the browser.
 *
 * Commands (the first argument), each answers with one line of JSON:
 *   setup   takes away what an earlier run left, notes the picture of the site, and proposes
 *           three candidate entries (keys beginning smt-test-b-) with no rule
 *   run     approves the three, validates their rules, makes four draft memories (one with
 *           twelve PDF pages handed in) and runs one job that files over those four only
 *   state   this check's links, and approved results waiting to be filed (its own, others')
 *   clean   removes everything and says whether the site is as it was at "setup"
 *
 * It refuses to run anywhere but on an address ending in .ddev.site.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/browser/topical-helper.php state
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;

require dirname( __DIR__ ) . '/integration/fixture.php';

const SMT_BROWSER_NOTE = 'smt_test_topical_browser';

global $wpdb;
$p = $wpdb->prefix;
$s = Plugin::services();

ob_start();
if ( ! SmtTestFixture::may_run( 'topical-helper.php' ) ) {
	ob_end_clean();
	echo wp_json_encode( array( 'error' => 'This is for the local test website only.' ) ) . "\n";
	return;
}
ob_end_clean();

wp_set_current_user( (int) get_user_by( 'login', 'smtest_admin' )->ID );
$fixture = new SmtTestFixture();
$note    = (array) get_option( SMT_BROWSER_NOTE, array() );
$command = (string) ( $args[0] ?? '' );
$keys    = array( 'smt-test-b-camp-life', 'smt-test-b-staff', 'smt-test-b-muster' );
$say     = static function ( array $answer ): void {
	echo wp_json_encode( $answer ) . "\n";
};
$forget  = static function () use ( $fixture, $note ): void {
	foreach ( (array) ( $note['jobs'] ?? array() ) as $job_id ) {
		$fixture->forget_job( $fixture->own_job( (int) $job_id ) );
	}
	$fixture->remove();
};

if ( 'setup' === $command ) {
	$forget();
	$picture = SmtTestFixture::picture();
	$answers = array(
		$s->dictionary()->propose( array( 'entry_key' => $keys[0], 'canonical_name' => 'Quillbrook Camp Life', 'domain' => 'camp-life' ) ),
		$s->dictionary()->propose( array( 'entry_key' => $keys[1], 'canonical_name' => 'Quillbrook Staff', 'domain' => 'camp-life', 'parent_entry_key' => $keys[0], 'aliases' => array( 'Quillbrook Crew' ), 'exclusion_terms' => array( 'Sergeant' ) ) ),
		$s->dictionary()->propose( array( 'entry_key' => $keys[2], 'canonical_name' => 'Quillbrook Muster', 'domain' => 'local-events', 'parent_entry_key' => $keys[0] ) ),
	);
	update_option( SMT_BROWSER_NOTE, array( 'picture' => $picture, 'jobs' => array() ), false );
	$say( array( 'proposed' => count( array_filter( array_column( $answers, 'ok' ) ) ), 'keys' => $keys ) );
	return;
}

if ( 'run' === $command ) {
	$approved  = $s->dictionary()->approve_many( $keys );
	$rule_keys = array();
	foreach ( $keys as $key ) {
		foreach ( array( 'names', 'near-spelling' ) as $kind ) {
			if ( $s->rules()->find_current( $key . '/' . $kind ) ) {
				$rule_keys[] = $key . '/' . $kind;
			}
		}
	}
	$validated = $s->rule_service()->validate_many( $rule_keys );

	$about = array();
	for ( $number = 1; $number <= 12; $number++ ) {
		$about[] = $number % 2 ? 'Every member of the Quillbrook staff reports to the director. The Quillbrook Staff eats first.' : 'Maps of the trails and of the lake shore.';
	}
	$titles = array(
		'about'  => 'a handbook in a PDF',
		'once'   => 'council minutes',
		'plural' => 'two Quillbrook Musters of the sixties',
		'ruled'  => 'Quillbrook Staff Sergeant Miller comes home',
	);
	$posts  = array(
		'about'  => $fixture->memory( $titles['about'], $about ),
		'once'   => $fixture->memory( $titles['once'], array(), array( 'content' => 'The council met in March. A word of thanks went to the Quillbrook staff of last summer.' ) ),
		'plural' => $fixture->memory( $titles['plural'] ),
		'ruled'  => $fixture->memory( $titles['ruled'] ),
	);
	$job    = $fixture->job( array( 'mode' => 'posts', 'post_ids' => array_values( $posts ), 'dry_run' => false ) );
	$note['jobs'][] = (int) ( $job['job_id'] ?? 0 );
	update_option( SMT_BROWSER_NOTE, $note, false );
	$found = $wpdb->get_results( $wpdb->prepare( "SELECT r.post_id, e.entry_key, r.relationship, r.score FROM {$p}smt_results r JOIN {$p}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d ORDER BY r.post_id", (int) ( $job['job_id'] ?? 0 ) ), ARRAY_A );
	$say(
		array(
			'approved'  => count( (array) ( $approved['approved'] ?? array() ) ),
			'validated' => count( (array) ( $validated['validated'] ?? array() ) ),
			'job'       => (string) ( $job['status'] ?? '' ),
			'posts'     => $posts,
			'titles'    => array_map( static fn( string $title ): string => SmtTestFixture::TITLE_PREFIX . ': ' . $title, $titles ),
			'found'     => $found,
		)
	);
	return;
}

if ( 'state' === $command ) {
	$mine = "r.post_id IN ( SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_smt_test_memory' )";
	$say(
		array(
			'links'           => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug LIKE 'smt-test-%'" ),
			'own_to_file'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results r WHERE r.review_status = 'approved' AND r.batch_id = '' AND {$mine}" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'others_to_file'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results r JOIN {$p}smt_jobs j ON j.id = r.job_id WHERE j.dry_run = 0 AND r.review_status = 'approved' AND r.batch_id = '' AND NOT {$mine}" ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			'rules'           => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT rule_key ) FROM {$p}smt_rules WHERE rule_key LIKE 'smt-test-b-%'" ),
			'under'           => (string) ( $s->entries()->find_by_key( $keys[0] )->parent_entry_key ?? '' ),
		)
	);
	return;
}

if ( 'clean' === $command ) {
	$forget();
	delete_option( SMT_BROWSER_NOTE );
	$say(
		array(
			'as_found' => isset( $note['picture'] ) && SmtTestFixture::picture() === $note['picture'],
			'left'     => (int) $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM {$p}smt_entries WHERE entry_key LIKE 'smt-test-%' ) + ( SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_smt_test_memory' )" ),
		)
	);
	return;
}

$say( array( 'error' => 'Say which: setup, run, state, clean.' ) );
