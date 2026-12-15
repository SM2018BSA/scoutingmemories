<?php
/**
 * The part "pdf" of tests/integration/forms.php: a memory is queued once when its PDF text
 * is complete (roadmap step F3). It is not run by itself: forms.php hands it $s, $check, $as,
 * $links, $wpdb and $memory (a test memory made through the form).
 *
 * It needs the part "start" to have been run, and it is meant for a memory that was sent with
 * no subject ticked. For a memory with subjects ticked it expects nothing new for those
 * subjects, and says which case it is in.
 *
 * The question "how far are this memory's PDFs read?" is answered twice here. First by a
 * stand-in, to walk through every case quickly. Then for real: the test site's PDF queue is
 * empty, so (with leave given for the test site only) three test rows for one test PDF are
 * written into the PDF queue's own two tables, the PDF plugin's real signal is fired, and
 * this plugin's real reader and real listener do the rest. Those rows are removed again and
 * both tables are checked to be empty. The rows are kept as "done" or "failed", never
 * "queued" or "working", so the PDF queue's own background work never takes them up.
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Application\Pdf\CompletedPdfText;
use ScoutingMemories\Taxonomy\Application\Pdf\PdfReading;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PdfTextAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\PdfTextJobs;

$jobs_table = $wpdb->prefix . 'smt_jobs';
$jobs       = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$jobs_table}" );
$newest     = static fn(): array => (array) $s->jobs()->find( (int) $wpdb->get_var( "SELECT MAX(id) FROM {$jobs_table}" ) );
$pdf_tables = static function () use ( $wpdb ): array {
	return array(
		(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}scouting_pdf_ocr" ),
		(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}scouting_pdf_ocr_docs" ),
		(string) $wpdb->get_var( "SELECT MAX(finished_at) FROM {$wpdb->prefix}scouting_pdf_ocr" ),
		wp_next_scheduled( 'scouting_pdf_ocr_tick' ),
	);
};
$run        = static function ( int $job_id ) use ( $s ): array {
	for ( $i = 0; $i < 8 && in_array( $s->jobs()->find( $job_id )['status'], \ScoutingMemories\Taxonomy\Domain\Job\JobStatus::WORKING, true ); $i++ ) {
		$s->scheduler()->unschedule( $job_id );
		$s->runner()->step( $job_id );
	}
	return (array) $s->jobs()->find( $job_id );
};
$a = str_repeat( 'a', 32 ); // Two made-up PDF keys.
$b = str_repeat( 'b', 32 );

$check( "memory {$memory} is test data made through the form", (bool) get_post_meta( $memory, '_sm_test_data', true ) && 'post' === get_post_type( $memory ) );
// What the job may find depends on what was ticked in the form: a subject a contributor chose is decided, and is not suggested again.
$chosen = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT e.entry_key FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.post_id = %d AND r.job_id = 0", $memory ) );
echo $chosen
	? "NOTE  Memory {$memory} was sent with subjects ticked in the form (" . implode( ', ', $chosen ) . "). So this part expects that the job does not suggest them again. To see a suggestion wait for a historian, run it on a memory sent with no subject ticked.\n"
	: "NOTE  Memory {$memory} was sent with no subject ticked, as this part needs: what the job finds must wait for a historian.\n";
$pdf_before   = $pdf_tables();
$links_before = $links();
$modified     = $wpdb->get_row( $wpdb->prepare( "SELECT post_modified_gmt, post_content, post_title FROM {$wpdb->posts} WHERE ID = %d", $memory ), ARRAY_A );
$meta_before  = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $memory ), ARRAY_A );

// ---- The real reader, and the real signal.
$as( '' ); // The signal comes from the PDF queue's own background work: nobody is signed in.
$real = $s->pdf_text();
$wpdb->last_error = '';
$check( 'the real reader\'s question (which tells a reader\'s failed page from one the queue gave up on) runs on the PDF queue\'s two tables without an error, and finds no PDF queued for the memory', array() === $real->reading_of_memory( $memory ) && null === $real->reading_of_memory_with( $a ) && '' === $wpdb->last_error, $wpdb->last_error );
$count = $jobs();
do_action( PdfTextAdapter::TEXT_CHANGED, $a );
do_action( PdfTextAdapter::TEXT_CHANGED, 'not a key' );
$check( 'the plugin listens to the signal, after the PDF plugin itself (priority 20)', isset( $GLOBALS['wp_filter'][ PdfTextAdapter::TEXT_CHANGED ]->callbacks[20] ) );
$check( 'the real signal for a PDF the queue does not know, and something that is not a key, queue nothing', $count === $jobs() );
$check( 'nonsense in place of a key does no harm', 'not a PDF key' === $s->completed_pdf_text()->on_text_changed( array( 'nonsense' ) ) && 'not a PDF key' === $s->completed_pdf_text()->on_text_changed( null ) && $count === $jobs() );

// ---- A stand-in says how far the memory's PDFs are read.
$stand = new class() implements PdfReading {
	/** @var array<string,mixed>|null */
	public ?array $state = null;
	public bool $broken  = false;
	public function reading_of_memory_with( string $doc_key ): ?array {
		if ( $this->broken ) {
			throw new RuntimeException( 'the reader broke' );
		}
		return $this->state;
	}
};
$signal = new CompletedPdfText( $stand, new PdfTextJobs(), $s->queue() );
$pdfs   = static fn( array $documents ): array => array(
	'post_id'   => $memory,
	'documents' => $documents,
);

$check( 'a PDF the queue knows no memory for queues nothing', 0 === strpos( $signal->on_text_changed( $a ), 'the PDF queue knows no memory' ) && $count === $jobs() );
$stand->state = $pdfs( array( $a => array( 'total' => 0, 'read' => 1, 'failed' => 0, 'retry' => 0 ) ) );
$check( 'while the page count is not known, nothing is queued', 'not every page is read yet' === $signal->on_text_changed( $a ) && $count === $jobs() );
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 2, 'failed' => 0, 'retry' => 0 ) ) );
$check( 'two of three pages read: nothing is queued', 'not every page is read yet' === $signal->on_text_changed( $a ) && $count === $jobs() );

// A failed page is one of two things. The PDF queue does not close a PDF over a page that
// failed for a reader: it takes that page over once more. Only a page it gave up on itself is finished.
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 2, 'failed' => 0, 'retry' => 1 ) ) );
$check( 'two pages read and the third failed for a reader, which the PDF queue will try once more: nothing is queued', 'a page that failed for a reader is still to be tried once more' === $signal->on_text_changed( $a ) && $count === $jobs() && null === ( new PdfTextJobs() )->get( $memory ) );
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 1 ) ) );
$check( 'even with every page counted, a reader\'s failed page among them holds the memory back', 'a page that failed for a reader is still to be tried once more' === $signal->on_text_changed( $a ) && $count === $jobs() );

$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ) ) );
$said         = $signal->on_text_changed( $a );
$job          = $newest();
$check( 'the last page is read: the memory is queued', 'queued' === $said && $count + 1 === $jobs(), $said );
$check( 'the job is a real job for that one memory, started by nobody', 'posts' === $job['mode'] && false === $job['dry_run'] && array( $memory ) === $job['scope']['post_ids'] && 0 === (int) $job['created_by'] && 1 === (int) $job['total'], $job );
$check( 'Action Scheduler holds the job\'s first step', $s->scheduler()->is_waiting( (int) $job['job_id'] ) );
$check( 'the signal again (another page, or a reviewer\'s correction): not queued a second time', 'already queued for this text' === $signal->on_text_changed( $a ) && 'already queued for this text' === $signal->on_text_changed( $a ) && $count + 1 === $jobs() );

$done  = $run( (int) $job['job_id'] );
$found = $wpdb->get_results( $wpdb->prepare( "SELECT e.entry_key, r.review_status, r.batch_id FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d ORDER BY r.id", $job['job_id'] ), ARRAY_A );
$found_keys = array_column( $found, 'entry_key' );
$waiting    = ! $found || ( array( 'pending' ) === array_values( array_unique( array_column( $found, 'review_status' ) ) ) && array( '' ) === array_values( array_unique( array_column( $found, 'batch_id' ) ) ) );
if ( ! $chosen ) {
	$check( 'the job ran and waits for a historian', 'awaiting_review' === $done['status'] && 1 === (int) $done['done'], $done );
	$check( 'what it found waits under Historian Review: pending, nothing filed', $found && $waiting && in_array( 'national-jamboree-1937', $found_keys, true ), $found );
} else {
	$check( 'the job ran, and no subject that was chosen in the form is suggested a second time', 1 === (int) $done['done'] && array() === array_intersect( $found_keys, $chosen ), array( $done['status'], $found_keys ) );
	$check( 'it waits for a historian only for a subject that was not chosen (pending, nothing filed), and is complete when there is none', ( $found ? 'awaiting_review' : 'completed' ) === $done['status'] && $waiting, array( $done['status'], $found ) );
}
$check( 'no link was made', $links_before === $links() );
$check( 'after the job, the same signal still queues nothing', 'already queued for this text' === $signal->on_text_changed( $a ) && $count + 1 === $jobs() );

// ---- A second PDF on the same memory.
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ), $b => array( 'total' => 5, 'read' => 1, 'failed' => 0, 'retry' => 0 ) ) );
$check( 'a second PDF that is still being read: the memory waits until both are complete', 'not every page is read yet' === $signal->on_text_changed( $b ) && 'not every page is read yet' === $signal->on_text_changed( $a ) && $count + 1 === $jobs() );
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ), $b => array( 'total' => 5, 'read' => 4, 'failed' => 0, 'retry' => 1 ) ) );
$check( 'the second PDF has four pages read and one that failed for a reader: the memory still waits', 'a page that failed for a reader is still to be tried once more' === $signal->on_text_changed( $b ) && $count + 1 === $jobs() );
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ), $b => array( 'total' => 5, 'read' => 4, 'failed' => 1, 'retry' => 0 ) ) );
$check( 'the same page given up on by the PDF queue itself: the second PDF is finished, and the memory is queued once more', 'queued' === $signal->on_text_changed( $b ) && 'already queued for this text' === $signal->on_text_changed( $b ) && $count + 2 === $jobs() );
$check( 'a signal for a PDF that is not one of the memory\'s PDFs queues nothing', 0 === strpos( $signal->on_text_changed( str_repeat( 'c', 32 ) ), 'the PDF queue knows no memory' ) && $count + 2 === $jobs() );
$run( (int) $newest()['job_id'] );
$stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ), $b => array( 'total' => 5, 'read' => 5, 'failed' => 0, 'retry' => 0 ) ) );
$check( 'the page that had failed is read later: the text is more complete, so the memory is queued once more', 'queued' === $signal->on_text_changed( $b ) && 'already queued for this text' === $signal->on_text_changed( $a ) && $count + 3 === $jobs() );
$check( 'while that job is still waiting to run, a further change of the text starts no second job for the same memory', 0 === strpos( ( static function () use ( $stand, $signal, $pdfs, $a, $b ) { $stand->state = $pdfs( array( $a => array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ), $b => array( 'total' => 6, 'read' => 6, 'failed' => 0, 'retry' => 0 ) ) ); return $signal->on_text_changed( $b ); } )(), 'not queued: Job ' ) && $count + 3 === $jobs() );
$run( (int) $newest()['job_id'] );

// ---- What is not a memory, and a reader that breaks.
$page         = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' ORDER BY ID LIMIT 1" );
$stand->state = array( 'post_id' => $page, 'documents' => array( $a => array( 'total' => 1, 'read' => 1, 'failed' => 0, 'retry' => 0 ) ) );
$check( 'a PDF on a page that is not a memory queues nothing', 'the PDF belongs to something that is not a memory' === $signal->on_text_changed( $a ) && $count + 3 === $jobs() );
$stand->broken = true;
$check( 'if the reader breaks, the signal goes on undisturbed and nothing is queued', 0 === strpos( $signal->on_text_changed( $a ), 'stopped: ' ) && $count + 3 === $jobs() );

// ---- The same with real rows in the PDF queue's two tables, the real signal, the real reader and the real listener.
$as( '' );
$pages_table = (string) \Scouting_PDF_OCR::table();
$docs_table  = (string) \Scouting_PDF_OCR::docs_table();
$rows_now    = static fn(): array => array( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages_table}" ), (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$docs_table}" ) );
$real_key    = md5( 'smt test click pdf, please ignore' );
$real_url    = 'https://storage.example.invalid/smt-test-click-please-ignore.pdf';
$stamp       = current_time( 'mysql' );
if ( array( 0, 0 ) !== $rows_now() ) {
	$check( 'the PDF queue\'s two tables are empty, so test rows can be written and removed without touching a real row', false, $rows_now() );
} else {
	// One page row: written, or changed, the way the PDF queue leaves it.
	$page_row = static function ( int $page, string $status, string $source ) use ( $wpdb, $pages_table, $real_key, $real_url, $stamp ): bool {
		$row = array(
			'status'      => $status,
			'source'      => $source,
			'text'        => 'done' === $status ? 'SMT test page ' . $page . ', please ignore.' : null,
			'finished_at' => $stamp,
		);
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$pages_table} WHERE doc_key = %s AND page = %d", $real_key, $page ) ) ) {
			return false !== $wpdb->update( $pages_table, $row, array( 'doc_key' => $real_key, 'page' => $page ) );
		}
		return 1 === $wpdb->insert( $pages_table, $row + array( 'doc_key' => $real_key, 'page' => $page, 'pdf_url' => $real_url, 'asks' => 0, 'requested_at' => $stamp ) );
	};
	$fire     = static function () use ( $real_key ): void {
		do_action( PdfTextAdapter::TEXT_CHANGED, $real_key ); // The PDF plugin's own signal, with every listener it has.
	};
	$kept_now = static fn(): ?array => ( new PdfTextJobs() )->get( $memory );
	$before   = $jobs();
	$kept_was = $kept_now();
	try {
		$wpdb->last_error = '';
		$made = 1 === $wpdb->insert( $docs_table, array( 'doc_key' => $real_key, 'pdf_url' => $real_url, 'post_id' => $memory, 'label' => 'SMT test PDF, please ignore', 'total_pages' => 3, 'pages_done' => 2, 'status' => 'done', 'source' => 'bulk', 'enqueued_at' => $stamp, 'started_at' => $stamp, 'finished_at' => $stamp ) )
			&& $page_row( 1, 'done', 'bulk' ) && $page_row( 2, 'done', 'bulk' );
		$check( 'test rows are written: one PDF of three pages for the test memory, two pages read', $made && array( 2, 1 ) === $rows_now() && '' === $wpdb->last_error, array( $rows_now(), $wpdb->last_error ) );
		$check( 'the real reader finds the memory by the PDF\'s key and counts: 3 pages, 2 read, none failed', array( 'post_id' => $memory, 'documents' => array( $real_key => array( 'total' => 3, 'read' => 2, 'failed' => 0, 'retry' => 0 ) ) ) === $real->reading_of_memory_with( $real_key ), $real->reading_of_memory_with( $real_key ) );

		$fire();
		$check( 'real signal, two of three pages read: nothing is queued', $before === $jobs() && $kept_was === $kept_now() && 'not every page is read yet' === $s->completed_pdf_text()->on_text_changed( $real_key ), $s->completed_pdf_text()->on_text_changed( $real_key ) );

		$page_row( 3, 'failed', 'reader' );
		$fire();
		$check( 'real signal, the third page failed for a reader (the PDF queue will try it once more): the reader counts it apart, and nothing is queued', array( 'total' => 3, 'read' => 2, 'failed' => 0, 'retry' => 1 ) === $real->reading_of_memory( $memory )[ $real_key ] && $before === $jobs() && $kept_was === $kept_now() && 'a page that failed for a reader is still to be tried once more' === $s->completed_pdf_text()->on_text_changed( $real_key ), array( $real->reading_of_memory( $memory ), $s->completed_pdf_text()->on_text_changed( $real_key ) ) );

		$page_row( 3, 'failed', 'bulk' );
		$fire();
		$real_job = $newest();
		$check( 'real signal, the PDF queue gave up on the third page: the PDF is finished, and the memory is queued by the real listener', array( 'total' => 3, 'read' => 2, 'failed' => 1, 'retry' => 0 ) === $real->reading_of_memory( $memory )[ $real_key ] && $before + 1 === $jobs() && 'posts' === $real_job['mode'] && false === $real_job['dry_run'] && array( $memory ) === $real_job['scope']['post_ids'] && 0 === (int) $real_job['created_by'], array( $real->reading_of_memory( $memory ), $jobs() - $before, $real_job ) );
		$check( 'the plugin remembers that job for the memory', (int) $real_job['job_id'] === (int) ( $kept_now()['job_id'] ?? 0 ) );
		$fire();
		$fire();
		$check( 'the same real signal twice more: not queued again', $before + 1 === $jobs() && 'already queued for this text' === $s->completed_pdf_text()->on_text_changed( $real_key ) );
		$real_done = $run( (int) $real_job['job_id'] );
		$check( 'that job ran to its end, and no link was made', 1 === (int) $real_done['done'] && in_array( $real_done['status'], array( 'awaiting_review', 'completed' ), true ) && $links_before === $links(), $real_done );

		$page_row( 3, 'done', 'reader' );
		$fire();
		$check( 'real signal, the third page is read after all: the text is more complete, so the memory is queued once more, and only once', array( 'total' => 3, 'read' => 3, 'failed' => 0, 'retry' => 0 ) === $real->reading_of_memory( $memory )[ $real_key ] && $before + 2 === $jobs() && 'already queued for this text' === $s->completed_pdf_text()->on_text_changed( $real_key ), array( $real->reading_of_memory( $memory ), $jobs() - $before ) );
		$run( (int) $newest()['job_id'] );
	} finally {
		// The test rows go, whatever happened above. Only rows of the made-up test PDF are named.
		$wpdb->delete( $pages_table, array( 'doc_key' => $real_key ) );
		$wpdb->delete( $docs_table, array( 'doc_key' => $real_key ) );
	}
	$check( 'the test rows are removed: both tables of the PDF queue are empty again', array( 0, 0 ) === $rows_now(), $rows_now() );
	$fire();
	$check( 'with the rows gone, the real signal for that PDF queues nothing', $before + 2 === $jobs() );
}

// ---- Nothing but this plugin's own tables changed.
$check( 'the PDF queue was not touched: its two tables and its timer are as before', $pdf_before === $pdf_tables(), array( $pdf_before, $pdf_tables() ) );
$check( 'the memory itself is as before: title, text, modified time and every setting', $modified === $wpdb->get_row( $wpdb->prepare( "SELECT post_modified_gmt, post_content, post_title FROM {$wpdb->posts} WHERE ID = %d", $memory ), ARRAY_A ) && $meta_before === $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $memory ), ARRAY_A ) );
$kept = ( new PdfTextJobs() )->get( $memory );
$check( 'the plugin remembers, in its own table, which text the memory was last queued for', $kept && 40 === strlen( $kept['signature'] ) && (int) $newest()['job_id'] === $kept['job_id'], $kept );
