<?php
namespace ScoutingMemories\Taxonomy\Application\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How far the reading of a memory's PDFs has got.
 *
 * One job: answer that one question, for the memory a PDF belongs to. Whoever answers only
 * reads; this plugin never starts, stops or repeats the reading of a PDF.
 */
interface PdfReading {

	/**
	 * The memory the PDF queue recorded for a PDF, and each of that memory's PDFs in the queue.
	 *
	 * @param string $doc_key The PDF's key, as the "PDF text changed" signal names it.
	 * @return array{post_id:int,documents:array<string,array{total:int,read:int,failed:int,retry:int}>}|null
	 *         total is the PDF's page count (0 while it is not known yet), read the pages that
	 *         were read (with or without words), failed the pages the PDF queue itself gave
	 *         up on, retry the pages that failed for a reader and that the PDF queue will
	 *         still try once more. Null when the queue knows no memory for the PDF, or no
	 *         reader is there to ask.
	 */
	public function reading_of_memory_with( string $doc_key ): ?array;
}
