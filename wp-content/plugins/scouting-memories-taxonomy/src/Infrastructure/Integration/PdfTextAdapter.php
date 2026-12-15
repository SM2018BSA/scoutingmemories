<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\Integration;

use ScoutingMemories\Taxonomy\Application\Pdf\PdfReading;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The text read from a memory's PDFs.
 *
 * One job: hand over that text page by page, through a reader the site already has. How
 * the text is laid out inside its post meta is known only to those readers, never copied
 * here: Scouting PDF Embedder's when that plugin is on (it also gives each PDF's key),
 * otherwise Scouting Memories Core's. With neither on, there is simply no PDF text. It only
 * reads; no PDF is opened and nothing is written.
 *
 * It also answers how far the background reading of a memory's PDFs has got, from the PDF
 * queue's own two tables, which it only ever reads.
 */
final class PdfTextAdapter implements PdfReading {

	/** Scouting PDF Embedder's signal that a page of a PDF was read or corrected. It passes the PDF's key. */
	public const TEXT_CHANGED = 'scouting_pdf_document_text_changed';

	/** The class that owns the PDF queue's tables and names them. */
	private const QUEUE = '\\Scouting_PDF_OCR';

	/** The most PDFs of one memory that are looked at. */
	private const MOST_PDFS = 50;

	/** The post meta the PDF text is kept under. Only ever read, and here only to ask "does this memory have any?". */
	public const STORED_UNDER = '_scouting_pdf_text';

	private const EMBEDDER ='\\Scouting_PDF_Document_Text';
	private const CORE     = '\\ScoutingMemories\\Core\\Search\\PdfText';

	/** Which reader is in use, for the Diagnostics screen: 'pdf-embedder', 'core' or ''. */
	public function reader(): string {
		if ( is_callable( array( self::EMBEDDER, 'documents' ) ) ) {
			return 'pdf-embedder';
		}
		return class_exists( self::CORE ) && method_exists( self::CORE, 'documents' ) ? 'core' : '';
	}

	/**
	 * The memory the PDF queue recorded for a PDF, and how far each of that memory's PDFs is read.
	 *
	 * The pages are counted from the page rows themselves, the way the PDF queue does when it
	 * closes a PDF: its own counters are brought up to date only after the signal has gone out,
	 * so at the moment of the last page's signal they are still one page behind.
	 *
	 * A failed page is one of two things, told apart as the PDF queue tells them apart when it
	 * closes a PDF: a page that failed for a reader (source "reader") is taken over by the queue
	 * once more, so it is not finished yet; a failed page of any other source was given up on.
	 */
	public function reading_of_memory_with( string $doc_key ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $doc_key ) || ! is_callable( array( self::QUEUE, 'document_source' ) ) ) {
			return null;
		}
		$post_id = (int) ( call_user_func( array( self::QUEUE, 'document_source' ), $doc_key )['post_id'] ?? 0 );
		return $post_id > 0 ? array(
			'post_id'   => $post_id,
			'documents' => $this->reading_of_memory( $post_id ),
		) : null;
	}

	/** @return array<string,array{total:int,read:int,failed:int,retry:int}> Each PDF the queue holds for a memory, by its key. */
	public function reading_of_memory( int $post_id ): array {
		global $wpdb;
		if ( $post_id < 1 || ! is_callable( array( self::QUEUE, 'table' ) ) || ! is_callable( array( self::QUEUE, 'docs_table' ) ) ) {
			return array();
		}
		$pages = (string) call_user_func( array( self::QUEUE, 'table' ) );
		$docs  = (string) call_user_func( array( self::QUEUE, 'docs_table' ) );
		if ( ! preg_match( '/^\w+$/', $pages ) || ! preg_match( '/^\w+$/', $docs ) ) {
			return array();
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- two table names, checked just above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT d.doc_key, d.total_pages,
					( SELECT COUNT(*) FROM {$pages} p WHERE p.doc_key = d.doc_key AND p.status IN ('done','empty') AND ( d.total_pages = 0 OR p.page <= d.total_pages ) ) read_pages,
					( SELECT COUNT(*) FROM {$pages} p WHERE p.doc_key = d.doc_key AND p.status = 'failed' AND COALESCE( p.source, '' ) <> 'reader' AND ( d.total_pages = 0 OR p.page <= d.total_pages ) ) failed_pages,
					( SELECT COUNT(*) FROM {$pages} p WHERE p.doc_key = d.doc_key AND p.status = 'failed' AND p.source = 'reader' AND ( d.total_pages = 0 OR p.page <= d.total_pages ) ) retry_pages
				FROM {$docs} d WHERE d.post_id = %d ORDER BY d.id LIMIT %d",
				$post_id,
				self::MOST_PDFS
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['doc_key'] ] = array(
				'total'  => (int) $row['total_pages'],
				'read'   => (int) $row['read_pages'],
				'failed' => (int) $row['failed_pages'],
				'retry'  => (int) $row['retry_pages'],
			);
		}
		return $out;
	}

	/**
	 * The read pages of each of a memory's PDFs, in stored order.
	 *
	 * @return array<int,array{doc_key:string,pages:array<int,string>}> Pages: page number (from 1) => text.
	 */
	public function documents( int $post_id ): array {
		$out = array();
		switch ( $this->reader() ) {
			case 'pdf-embedder':
				foreach ( (array) call_user_func( array( self::EMBEDDER, 'documents' ), $post_id ) as $doc_key => $pages ) {
					$out[] = array(
						'doc_key' => (string) $doc_key,
						'pages'   => (array) $pages,
					);
				}
				break;

			case 'core':
				$class = self::CORE;
				foreach ( (array) ( new $class() )->documents( $post_id ) as $pages ) {
					$out[] = array(
						'doc_key' => '',
						'pages'   => (array) $pages,
					);
				}
				break;
		}
		return $out;
	}
}
