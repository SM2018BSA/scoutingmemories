<?php
/**
 * Integration check of the queue on the test website: start, no double job, bounded steps,
 * pause, resume, cancel, a memory that cannot be read, retry, and a step run twice.
 *
 * Every job here is a DRY RUN: it reads memories and writes only this plugin's own tables.
 * It removes each job it made, most of them as it goes: the site keeps the reports of the
 * newest five dry runs only, and a report that was there before must not be the one dropped.
 *
 * It works beside whatever the test site holds, resets nothing, and proves at its end that
 * everything else is as it was.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/queue.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Infrastructure\WordPress\CollectionMemories;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Plugin;

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'queue.php' ) ) {
	return;
}

$fixture = new SmtTestFixture();
$fixture->sweep();
$before  = SmtTestFixture::picture();
$s       = Plugin::services();
$api    = apply_filters( 'sm_taxonomy_api', null );
$failed = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};

$moves = array();
add_action(
	'sm_taxonomy_job_status_changed',
	static function ( $job_id, $from, $to ) use ( &$moves ): void {
		$moves[] = "$job_id:$from>$to";
	},
	10,
	3
);

global $wpdb;
$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_title LIKE '%jamboree%' ORDER BY ID LIMIT 12" ) );
$check( 'twelve test memories found', 12 === count( $ids ), $ids );

// A person without the right may not start a job.
$admin = get_current_user_id();
wp_set_current_user( (int) get_user_by( 'login', 'smtest_historian' )->ID );
$answer = $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => $ids ) );
$check( 'a historian may not start a job (not_allowed)', ! $answer['ok'] && 'not_allowed' === $answer['errors'][0]['code'], $answer );
wp_set_current_user( $admin );

$answer = $api->enqueue_scan( array( 'mode' => 'no-such-mode' ) );
$check( 'an unknown mode is refused (invalid)', ! $answer['ok'] && 'invalid' === $answer['errors'][0]['code'], $answer );
// Mode "collection" (contract 1.1.0): this plugin asks its own filter which memories a collection holds.
// In this test nobody but the test answers (another plugin's answer is set aside for this run only).
remove_all_filters( 'sm_taxonomy_collection_post_ids' );
CollectionMemories::forget();
$answer = $api->enqueue_scan( array( 'mode' => 'collection', 'collection_id' => 987654 ) );
$check( 'a collection nobody answers for, without post_ids, is refused (invalid)', ! $answer['ok'] && 'invalid' === $answer['errors'][0]['code'], $answer );

$asked   = array();
$holds   = array_merge( array_reverse( array_slice( $ids, 0, 7 ) ), array( $ids[0], 0, 'x' ) );
$answers = static function ( $given, $collection_id ) use ( &$asked, $holds ) {
	$asked[] = array( $given, $collection_id );
	return 987654 === (int) $collection_id ? $holds : $given;
};
add_filter( 'sm_taxonomy_collection_post_ids', $answers, 10, 2 );
CollectionMemories::forget();
$answer = $api->enqueue_scan( array( 'mode' => 'collection', 'collection_id' => 987654, 'batch_size' => 5 ) );
$job_c  = $fixture->own_job( (int) ( $answer['job_id'] ?? 0 ) );
$job    = $s->jobs()->find( $job_c );
$check( 'the filter is asked with null and the collection number', array( null, 987654 ) === ( $asked[0] ?? null ), $asked );
$check( 'a collection job is queued with the answered memories counted, each once', $answer['ok'] && 7 === $job['total'] && array() === $job['scope']['post_ids'] && 987654 === $job['scope']['collection_id'], array( $answer, $job ) );
$s->scheduler()->unschedule( $job_c );
$s->runner()->step( $job_c );
$check( 'its first step reads five of them, lowest number first', 5 === $s->jobs()->find( $job_c )['done'] && $ids[4] === $s->jobs()->find( $job_c )['cursor_post_id'] );

// The answer goes away in the middle (Discovery switched off): the job stops with the reason, and Retry goes on.
remove_filter( 'sm_taxonomy_collection_post_ids', $answers, 10 );
CollectionMemories::forget();
$s->scheduler()->unschedule( $job_c );
$s->runner()->step( $job_c );
$job = $s->jobs()->find( $job_c );
$check( 'with no answer any more the job stops and says why', 'failed' === $job['status'] && false !== strpos( (string) $job['failed_posts'][0], 'Nothing answers which memories collection 987654 holds' ), $job );
add_filter( 'sm_taxonomy_collection_post_ids', $answers, 10, 2 );
CollectionMemories::forget();
$check( 'retry', $s->queue()->retry( $job_c )['ok'] );
for ( $i = 0; $i < 4 && 'completed' !== $s->jobs()->find( $job_c )['status']; $i++ ) {
	$s->scheduler()->unschedule( $job_c );
	$s->runner()->step( $job_c );
}
$job = $s->jobs()->find( $job_c );
$check( 'after retry the collection job reads the rest and completes', 'completed' === $job['status'] && 7 === $job['done'] && 0 === $job['failed'], $job );
remove_filter( 'sm_taxonomy_collection_post_ids', $answers, 10 );
CollectionMemories::forget();

$empty = static fn() => array();
add_filter( 'sm_taxonomy_collection_post_ids', $empty );
$answer = $api->enqueue_scan( array( 'mode' => 'collection', 'collection_id' => 987655 ) );
$check( 'a collection that holds no memories is refused (invalid)', ! $answer['ok'] && 'invalid' === $answer['errors'][0]['code'], $answer );
remove_filter( 'sm_taxonomy_collection_post_ids', $empty );
CollectionMemories::forget();
$answer = $api->enqueue_scan( array( 'mode' => 'collection', 'collection_id' => 987654, 'post_ids' => array_slice( $ids, 0, 3 ) ) );
$check( 'with no answer, a collection job handed post_ids is still queued', $answer['ok'] && 3 === $s->jobs()->find( (int) $answer['job_id'] )['total'], $answer );
$s->queue()->cancel( $fixture->own_job( (int) ( $answer['job_id'] ?? 0 ) ) );
$fixture->forget_job( (int) ( $answer['job_id'] ?? 0 ) );
$fixture->forget_job( $job_c );

// A dry run must not note any memory as classified (rows there come from real jobs only).
$documents_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_documents" );

// Start: dry run by default, five memories a step.
$moves = array();
$answer = $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => $ids, 'batch_size' => 5 ) );
$job_id = $fixture->own_job( (int) ( $answer['job_id'] ?? 0 ) );
$job    = $s->jobs()->find( $job_id );
$check( 'the job is queued as a dry run', $answer['ok'] && $job && $job['dry_run'] && 'pending' === $job['status'] && 12 === $job['total'], $answer );
$check( 'its first step waits in Action Scheduler, group sm-taxonomy', $s->scheduler()->is_waiting( $job_id ) );

$again = $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => $ids ) );
$check( 'the same job is not queued twice (conflict)', ! $again['ok'] && 'conflict' === $again['errors'][0]['code'], $again );

// One step reads five memories and no more.
$s->scheduler()->unschedule( $job_id ); // This script runs the steps itself, one at a time.
$s->runner()->step( $job_id );
$job = $s->jobs()->find( $job_id );
$check( 'one step read five memories', 5 === $job['done'] && $ids[4] === $job['cursor_post_id'] && 'validating' === $job['status'], $job );
$check( 'the step queued the next step', $s->scheduler()->is_waiting( $job_id ) );
$check( 'the step went through extracting, normalizing, matching, validating', array( "$job_id:pending>extracting", "$job_id:extracting>normalizing", "$job_id:normalizing>matching", "$job_id:matching>validating" ) === $moves, $moves );

// Pause: nothing waits, and a step that arrives anyway does nothing.
$check( 'pause', $s->queue()->pause( $job_id )['ok'] && ! $s->scheduler()->is_waiting( $job_id ) );
$s->runner()->step( $job_id );
$check( 'a paused job does not move', 5 === $s->jobs()->find( $job_id )['done'] );
$check( 'pausing twice is refused (conflict)', 'conflict' === $s->queue()->pause( $job_id )['errors'][0]['code'] );

// Resume.
$check( 'resume queues the next step', $s->queue()->resume( $job_id )['ok'] && $s->scheduler()->is_waiting( $job_id ) );
$s->scheduler()->unschedule( $job_id );
$s->runner()->step( $job_id );
$check( 'after resume the next five are read', 10 === $s->jobs()->find( $job_id )['done'] );

// The same step run twice keeps nothing twice.
$kept = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE job_id = %d", $job_id ) );
$s->jobs()->update( $job_id, array( 'cursor_post_id' => $ids[4], 'done' => 5 ) );
$s->scheduler()->unschedule( $job_id );
$s->runner()->step( $job_id );
$twice = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE job_id = %d", $job_id ) );
$check( 'a step run twice keeps each result once', $kept === $twice && $kept > 0, array( $kept, $twice ) );

// Cancel.
$check( 'cancel', $s->queue()->cancel( $job_id )['ok'] && 'cancelled' === $s->jobs()->find( $job_id )['status'] && ! $s->scheduler()->is_waiting( $job_id ) );
$s->runner()->step( $job_id );
$check( 'a cancelled job does not move', 10 === $s->jobs()->find( $job_id )['done'] );
$check( 'a cancelled job cannot be retried (conflict)', 'conflict' === $s->queue()->retry( $job_id )['errors'][0]['code'] );
$check( 'a dry run wrote no row in wp_smt_documents', $documents_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_documents" ) );
$fixture->forget_job( $job_id );

// A memory that cannot be read is noted and skipped; Retry reads it again.
$bad   = $ids[2];
$break = static function ( $document, $post_id ) use ( $bad ) {
	if ( (int) $post_id === $bad ) {
		throw new RuntimeException( 'Test: this memory cannot be read.' );
	}
	return $document;
};
add_filter( 'sm_taxonomy_document', $break, 10, 2 );
$job2 = $fixture->own_job( (int) $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => array_slice( $ids, 0, 6 ) ) )['job_id'] );
for ( $i = 0; $i < 4 && 'completed' !== $s->jobs()->find( $job2 )['status']; $i++ ) {
	$s->scheduler()->unschedule( $job2 );
	$s->runner()->step( $job2 );
}
$job = $s->jobs()->find( $job2 );
$check( 'one unreadable memory does not stop the job', 'completed' === $job['status'] && 5 === $job['done'] && 1 === $job['failed'] && isset( $job['failed_posts'][ $bad ] ), $job );
remove_filter( 'sm_taxonomy_document', $break, 10 );

$answer = $s->queue()->retry( $job2 );
$check( 'retry queues the memory that failed', $answer['ok'] && 1 === $answer['retrying'] && $s->scheduler()->is_waiting( $job2 ), $answer );
for ( $i = 0; $i < 4 && 'completed' !== $s->jobs()->find( $job2 )['status']; $i++ ) {
	$s->scheduler()->unschedule( $job2 );
	$s->runner()->step( $job2 );
}
$job = $s->jobs()->find( $job2 );
$check( 'after retry every memory is read', 'completed' === $job['status'] && 6 === $job['done'] && 0 === $job['failed'], $job );
$check( 'a completed job with nothing failed cannot be retried (conflict)', 'conflict' === $s->queue()->retry( $job2 )['errors'][0]['code'] );

// When memory after memory cannot be read, the job stops at fifty; Retry reads them again and goes on.
$sixty  = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' ORDER BY ID LIMIT 60" ) );
$broken = static function (): void {
	throw new RuntimeException( "Test: nothing can be read. It's \"broken\"." );
};
add_filter( 'sm_taxonomy_document', $broken, 10, 0 );
$job3 = $fixture->own_job( (int) $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => $sixty ) )['job_id'] );
for ( $i = 0; $i < 4 && 'failed' !== $s->jobs()->find( $job3 )['status']; $i++ ) {
	$s->scheduler()->unschedule( $job3 );
	$s->runner()->step( $job3 );
}
remove_filter( 'sm_taxonomy_document', $broken, 10 );
$job = $s->jobs()->find( $job3 );
$check( 'a job stops when fifty memories could not be read', 'failed' === $job['status'] && 50 === $job['failed'] && 0 === $job['done'] && ! $s->scheduler()->is_waiting( $job3 ), array( $job['status'], $job['failed'], $job['done'] ) );
$check( 'it says why, in plain letters', 0 === strpos( (string) $job['failed_posts'][0], '50 memories could not be read' ) && 'Test: nothing can be read. It s broken .' === $job['failed_posts'][ $sixty[0] ], $job['failed_posts'][0] ?? null );

$answer = $s->queue()->retry( $job3 );
for ( $i = 0; $i < 8 && 'completed' !== $s->jobs()->find( $job3 )['status']; $i++ ) {
	$s->scheduler()->unschedule( $job3 );
	$s->runner()->step( $job3 );
}
$job = $s->jobs()->find( $job3 );
$check( 'after retry the fifty are read and the job goes on to the end', $answer['ok'] && 50 === $answer['retrying'] && 'completed' === $job['status'] && 60 === $job['done'] && 0 === $job['failed'], array( $answer, $job['status'], $job['done'], $job['failed'] ) );
$fixture->forget_job( $job3 );

// The Processing Queue page keeps a job moving by asking for its next step itself (step_now).
// A number that is no memory, handed over by a person, is said to be one that could not be read.
$job4 = $fixture->own_job( (int) $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => array( $sixty[0], 99999999 ) ) )['job_id'] );
$s->scheduler()->unschedule( $job4 ); // So that only this check moves the job.
wp_set_current_user( (int) get_user_by( 'login', 'smtest_historian' )->ID );
$answer = $s->queue()->step_now( $job4 );
$check( 'a historian may not ask for a job\'s next step (not_allowed), and the job stands still', ! $answer['ok'] && 'not_allowed' === $answer['errors'][0]['code'] && 0 === $s->jobs()->find( $job4 )['done'], $answer );
wp_set_current_user( $admin );
$check( 'the next step of a job that is not there is refused (not_found)', 'not_found' === ( $s->queue()->step_now( 99999999 )['errors'][0]['code'] ?? '' ) );
$check( 'a paused job stands still when its next step is asked for', $s->queue()->pause( $job4 )['ok'] && $s->queue()->step_now( $job4 )['ok'] && 0 === $s->jobs()->find( $job4 )['done'] && $s->queue()->resume( $job4 )['ok'] );
$s->scheduler()->unschedule( $job4 );
for ( $i = 0; $i < 4 && JobStatus::is_working( $s->jobs()->find( $job4 )['status'] ); $i++ ) {
	$answer = $s->queue()->step_now( $job4 );
}
$job = $s->jobs()->find( $job4 );
$check( 'asking for the next step moves the job to its end, with nobody running the background queue', $answer['ok'] && 'completed' === $job['status'] && 1 === $job['done'], array( $job['status'], $job['done'], $job['failed'] ) );
$check( 'the number that is no memory is counted as one that could not be read, with the reason', 1 === $job['failed'] && 'There is no memory with this number that can be read.' === ( $job['failed_posts'][99999999] ?? '' ), $job['failed_posts'] );
$check( 'a finished job stays as it is when its next step is asked for', $s->queue()->step_now( $job4 )['ok'] && 'completed' === $s->jobs()->find( $job4 )['status'] );
$fixture->forget_job( $job4 );

// Two workers ask for the same step at the same moment: the page that keeps a job moving and
// the background queue. The second looked at the job before the first had finished its step,
// and gets the lock only afterwards. It must go on from where the first one stopped; if it
// went on from what it saw before, 25 memories would be read and counted twice
// ("2075 of 2050 read"). The other worker's whole step is run here at exactly that moment:
// after this worker's first look, just before it takes the lock.
$job5 = $fixture->own_job( (int) $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => $sixty ) )['job_id'] );
$s->scheduler()->unschedule( $job5 );
$between      = false;
$locks_table  = \ScoutingMemories\Taxonomy\Infrastructure\WordPress\Schema::table( 'locks' );
$other_worker = static function ( $sql ) use ( &$between, $s, $job5, $locks_table ) {
	if ( ! $between && false !== strpos( (string) $sql, 'INSERT IGNORE INTO ' . $locks_table ) && false !== strpos( (string) $sql, 'job:' . $job5 ) ) {
		$between = true;
		$s->runner()->step( $job5 );
		$s->scheduler()->unschedule( $job5 );
	}
	return $sql;
};
add_filter( 'query', $other_worker );
$s->runner()->step( $job5 );
remove_filter( 'query', $other_worker );
$s->scheduler()->unschedule( $job5 );
$job = $s->jobs()->find( $job5 );
$check( 'a worker that looked at the job before another finished its step goes on from where that one stopped', $between && 50 === $job['done'] && $sixty[49] === (int) $job['cursor_post_id'], array( $between, $job['done'], $job['cursor_post_id'], $sixty[49] ) );
for ( $i = 0; $i < 4 && JobStatus::is_working( $s->jobs()->find( $job5 )['status'] ); $i++ ) {
	$s->scheduler()->unschedule( $job5 );
	$s->runner()->step( $job5 );
}
$s->scheduler()->unschedule( $job5 );
$job = $s->jobs()->find( $job5 );
$check( 'so no memory is read twice: the job ends with 60 of 60 read', 'completed' === $job['status'] && 60 === $job['done'] && 60 === $job['total'] && 0 === $job['failed'], array( $job['status'], $job['done'], $job['total'], $job['failed'] ) );

$long = $api->enqueue_scan( array( 'mode' => 'posts', 'post_ids' => range( 1, 1001 ) ) );
$check( 'more than a thousand named memories are refused (invalid)', ! $long['ok'] && 'invalid' === $long['errors'][0]['code'], $long );

// A dry run's results can be read, and none of them can be approved or filed.
$report = $s->review()->queue( array( 'job_id' => $job2 ) );
$check( 'the dry run has a report', $report['ok'] && $report['total'] > 0, $report['total'] ?? null );
$first = (int) $report['items'][0]['result_id'];
$check( 'a dry run result cannot be approved (conflict)', 'conflict' === $s->review()->approve( $first )['errors'][0]['code'] );
$filed = $s->filing()->file_approved( array( $first ) );
$check( 'a dry run result cannot be filed', ! $filed['ok'], $filed );

$fixture->remove();
$after = SmtTestFixture::picture();
$check( 'end: the jobs this check made are removed', null === $s->jobs()->find( $job2 ) && null === $s->jobs()->find( $job5 ) && null === $s->jobs()->find( $job_c ) );
$check( 'end: no link and no subject was made, and everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
