<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 3: reads PDF text.
 *
 * One job: for the next memories that have PDF text, find the phrases the PDF repeats (the
 * memory is about them) and the passing mentions of phrases that some memory names in a
 * typed field (counted, but not listed against the memory). One memory's PDF text is read
 * at a time. The PDF text itself is only read.
 */
final class PdfTextStage implements Stage {

	public function __construct(
		private MemoryReader $reader,
		private AnalyzerFactory $analyzers,
		private TermStore $terms,
		private DocumentStore $documents
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$run_id   = (int) $run['id'];
		$asked    = $budget->items_left();
		$ids      = $this->reader->next_ids( (int) $run['cursor_post_id'], $asked, true );
		$analyzer = $this->analyzers->for_run( $run );
		$known    = $ids ? $this->terms->typed_phrases( $run_id ) : array();
		$is_known = static fn( string $phrase ): bool => isset( $known[ $phrase ] );

		$cursor  = (int) $run['cursor_post_id'];
		$new     = array();
		$pairs   = array();
		$passing = array();
		$read    = 0;

		foreach ( $this->reader->read( $ids ) as $post_id => $record ) {
			$record   = $record->with_ocr_pages( $this->reader->ocr_pages( $post_id ) );
			$document = $record->document;
			$typed    = $analyzer->typed( $document );
			$found    = $analyzer->pdf( $document, $typed['phrases'], $is_known );

			foreach ( $found['about'] as $phrase => $pair ) {
				$phrase = (string) $phrase;
				if ( ! isset( $known[ $phrase ] ) ) {
					$new[ $phrase ] = true;
				}
				$pairs[] = array( $phrase, $post_id, $pair[0], $pair[1] );
			}
			foreach ( $found['passing'] as $phrase => $times ) {
				$phrase               = (string) $phrase;
				$passing[ $phrase ] ??= array( 0, 0, 0 );
				++$passing[ $phrase ][0];
				$passing[ $phrase ][1] += $document->is_public ? 1 : 0;
				$passing[ $phrase ][2] += $times;
			}

			if ( $document->has_ocr() ) {
				$this->documents->note_pdf_text( $run_id, $post_id, $found['words'], $document->content_hash() );
			}

			$cursor = $post_id;
			++$read;
			$budget->count_one();
			if ( $budget->is_spent() ) {
				break;
			}
		}

		if ( $read ) {
			$this->terms->add( $run_id, array_keys( $new ), false );
			$term_ids = $this->terms->ids( $run_id, array_values( array_unique( array_column( $pairs, 0 ) ) ) );
			$listed   = array();
			foreach ( $pairs as $pair ) {
				if ( isset( $term_ids[ $pair[0] ] ) ) {
					$listed[] = array( $term_ids[ $pair[0] ], $pair[1], $pair[2], $pair[3] );
				}
			}
			$this->terms->list_against( $listed );
			$this->terms->add_passing( $run_id, $passing );
		}

		$finished = count( $ids ) < $asked && $read === count( $ids );

		return new StageResult(
			$finished,
			array(
				'cursor_post_id' => $finished ? 0 : $cursor,
				'stage_cursor'   => (int) $run['stage_cursor'] + $read,
			)
		);
	}
}
