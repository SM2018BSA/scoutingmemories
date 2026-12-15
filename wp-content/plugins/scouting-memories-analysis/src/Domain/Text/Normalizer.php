<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a piece of text into runs of plain words.
 *
 * One job: clean a COPY of the text (the original is never changed) and cut it into runs.
 * A run is the words between two breaks; a phrase never crosses a break. Breaks are
 * punctuation (. , ; : ! ? brackets, quotes, slashes, long dashes), an empty line, and a
 * "word" too long to be a word. Inside a run, words are lower case; a word may keep a
 * hyphen or an apostrophe in the middle ("ma-ka-ja-wan", "o'neill"); a trailing 's is
 * dropped ("scout's" becomes "scout"); a word cut in two by a line end ("jam-" / "boree")
 * is joined again.
 */
final class Normalizer {

	public function __construct( private int $max_word_length = 30 ) {}

	/**
	 * @return array<int,string[]> Runs of words, in reading order.
	 */
	public function runs( string $text ): array {
		if ( '' === trim( $text ) ) {
			return array();
		}
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
		}

		$text = mb_strtolower( $text, 'UTF-8' );
		$text = strtr(
			$text,
			array(
				"\u{2018}" => "'",
				"\u{2019}" => "'",
				"\u{02BC}" => "'",
				"\u{2010}" => '-',
				"\u{2011}" => '-',
				"\u{00AD}" => '',
				"\u{2013}" => ' | ',
				"\u{2014}" => ' | ',
				"\r"       => '',
			)
		);
		// A word cut in two at the end of a line is one word.
		$text = (string) preg_replace( '/(\p{L})-[ \t]*\n[ \t]*(\p{L})/u', '$1$2', $text );
		// An empty line ends a run; a single line end does not (lines wrap in the middle of a sentence).
		$text = (string) preg_replace( '/\n[ \t]*\n/u', ' | ', $text );

		$runs = array();
		foreach ( (array) preg_split( "/[^\p{L}\p{N}'\-\s]+/u", $text, -1, PREG_SPLIT_NO_EMPTY ) as $piece ) {
			$run = array();
			foreach ( (array) preg_split( '/\s+/u', (string) $piece, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
				$word = $this->clean_word( (string) $word );
				if ( '' === $word || mb_strlen( $word, 'UTF-8' ) > $this->max_word_length ) {
					// A dash standing alone, or a misread too long to be a word: the run ends here.
					if ( $run ) {
						$runs[] = $run;
						$run    = array();
					}
					continue;
				}
				$run[] = $word;
			}
			if ( $run ) {
				$runs[] = $run;
			}
		}
		return $runs;
	}

	/** One run of words for a short value such as a Subject field entry, as a single line. */
	public function phrase( string $text ): string {
		$words = array();
		foreach ( $this->runs( $text ) as $run ) {
			$words = array_merge( $words, $run );
		}
		return implode( ' ', $words );
	}

	private function clean_word( string $word ): string {
		$word = trim( $word, "'-" );
		if ( str_ends_with( $word, "'s" ) ) {
			$word = substr( $word, 0, -2 );
		}
		return trim( $word, "'-" );
	}
}
