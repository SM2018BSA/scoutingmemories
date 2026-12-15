<?php
namespace ScoutingMemories\Analysis\Application\Scan;

use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Domain\Text\PhraseExtractor;
use ScoutingMemories\Analysis\Domain\Text\StopWords;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes the phrase finder for a scan.
 *
 * One job: build a DocumentAnalyzer from the numbers and sources kept with the scan, so
 * that every step of one scan counts in exactly the same way.
 */
final class AnalyzerFactory {

	/** @param string[] $stop_words */
	public function __construct( private array $stop_words ) {}

	/** @param array<string,mixed> $run The scan's row. */
	public function for_run( array $run ): DocumentAnalyzer {
		$settings = (array) $run['settings'];
		return new DocumentAnalyzer(
			self::normalizer( $settings ),
			new PhraseExtractor(
				new StopWords( $this->stop_words ),
				(int) ( $settings['max_words'] ?? 4 ),
				(int) ( $settings['min_word_length'] ?? 3 )
			),
			array_map( 'strval', (array) $run['sources'] ),
			(int) ( $settings['ocr_min_repeats'] ?? 3 ),
			(int) ( $settings['ocr_max_phrases_per_memory'] ?? 1000 )
		);
	}

	/** @param array<string,mixed> $settings */
	public static function normalizer( array $settings = array() ): Normalizer {
		return new Normalizer( (int) ( $settings['max_word_length'] ?? 30 ) );
	}
}
