<?php
/**
 * Integration check of approving, filing and Rollback on the test website.
 *
 * It makes links between memories and subjects, and only between memories and subjects of
 * its own: four entries (smt-test-…), their rules and five draft memories. It approves three
 * of the entries, runs jobs that file over its five memories, files, undoes every batch and
 * removes everything it made.
 *
 * It works beside whatever the test site holds, resets nothing, and proves at its end that
 * everything else is as it was. It never files without naming its own results.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/filing.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'filing.php' ) ) {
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
$code    = static fn( array $answer ): string => (string) ( $answer['errors'][0]['code'] ?? '' );
$as      = static function ( string $login ): void {
	wp_set_current_user( (int) get_user_by( 'login', $login )->ID );
};
// This check counts its own things only: the site holds subjects and links of others.
$mine    = static fn( array $rows ): int => count( array_filter( $rows, static fn( $row ): bool => 0 === strpos( (string) ( $row['entry_key'] ?? '' ), 'smt-test-' ) ) );
$links   = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug LIKE 'smt-test-%'" );
$terms   = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug LIKE 'smt-test-%'" );
$result  = static function ( int $job_id, int $post_id ) use ( $wpdb ): int {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}smt_results WHERE job_id = %d AND post_id = %d ORDER BY id LIMIT 1", $job_id, $post_id ) );
};

$as( 'smtest_admin' );
$admin  = get_current_user_id();
$fixture->sweep();
$before = SmtTestFixture::picture();

$returned = array();
add_action(
	'sm_taxonomy_entry_returned_to_candidate',
	static function ( $entry ) use ( &$returned ): void {
		$returned = (array) $entry;
	}
);
$fired = array();
foreach ( array( 'sm_taxonomy_entry_approved', 'sm_taxonomy_entry_deprecated', 'sm_taxonomy_rule_validated', 'sm_taxonomy_assignments_changed' ) as $hook ) {
	add_action(
		$hook,
		static function ( ...$given ) use ( &$fired, $hook ): void {
			$fired[ $hook ][] = $given;
		},
		10,
		4
	);
}

// ---- This check's own entries, rules and memories. Names nobody uses.
$api->propose_entry( array( 'entry_key' => 'smt-test-meets', 'canonical_name' => 'Varnholt Meets', 'domain' => 'local-events' ) );
foreach ( array( 'spring' => 'Varnholt Spring Meet', 'autumn' => 'Varnholt Autumn Meet', 'winter' => 'Varnholt Winter Meet' ) as $season => $name ) {
	$api->propose_entry( array( 'entry_key' => 'smt-test-meet-' . $season, 'canonical_name' => $name, 'domain' => 'local-events', 'parent_entry_key' => 'smt-test-meets' ) );
}
$made = $s->rule_service()->make_usual_many( array( 'smt-test-meets', 'smt-test-meet-spring', 'smt-test-meet-autumn', 'smt-test-meet-winter' ) );
$check( 'start: four candidate entries of this check\'s own, each with its usual draft rules', 4 === $mine( $api->vocabulary( array( 'status' => 'candidate', 'search' => 'smt-test-meet' ) ) ) && 4 === count( (array) ( $made['made'] ?? array() ) ), $made );

$spring_1 = $fixture->memory( 'a Varnholt Spring Meet patch' );
$spring_2 = $fixture->memory( 'the Varnholt Spring Meet programme' );
$autumn_1 = $fixture->memory( 'Varnholt Autumn Meet photographs' );
$autumn_2 = $fixture->memory( 'a Varnholt Autumn Meet banner' );
$winter   = $fixture->memory( 'a Varnholt Winter Meet flyer' );
$memories = $fixture->posts();
$modified = $wpdb->get_results( 'SELECT ID, post_modified_gmt, post_content, post_title, post_status FROM ' . $wpdb->posts . ' WHERE ID IN (' . implode( ',', $memories ) . ') ORDER BY ID', ARRAY_A );
$run      = static fn( array $post_ids ): array => $fixture->job( array( 'mode' => 'posts', 'post_ids' => $post_ids, 'dry_run' => false ) );

$check( 'start: no subject term and no link of this check\'s own', 0 === $terms() && 0 === $links(), array( $terms(), $links() ) );

// ---- Approving entries makes subjects.
$check( 'an entry cannot be approved before its parent (conflict)', 'conflict' === $code( $s->dictionary()->approve( 'smt-test-meet-spring' ) ) );
$as( 'smtest_subscriber' );
$check( 'a person without the right cannot approve an entry (not_allowed)', 'not_allowed' === $code( $s->dictionary()->approve( 'smt-test-meets' ) ) );
$as( 'smtest_admin' );
foreach ( array( 'smt-test-meets', 'smt-test-meet-spring', 'smt-test-meet-autumn' ) as $key ) {
	$check( "approve {$key}", $s->dictionary()->approve( $key )['ok'] );
}
$term   = get_term_by( 'slug', 'smt-test-meet-spring', 'sm_subject' );
$parent = get_term_by( 'slug', 'smt-test-meets', 'sm_subject' );
$check( 'the subject term has the entry key as its slug and sits under its parent', $term && $parent && (int) $term->parent === (int) $parent->term_id && 'Varnholt Spring Meet' === $term->name );
$check( 'sm_taxonomy_entry_approved fired three times with the entry (term_slug = key)', 3 === count( $fired['sm_taxonomy_entry_approved'] ?? array() ) && 'smt-test-meets' === $fired['sm_taxonomy_entry_approved'][0][0]['term_slug'] );
$check( 'the vocabulary lists the three approved entries', 3 === $mine( $api->vocabulary() ) && 4 === $mine( $api->vocabulary( array( 'status' => array( 'approved', 'candidate' ) ) ) ) );

// ---- Validating rules.
$check( 'a rule of a candidate entry cannot be validated (conflict)', 'conflict' === $code( $s->rule_service()->validate( 'smt-test-meet-winter/names' ) ) );
$check( 'validate two rules', $s->rule_service()->validate( 'smt-test-meet-spring/names' )['ok'] && $s->rule_service()->validate( 'smt-test-meet-autumn/names' )['ok'] );
$check( 'sm_taxonomy_rule_validated fired twice with the rule', 2 === count( $fired['sm_taxonomy_rule_validated'] ?? array() ) && 'validated' === $fired['sm_taxonomy_rule_validated'][0][0]['status'] );

// ---- A job that files: approved subjects and validated rules only; results wait for a historian.
$job = $run( $memories );
$check( 'the job waits for a historian', 'awaiting_review' === ( $job['status'] ?? '' ) && 5 === ( $job['done'] ?? 0 ), $job );
$found = $wpdb->get_results( $wpdb->prepare( "SELECT r.post_id, e.entry_key, r.review_status, r.relationship, r.needs_review FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d ORDER BY r.post_id", $job['job_id'] ), ARRAY_A );
$check(
	'four suggestions, all pending and primary; none for the candidate entry, and none by a draft rule',
	array( "{$spring_1}:smt-test-meet-spring", "{$spring_2}:smt-test-meet-spring", "{$autumn_1}:smt-test-meet-autumn", "{$autumn_2}:smt-test-meet-autumn" ) === array_map( static fn( $r ) => $r['post_id'] . ':' . $r['entry_key'], $found )
		&& array( 'pending' ) === array_values( array_unique( array_column( $found, 'review_status' ) ) ) && array( 'primary' ) === array_values( array_unique( array_column( $found, 'relationship' ) ) ),
	$found
);
$check( 'the job remembered what it read (wp_smt_documents): its five memories, with the rules it read them by', 5 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_documents WHERE post_id IN (" . implode( ',', $memories ) . ') AND rule_set_hash = %s', $job['rule_set_hash'] ) ) );
$check( 'still no link: a suggestion changes nothing', 0 === $links() );

// ---- A historian reviews.
$as( 'smtest_historian' );
$r_spring_1 = $result( $job['job_id'], $spring_1 );
$r_spring_2 = $result( $job['job_id'], $spring_2 );
$r_autumn_1 = $result( $job['job_id'], $autumn_1 );
$r_autumn_2 = $result( $job['job_id'], $autumn_2 );
$queue      = $s->review()->queue( array( 'queue' => 'suggested', 'review_status' => 'pending', 'dry_run' => false, 'job_id' => $job['job_id'] ) );
$check( 'the historian sees four suggestions with evidence', $queue['ok'] && 4 === $queue['total'] && ! empty( $queue['items'][0]['evidence'][0]['snippet'] ), $queue['total'] ?? $queue );
$check( 'approve', $s->review()->approve( $r_spring_1 )['ok'] );
$check( 'approving twice is refused (conflict)', 'conflict' === $code( $s->review()->approve( $r_spring_1 ) ) );
$check( 'reject', $s->review()->reject( $r_autumn_2 )['ok'] );
$fixed = $s->review()->correct( $r_autumn_1, array( 'relationship' => 'secondary' ) );
$check( 'correct: the result says "secondary", is marked corrected and still waits', $fixed['ok'] && 'secondary' === $fixed['result']['relationship'] && in_array( 'corrected', $fixed['result']['reasons'], true ) && 'pending' === $fixed['result']['review_status'], $fixed );
$check( 'approve the corrected result', $s->review()->approve( $r_autumn_1 )['ok'] );
$check( 'a historian may not file (not_allowed)', 'not_allowed' === $code( $s->filing()->file_approved( array( $r_spring_1, $r_autumn_1 ) ) ) );
$check( 'approving files nothing', 0 === $links() );

// ---- Filing. Always by naming this check's own results: the site may hold approved results of others.
$as( 'smtest_admin' );
$filed = $s->filing()->file_approved( array( $r_spring_1, $r_autumn_1 ) );
$batch = (string) ( $filed['batch_id'] ?? '' );
$fixture->batch( $batch );
$check( 'filing made two links in one batch', $filed['ok'] && 2 === $filed['filed'] && 2 === $filed['links_added'] && 0 === $filed['already_there'] && 2 === $links(), $filed );
$check( 'the memories are filed under their subjects', has_term( 'smt-test-meet-spring', 'sm_subject', $spring_1 ) && has_term( 'smt-test-meet-autumn', 'sm_subject', $autumn_1 ) && ! has_term( '', 'sm_subject', $autumn_2 ) );
$told = $fired['sm_taxonomy_assignments_changed'] ?? array();
$check( 'sm_taxonomy_assignments_changed fired once: posts, slugs, batch, "applied"', 1 === count( $told ) && array( $spring_1, $autumn_1 ) === $told[0][0] && array( 'smt-test-meet-spring', 'smt-test-meet-autumn' ) === $told[0][1] && $batch === $told[0][2] && 'applied' === $told[0][3], $told );
$check( 'the log holds one row per link, written as added and not there before', 2 === count( $s->log()->batch( $batch ) ) && array( false ) === array_values( array_unique( array_column( $s->log()->batch( $batch ), 'was_present_before' ) ) ) );
$check( 'nothing else about the memories changed (title, text, state, modified time)', $modified === $wpdb->get_results( 'SELECT ID, post_modified_gmt, post_content, post_title, post_status FROM ' . $wpdb->posts . ' WHERE ID IN (' . implode( ',', $memories ) . ') ORDER BY ID', ARRAY_A ) );
$again = $s->filing()->file_approved( array( $r_spring_1, $r_autumn_1 ) );
$check( 'filing the same results again files nothing and says why', ! $again['ok'] && 'invalid' === $code( $again ) && 2 === count( (array) ( $again['skipped'] ?? array() ) ) && 2 === $links(), $again );
$check( 'a subject with filed memories cannot go back to candidate (conflict)', 'conflict' === $code( $s->dictionary()->return_to_candidate( 'smt-test-meet-spring' ) ) );

// ---- A link that was there before a batch is not that batch's to remove.
$t_spring = (int) $term->term_id;
$tt       = $s->taxonomy()->term_taxonomy_id( $t_spring );
$early    = wp_generate_uuid4();
$fixture->batch( $early );
$s->log()->record( $early, $spring_2, $tt, 'added', false, 0, $admin ); // An earlier batch of this plugin's own, logged first, then made.
( new \ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectLinks() )->add( $spring_2, $t_spring );
$as( 'smtest_historian' );
$check( 'approve the last open result', $s->review()->approve( $r_spring_2 )['ok'] );
$as( 'smtest_admin' );
$check( 'the job is complete once its last result is decided', 'completed' === $s->jobs()->find( $job['job_id'] )['status'] );
$second = $s->filing()->file_approved( array( $r_spring_2 ) );
$fixture->batch( (string) ( $second['batch_id'] ?? '' ) );
$check( 'filing a link that is already there adds nothing and says so', $second['ok'] && 1 === $second['filed'] && 0 === $second['links_added'] && 1 === $second['already_there'] && 3 === $links(), $second );
$undo = $s->rollback()->undo( (string) $second['batch_id'] );
$check( 'undoing that batch leaves the earlier link alone', $undo['ok'] && 0 === $undo['links_removed'] && 1 === $undo['left_alone'] && has_term( 'smt-test-meet-spring', 'sm_subject', $spring_2 ), $undo );
$undo = $s->rollback()->undo( $early );
$check( 'undoing the earlier batch removes it', $undo['ok'] && 1 === $undo['links_removed'] && ! has_term( 'smt-test-meet-spring', 'sm_subject', $spring_2 ), $undo );

// ---- Rollback of the first batch.
$as( 'smtest_historian' );
$check( 'a historian may not undo a batch (not_allowed)', 'not_allowed' === $code( $s->rollback()->undo( $batch ) ) );
$as( 'smtest_admin' );
$check( 'an unknown batch is refused (not_found)', 'not_found' === $code( $s->rollback()->undo( wp_generate_uuid4() ) ) );
$undo = $s->rollback()->undo( $batch );
$told = $fired['sm_taxonomy_assignments_changed'] ?? array();
$last = end( $told );
$check( 'Rollback removed exactly the two links the batch added', $undo['ok'] && 2 === $undo['links_removed'] && 0 === $links(), $undo );
$check( 'sm_taxonomy_assignments_changed fired with "rolled_back"', $batch === $last[2] && 'rolled_back' === $last[3] && array( $spring_1, $autumn_1 ) === $last[0], $last );
$check( 'the batch\'s results wait for a historian again', 'pending' === $s->results()->find( $r_spring_1 )['review_status'] && '' === $s->results()->find( $r_spring_1 )['batch_id'] );
$check( 'a batch cannot be undone twice (conflict)', 'conflict' === $code( $s->rollback()->undo( $batch ) ) );

// ---- A rejected suggestion is not made again while nothing has changed.
$job2 = $run( $memories );
$check( 'the second job suggests the rejected pair no more', 0 === $result( (int) $job2['job_id'], $autumn_2 ) && $result( (int) $job2['job_id'], $spring_1 ) > 0, $job2 );

// ---- A validated rule may file by itself, when its results need no review.
$rule           = $s->rules()->find_current( 'smt-test-meet-spring/names' )->to_array();
$rule['review'] = 'below_primary';
$check( 'a changed rule is a draft again', $s->rule_service()->save( $rule )['ok'] && 'draft' === $s->rules()->find_current( 'smt-test-meet-spring/names' )->status );
$check( 'automatic filing is refused for a draft (conflict)', 'conflict' === $code( $s->rule_service()->set_auto_apply( 'smt-test-meet-spring/names', true ) ) );
$check( 'validate it and switch automatic filing on', $s->rule_service()->validate( 'smt-test-meet-spring/names' )['ok'] && $s->rule_service()->set_auto_apply( 'smt-test-meet-spring/names', true )['ok'] );

$brake = static fn() => false;
add_filter( 'sm_taxonomy_auto_apply_allowed', $brake );
$job3 = $run( array( $spring_1, $spring_2 ) );
$check( 'with the site-wide brake on, nothing files by itself', 'awaiting_review' === $job3['status'] && 0 === $links(), $job3 );
remove_filter( 'sm_taxonomy_auto_apply_allowed', $brake );

$count = count( $fired['sm_taxonomy_assignments_changed'] );
$job4  = $run( array( $spring_1, $spring_2 ) );
$auto  = $s->log()->batches( 1 )[0];
$fixture->batch( (string) $auto['batch_id'] );
$check( 'the rule filed its two clear matches by itself, and the job is complete', 'completed' === $job4['status'] && 2 === $links() && 2 === $auto['links_added'] && 0 === $auto['user_id'] && has_term( 'smt-test-meet-spring', 'sm_subject', $spring_1 ) && has_term( 'smt-test-meet-spring', 'sm_subject', $spring_2 ), array( $job4, $auto ) );
$check( 'that told the site once', $count + 1 === count( $fired['sm_taxonomy_assignments_changed'] ) );
$undo = $s->rollback()->undo( $auto['batch_id'] );
$check( 'the automatic batch can be undone like any other', $undo['ok'] && 2 === $undo['links_removed'] && 0 === $links(), $undo );

// ---- Deprecating (a throwaway entry, removed again).
$s->dictionary()->propose( array( 'entry_key' => 'smt-test-throwaway', 'canonical_name' => 'Test entry, please ignore', 'domain' => 'memorabilia' ) );
$s->dictionary()->approve( 'smt-test-throwaway' );
$check( 'deprecate', $s->dictionary()->deprecate( 'smt-test-throwaway' )['ok'] && 1 === count( $fired['sm_taxonomy_entry_deprecated'] ?? array() ) && 'deprecated' === $fired['sm_taxonomy_entry_deprecated'][0][0]['status'] );

// ---- A memory deleted for good takes what was found in it along.
$gone  = $fixture->memory( 'a Varnholt Spring Meet flag, soon deleted' );
$job5  = $run( array( $gone ) );
$t     = $wpdb->prefix . 'smt_results';
$kept  = static fn( int $post_id ): array => array(
	(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE post_id = %d", $post_id ) ),
	(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_documents WHERE post_id = %d", $post_id ) ),
);
$had   = $kept( $gone );
$shown = static fn( int $post_id ): int => (int) $s->results()->query( array( 'post_id' => $post_id, 'per_page' => 1 ) )['total'];
$check( 'a memory that was read has results and a note that it was read', $had[0] > 0 && 1 === $had[1] && $shown( $gone ) === $had[0], $had );

// A result of a memory that is not there (no post has this number): one row in this plugin's own table.
$nowhere = 2000000000;
$summed  = array_sum( $s->results()->job_summary( (int) $job5['job_id'] ) );
$waiting = $s->results()->pending_in_job( (int) $job5['job_id'] );
$wpdb->query( $wpdb->prepare( "INSERT INTO {$t} (job_id, post_id, entry_id, rule_id, rule_version, score, relationship, needs_review, reasons, evidence, content_hash, review_status, reviewed_by, reviewed_at, batch_id) SELECT job_id, %d, entry_id, rule_id, rule_version, score, relationship, needs_review, reasons, evidence, content_hash, review_status, reviewed_by, reviewed_at, batch_id FROM {$t} WHERE post_id = %d LIMIT 1", $nowhere, $gone ) );
$check( 'a result whose memory is not there is not shown and not counted', 1 === $kept( $nowhere )[0] && 0 === $shown( $nowhere ) && $summed === array_sum( $s->results()->job_summary( (int) $job5['job_id'] ) ) && $waiting === $s->results()->pending_in_job( (int) $job5['job_id'] ), array( $kept( $nowhere ), $shown( $nowhere ) ) );
$check( 'the clean-up removes it, and nothing of a memory that is there', $s->results()->forget_gone() >= 1 && 0 === $kept( $nowhere )[0] && $had === $kept( $gone ), array( $kept( $nowhere ), $kept( $gone ) ) );

wp_delete_post( $gone, true );
$check( 'deleted for good: its results and its note are removed from this plugin\'s tables', array( 0, 0 ) === $kept( $gone ), $kept( $gone ) );

// ---- Back to candidates, and then everything of this check's own is removed.
foreach ( array( 'smt-test-meet-spring', 'smt-test-meet-autumn', 'smt-test-meets' ) as $key ) {
	$check( "return {$key} to candidate", $s->dictionary()->return_to_candidate( $key )['ok'] );
	$check( "sm_taxonomy_entry_returned_to_candidate fired for {$key}, with the entry as a candidate without a term (1.1.0)", $key === ( $returned['entry_key'] ?? '' ) && 'candidate' === $returned['status'] && '' === $returned['term_slug'], $returned );
}
$check( 'the three entries\' subjects are gone, and no link of this check\'s own is left', false === get_term_by( 'slug', 'smt-test-meets', 'sm_subject' ) && false === get_term_by( 'slug', 'smt-test-meet-spring', 'sm_subject' ) && 0 === $links(), array( $terms(), $links() ) );
$check( 'every batch this check filed is undone', 0 === count( array_filter( $s->log()->batches( 100 ), static fn( $b ) => '' === $b['undone_at'] && in_array( $b['batch_id'], array( $batch, $early, (string) $second['batch_id'], (string) $auto['batch_id'] ), true ) ) ) );

$fixture->remove();
$after = SmtTestFixture::picture();
$check( 'end: this check\'s entries, rules, memories, jobs and batches are gone', null === $api->find_entry( 'smt-test-meets' ) && null === $api->find_entry( 'smt-test-throwaway' ) && null === $s->rules()->find_current( 'smt-test-meet-spring/names' ) && null === get_post( $spring_1 ) && null === $s->jobs()->find( (int) $job['job_id'] ) && array() === $s->log()->batch( $batch ) );
$check( 'end: everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
