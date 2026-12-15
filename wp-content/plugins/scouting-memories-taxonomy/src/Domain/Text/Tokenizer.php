<?php
namespace ScoutingMemories\Taxonomy\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cuts text into words.
 *
 * One job: the same cut for a memory's text and for the names looked for in it, so the two
 * always agree. A word is a run of letters and digits; everything else separates words.
 * Words are compared in lower case. A word broken over two lines with a hyphen (common in
 * PDF text: "Jam-" / "boree") is put back together. The text itself is never changed.
 */
final class Tokenizer {

	private const WORD = '/[\p{L}\p{N}]+/u';

	public static function tokenize( string $text ): TokenizedText {
		if ( '' === $text ) {
			return new TokenizedText( '', array(), array(), array() );
		}

		// Lower-casing byte by byte (plain a-z only) keeps every position where it was.
		$lower = strtolower( $text );
		$found = preg_match_all( self::WORD, $lower, $matches, PREG_OFFSET_CAPTURE );
		if ( false === $found ) {
			// Text that is not valid UTF-8: mend it (same length is not promised, so read
			// positions from the mended text).
			$text  = mb_scrub( $text, 'UTF-8' );
			$lower = strtolower( $text );
			$found = preg_match_all( self::WORD, $lower, $matches, PREG_OFFSET_CAPTURE );
		}
		if ( ! $found ) {
			return new TokenizedText( $text, array(), array(), array() );
		}

		$words  = array();
		$starts = array();
		$ends   = array();
		$last   = -1;

		foreach ( $matches[0] as $match ) {
			$word  = $match[0];
			$start = $match[1];
			$end   = $start + strlen( $word );

			if ( preg_match( '/[\x80-\xff]/', $word ) ) {
				$word = mb_strtolower( $word, 'UTF-8' );
			}

			if ( $last >= 0 ) {
				$gap = $start - $ends[ $last ];
				if ( $gap >= 2 && $gap <= 12 && '-' === $text[ $ends[ $last ] ]
					&& preg_match( '/^-[ \t]*\r?\n[ \t]*$/', substr( $text, $ends[ $last ], $gap ) )
					&& ! ctype_digit( $words[ $last ] ) && ! ctype_digit( $word ) ) {
					$words[ $last ] .= $word;
					$ends[ $last ]   = $end;
					continue;
				}
			}

			$words[]  = $word;
			$starts[] = $start;
			$ends[]   = $end;
			++$last;
		}

		return new TokenizedText( $text, $words, $starts, $ends );
	}

	/**
	 * The words of a name or phrase, cut the same way.
	 *
	 * @return string[]
	 */
	public static function words( string $phrase ): array {
		return self::tokenize( $phrase )->words;
	}

	/** A phrase in the one spelling used to compare phrases: its words joined by single spaces. */
	public static function key( string $phrase ): string {
		return implode( ' ', self::words( $phrase ) );
	}
}
