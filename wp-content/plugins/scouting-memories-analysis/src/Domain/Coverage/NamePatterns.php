<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds names that are written with a number, where no fixed list of words can: "Area IIG",
 * "Section NE-7B", "Pack 6", "The History of Kamargo Lodge".
 *
 * One job: say which of some patterns a cleaned title or Subject field value holds. A
 * pattern is a regular expression without its delimiters, under the words a person reads
 * for it. The text is as Normalizer::phrase() gives it: lower case, no punctuation, one
 * space between words.
 */
final class NamePatterns {

	/** The pattern that finds a phrase as whole words, and not inside a word with a hyphen. */
	public static function of_phrase( string $phrase ): string {
		return '(?<![\\w\'-])' . preg_quote( $phrase ) . '(?![\\w\'-])';
	}

	/**
	 * @param string[]             $texts    The cleaned title and Subject field values of one memory.
	 * @param array<string,string> $patterns Words for a person => regular expression.
	 * @return string[] The words of every pattern that is found in one of the texts.
	 */
	public static function found_in( array $texts, array $patterns ): array {
		$found = array();
		foreach ( $patterns as $words => $pattern ) {
			foreach ( $texts as $text ) {
				if ( 1 === preg_match( '~' . str_replace( '~', '\~', $pattern ) . '~iu', $text ) ) {
					$found[] = (string) $words;
					break;
				}
			}
		}
		return $found;
	}
}
