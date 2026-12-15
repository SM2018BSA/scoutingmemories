<?php
namespace ScoutingMemories\Analysis\Application\Scan;

use ScoutingMemories\Analysis\Domain\Document\Document;
use ScoutingMemories\Analysis\Domain\Document\SubjectField;
use ScoutingMemories\Analysis\Domain\Text\FieldFlags;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Domain\Text\PhraseExtractor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the phrases of one memory.
 *
 * One job: turn a document into "phrase => how often, and in which fields". Two questions
 * are answered, one per reading stage of a scan:
 *
 *  - typed(): the fields a person typed (title, excerpt, description, Subject field).
 *    Every phrase counts.
 *  - pdf(): the PDF text. A phrase counts as something the memory is ABOUT when the PDF
 *    holds it often enough (3 times unless Settings say otherwise). A phrase that some
 *    memory names in a typed field, but this PDF holds only once or twice, is a passing
 *    mention: it is counted, but not listed against the memory.
 *
 * Which sources are read follows the filter "sm_analysis_sources".
 */
final class DocumentAnalyzer {

	/**
	 * @param string[] $sources Any of: title, content, excerpt, subject, ocr.
	 */
	public function __construct(
		private Normalizer $normalizer,
		private PhraseExtractor $extractor,
		private array $sources,
		private int $ocr_min_repeats = 3,
		private int $ocr_max_phrases = 1000
	) {}

	/**
	 * @return array{phrases:array<string,array{0:int,1:int}>,words:int} Phrase => [times, field flags]; and how many words were read.
	 */
	public function typed( Document $document ): array {
		$phrases = array();
		$words   = 0;

		$fields = array(
			'title'   => array( FieldFlags::TITLE, array( $document->title ) ),
			'excerpt' => array( FieldFlags::EXCERPT, array( $document->excerpt ) ),
			'content' => array( FieldFlags::CONTENT, array( $document->content ) ),
			// Each Subject value is its own run of words: a phrase never crosses a semicolon.
			'subject' => array( FieldFlags::SUBJECT, array_map( array( SubjectField::class, 'plain' ), $document->subject ) ),
		);

		foreach ( $fields as $source => list( $flag, $texts ) ) {
			if ( ! in_array( $source, $this->sources, true ) ) {
				continue;
			}
			foreach ( $texts as $text ) {
				$runs   = $this->normalizer->runs( (string) $text );
				$words += PhraseExtractor::word_count( $runs );
				foreach ( $this->extractor->count( $runs ) as $phrase => $times ) {
					$phrases[ $phrase ] = array(
						( $phrases[ $phrase ][0] ?? 0 ) + $times,
						( $phrases[ $phrase ][1] ?? 0 ) | $flag,
					);
				}
			}
		}

		return array(
			'phrases' => $phrases,
			'words'   => $words,
		);
	}

	/**
	 * @param array<string,array{0:int,1:int}> $typed_here   This memory's own typed phrases (from typed()).
	 * @param callable(string):bool            $known_typed  True when some memory names the phrase in a typed field, or it is an approved subject.
	 * @return array{about:array<string,array{0:int,1:int}>,passing:array<string,int>,words:int}
	 *         "about": phrase => [times, flags] to list against the memory. "passing": phrase => times, counted but not listed.
	 */
	public function pdf( Document $document, array $typed_here, callable $known_typed ): array {
		$counts = array();
		$words  = 0;

		if ( in_array( 'ocr', $this->sources, true ) ) {
			foreach ( (array) $document->ocr_pages as $page ) {
				$runs   = $this->normalizer->runs( (string) ( $page['text'] ?? '' ) );
				$words += PhraseExtractor::word_count( $runs );
				foreach ( $this->extractor->count( $runs ) as $phrase => $times ) {
					$counts[ $phrase ] = ( $counts[ $phrase ] ?? 0 ) + $times;
				}
			}
		}

		$repeated = array();
		$about    = array();
		$passing  = array();

		foreach ( $counts as $phrase => $times ) {
			$phrase = (string) $phrase;
			if ( isset( $typed_here[ $phrase ] ) ) {
				// Already listed against this memory from a typed field: note that the PDF holds it too.
				$about[ $phrase ] = array( $times, FieldFlags::OCR | ( $times >= $this->ocr_min_repeats ? FieldFlags::OCR_REPEATED : 0 ) );
			} elseif ( $times >= $this->ocr_min_repeats ) {
				$repeated[ $phrase ] = $times;
			} elseif ( $known_typed( $phrase ) ) {
				$passing[ $phrase ] = $times;
			}
		}

		// Keep the most repeated; among equals the longer phrase, then A to Z, so the same
		// PDF always gives the same answer.
		if ( count( $repeated ) > $this->ocr_max_phrases ) {
			$names = array_keys( $repeated );
			usort(
				$names,
				static function ( $a, $b ) use ( $repeated ): int {
					return array( $repeated[ $b ], substr_count( (string) $b, ' ' ), (string) $a ) <=> array( $repeated[ $a ], substr_count( (string) $a, ' ' ), (string) $b );
				}
			);
			foreach ( array_slice( $names, $this->ocr_max_phrases ) as $phrase ) {
				$phrase = (string) $phrase;
				if ( $known_typed( $phrase ) ) {
					$passing[ $phrase ] = $repeated[ $phrase ];
				}
				unset( $repeated[ $phrase ] );
			}
		}

		foreach ( $repeated as $phrase => $times ) {
			$about[ (string) $phrase ] = array( $times, FieldFlags::OCR | FieldFlags::OCR_REPEATED );
		}

		return array(
			'about'   => $about,
			'passing' => $passing,
			'words'   => $words,
		);
	}
}
