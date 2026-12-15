<?php
namespace ScoutingMemories\Taxonomy\Application\Pdf;

use ScoutingMemories\Taxonomy\Application\Queue\JobService;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\PdfTextJobs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A memory whose PDF text has just become complete.
 *
 * One job: when the site says a PDF's text changed, see whether every PDF of that PDF's
 * memory is now read to its last page, and if so queue that one memory for a real job, once.
 * "Once" means once for that state of the reading: the signal comes again for every page and
 * for every correction a reviewer makes, and none of those queues the memory a second time.
 * A page the PDF queue gave up on counts as finished, as it does for the PDF queue. A page
 * that failed for a reader does not: the PDF queue still tries it once more, and the memory
 * waits for that.
 * If a page that had failed is read later, the text is more complete than before, and the
 * memory is queued once more.
 *
 * The job is an ordinary real job for one memory: approved subjects and validated rules
 * only, and what it finds waits under Historian Review. This class reads the PDF queue's
 * state and never touches it: no PDF is read, opened, queued or delayed because of it.
 */
final class CompletedPdfText {

	public function __construct(
		private PdfReading $reading,
		private PdfTextJobs $remembered,
		private JobService $queue
	) {}

	/**
	 * @param mixed $doc_key The PDF's key from the signal.
	 * @return string What was done, for the checks: 'queued', or why nothing was queued.
	 */
	public function on_text_changed( $doc_key ): string {
		if ( ! is_string( $doc_key ) || ! preg_match( '/^[a-f0-9]{32}$/', $doc_key ) ) {
			return 'not a PDF key';
		}
		try {
			return $this->queue_when_complete( $doc_key );
		} catch ( \Throwable $problem ) {
			// The reading of PDFs must never suffer from this plugin: say nothing and go on.
			return 'stopped: ' . $problem->getMessage();
		}
	}

	private function queue_when_complete( string $doc_key ): string {
		$state = $this->reading->reading_of_memory_with( $doc_key );
		if ( ! $state || $state['post_id'] < 1 || ! isset( $state['documents'][ $doc_key ] ) ) {
			return 'the PDF queue knows no memory for this PDF';
		}
		$parts = array();
		foreach ( $state['documents'] as $key => $pdf ) {
			if ( (int) ( $pdf['retry'] ?? 0 ) > 0 ) {
				return 'a page that failed for a reader is still to be tried once more';
			}
			if ( $pdf['total'] < 1 || $pdf['read'] + $pdf['failed'] < $pdf['total'] || $pdf['read'] < 1 ) {
				return 'not every page is read yet';
			}
			$parts[] = $key . ':' . $pdf['total'] . ':' . $pdf['read'];
		}
		sort( $parts );
		$signature = sha1( implode( '|', $parts ) );
		$post_id   = $state['post_id'];

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || ! in_array( $post->post_status, Config::memory_statuses(), true ) ) {
			return 'the PDF belongs to something that is not a memory';
		}
		if ( $this->remembered->signature( $post_id ) === $signature ) {
			return 'already queued for this text';
		}

		// Claim first, so two signals arriving together cannot both queue the memory.
		$before = $this->remembered->get( $post_id );
		$this->remembered->remember( $post_id, $signature, 0 );
		$answer = $this->queue->enqueue_one_unasked( $post_id );
		if ( empty( $answer['ok'] ) ) {
			// Nothing was queued (no validated rule yet, or the queue cannot run): forget the
			// claim, so a later signal or a person's own job is not held back by it.
			$before ? $this->remembered->remember( $post_id, $before['signature'], $before['job_id'] ) : $this->remembered->forget( $post_id );
			return 'not queued: ' . (string) ( $answer['errors'][0]['message'] ?? 'the queue refused' );
		}
		$this->remembered->remember( $post_id, $signature, (int) $answer['job_id'] );
		return 'queued';
	}
}
