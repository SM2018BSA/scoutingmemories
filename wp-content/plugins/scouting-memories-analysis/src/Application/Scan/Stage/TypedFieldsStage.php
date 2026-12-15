<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Document\FilingFlags;
use ScoutingMemories\Analysis\Domain\Document\SubjectField;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\SubjectValueStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 1: reads what people typed.
 *
 * One job: for the next memories after the place marker, find the phrases of the title,
 * excerpt, description and Subject field, note the Subject values as typed, and note how
 * the memory is filed (its terms and decades, one row each). PDF text is left for its own
 * stage.
 */
final class TypedFieldsStage implements Stage {

	public function __construct(
		private MemoryReader $reader,
		private AnalyzerFactory $analyzers,
		private TermStore $terms,
		private DocumentStore $documents,
		private SubjectValueStore $subject_values,
		private FilingStore $filings
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$run_id   = (int) $run['id'];
		$asked    = $budget->items_left();
		$ids      = $this->reader->next_ids( (int) $run['cursor_post_id'], $asked );
		$analyzer = $this->analyzers->for_run( $run );
		$sources  = (array) $run['sources'];

		$bits = array();
		foreach ( $this->reader->taxonomies() as $taxonomy ) {
			$bits[ $taxonomy ] = Config::taxonomy_bit( $taxonomy );
		}
		$compared = array_merge( Config::place_kinds(), array_values( Config::year_taxonomies() ) );

		$cursor   = (int) $run['cursor_post_id'];
		$phrases  = array();
		$pairs    = array();
		$rows     = array();
		$subjects = array();
		$filings  = array();
		$decades  = Config::coverage()['max_decades'];
		$public   = 0;

		foreach ( $this->reader->read( $ids ) as $post_id => $record ) {
			$document = $record->document;
			$found    = $analyzer->typed( $document );

			foreach ( $found['phrases'] as $phrase => $pair ) {
				$phrases[ (string) $phrase ] = true;
				$pairs[]                     = array( (string) $phrase, $post_id, $pair[0], $pair[1] );
			}

			$has_subject = false;
			if ( in_array( 'subject', $sources, true ) ) {
				$seen = array();
				foreach ( $document->subject as $raw ) {
					$plain = SubjectField::plain( $raw );
					if ( '' === $plain || isset( $seen[ $plain ] ) ) {
						continue; // The same value twice in one memory counts once.
					}
					$seen[ $plain ]    = true;
					$has_subject       = true;
					$subjects[ $raw ] ??= array(
						'plain'    => $plain,
						'memories' => 0,
						'public'   => 0,
					);
					++$subjects[ $raw ]['memories'];
					$subjects[ $raw ]['public'] += $document->is_public ? 1 : 0;
				}
			}

			$with_terms = in_array( 'terms', $sources, true );
			$rows[]     = array(
				'post_id'       => $post_id,
				'content_hash'  => $document->content_hash(),
				'is_public'     => $document->is_public,
				'tokens'        => $found['words'],
				'has_subject'   => $has_subject,
				'coverage'      => $with_terms ? FilingFlags::coverage( $record->term_names, $bits ) : 0,
				'disagreements' => $with_terms ? FilingFlags::disagreements( $record->settings, $record->term_names, $compared ) : 0,
			);
			if ( $with_terms ) {
				$filings = array_merge( $filings, FilingRows::of( $post_id, $document->is_public, $record->filed, $document->years, $decades ) );
			}
			$public    += $document->is_public ? 1 : 0;
			$cursor     = $post_id;

			$budget->count_one();
			if ( $budget->is_spent() ) {
				break;
			}
		}

		if ( $rows ) {
			$this->terms->add( $run_id, array_keys( $phrases ), true );
			$term_ids = $this->terms->ids( $run_id, array_keys( $phrases ) );
			$listed   = array();
			foreach ( $pairs as $pair ) {
				if ( isset( $term_ids[ $pair[0] ] ) ) {
					$listed[] = array( $term_ids[ $pair[0] ], $pair[1], $pair[2], $pair[3] );
				}
			}
			$this->terms->list_against( $listed );
			$this->documents->add( $run_id, $rows );
			$this->subject_values->add( $run_id, $subjects );
			$this->filings->add( $run_id, $filings );
		}

		// Finished when the archive had fewer memories left than were asked for, and all of them were read.
		$finished = count( $ids ) < $asked && count( $rows ) === count( $ids );

		return new StageResult(
			$finished,
			array(
				'cursor_post_id'   => $finished ? 0 : $cursor,
				'documents'        => (int) $run['documents'] + count( $rows ),
				'public_documents' => (int) $run['public_documents'] + $public,
			)
		);
	}
}
