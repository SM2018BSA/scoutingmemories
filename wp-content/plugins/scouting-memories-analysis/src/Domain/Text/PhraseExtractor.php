<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the phrases in runs of words and counts them.
 *
 * One job: every stretch of 1 to 4 words inside a run is a phrase, with these rules:
 *  - it does not begin or end with a stop word (it may hold one in the middle);
 *  - a single word is at least 3 letters long and is not a number;
 *  - a longer phrase holds at least one word that is not a number ("1937 jamboree" yes,
 *    "1937 1950" no).
 */
final class PhraseExtractor {

	public function __construct(
		private StopWords $stop_words,
		private int $max_words = 4,
		private int $min_word_length = 3
	) {}

	/**
	 * @param array<int,string[]> $runs Runs of words from the Normalizer.
	 * @return array<string,int> Phrase => how many times it occurs.
	 */
	public function count( array $runs ): array {
		$counts = array();
		foreach ( $runs as $words ) {
			$total = count( $words );
			for ( $start = 0; $start < $total; $start++ ) {
				$first = $words[ $start ];
				if ( $this->stop_words->blocks( $first ) ) {
					continue;
				}
				$phrase = '';
				$named  = false; // True once the phrase holds a word that is not a number.
				for ( $length = 1; $length <= $this->max_words && $start + $length <= $total; $length++ ) {
					$word   = $words[ $start + $length - 1 ];
					$phrase = 1 === $length ? $word : $phrase . ' ' . $word;
					$number = ctype_digit( $word );
					$named  = $named || ! $number;

					if ( $this->stop_words->blocks( $word ) ) {
						continue;
					}
					if ( 1 === $length && ( $number || mb_strlen( $word, 'UTF-8' ) < $this->min_word_length ) ) {
						continue;
					}
					if ( ! $named ) {
						continue;
					}
					$counts[ $phrase ] = ( $counts[ $phrase ] ?? 0 ) + 1;
				}
			}
		}
		return $counts;
	}

	/** How many words the runs hold. */
	public static function word_count( array $runs ): int {
		$total = 0;
		foreach ( $runs as $words ) {
			$total += count( $words );
		}
		return $total;
	}
}
