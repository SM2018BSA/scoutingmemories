<?php
namespace ScoutingMemories\Taxonomy\Domain\Matching;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds a phrase that is spelled slightly wrong, as PDF text often is ("Jamboroe").
 *
 * One job: say where a phrase appears with at most one or two wrong letters (edit
 * distance). It is deliberately careful, because a near-miss can be a different thing:
 *   - a word with a digit in it must match exactly ("1937" is never taken for "1957");
 *   - a word shorter than four letters must match exactly;
 *   - the words are compared one by one, in order.
 * Whatever it finds is only ever a suggestion: the classifier always sends it to a historian.
 */
final class FuzzyPhraseMatcher {

	private const SHORT_WORD = 4;
	private const CACHE_SIZE = 20000;

	/** @var array<string,array<string,int>> Phrase word => text word => letters that differ. */
	private static array $distances = array();

	private static int $remembered = 0;

	/**
	 * @param string[] $words     The text's words, lower case.
	 * @param string[] $phrase    The phrase's words, lower case.
	 * @param int      $max_edits 1 or 2: wrong letters allowed in the whole phrase.
	 * @return array<int,array{0:int,1:int,2:int}> Each: first word, last word, wrong letters (0 = spelled right).
	 */
	public static function find( array $words, array $phrase, int $max_edits ): array {
		$length = count( $phrase );
		$total  = count( $words );
		if ( ! $length || $total < $length ) {
			return array();
		}
		$max_edits = max( 1, min( 2, $max_edits ) );

		$found = array();
		$last  = $total - $length;

		// A year or a short word in the phrase must be spelled right, so only the places where
		// that word stands need a look. This keeps a phrase such as "1957 national jamboree"
		// cheap on a long text.
		$anchor = self::anchor( $phrase );
		$starts = null === $anchor ? range( 0, $last ) : array();
		if ( null !== $anchor ) {
			foreach ( array_keys( $words, $phrase[ $anchor ], true ) as $place ) {
				if ( $place - $anchor >= 0 && $place - $anchor <= $last ) {
					$starts[] = $place - $anchor;
				}
			}
		}

		foreach ( $starts as $at ) {
			$edits = self::at( $words, $phrase, $at, $max_edits );
			if ( null !== $edits ) {
				$found[] = array( $at, $at + $length - 1, $edits );
			}
		}
		return $found;
	}

	/**
	 * Whether the phrase stands at one place in the text.
	 *
	 * @param string[] $words  The text's words, lower case.
	 * @param string[] $phrase The phrase's words, lower case.
	 * @param int      $at     The place of the phrase's first word.
	 * @return int|null The wrong letters (0 = spelled right), or null when the phrase is not there.
	 */
	public static function at( array $words, array $phrase, int $at, int $max_edits ): ?int {
		$length = count( $phrase );
		if ( ! $length || $at < 0 || $at + $length > count( $words ) ) {
			return null;
		}
		$edits = 0;
		for ( $word = 0; $word < $length; $word++ ) {
			$edits += self::distance( $phrase[ $word ], $words[ $at + $word ] );
			if ( $edits > $max_edits ) {
				return null;
			}
		}
		return $edits;
	}

	/**
	 * The word of a phrase to look for first when every word may be misspelled: its longest.
	 * Null when the phrase has a word that must be spelled right (find() then starts from that
	 * word, which is cheap already).
	 *
	 * @param string[] $phrase
	 */
	public static function pivot( array $phrase ): ?int {
		if ( ! $phrase || null !== self::anchor( $phrase ) ) {
			return null;
		}
		$pivot = 0;
		foreach ( $phrase as $index => $word ) {
			if ( strlen( $word ) > strlen( $phrase[ $pivot ] ) ) {
				$pivot = $index;
			}
		}
		return $pivot;
	}

	/** False for a word that must be spelled right: a short word, or one with a digit in it. */
	public static function may_be_misspelled( string $word ): bool {
		return strlen( $word ) >= self::SHORT_WORD && false === strpbrk( $word, '0123456789' );
	}

	/**
	 * The first word of a phrase that must be spelled right (a year, a number, a short word),
	 * or null when every word may be misspelled.
	 *
	 * @param string[] $phrase
	 */
	private static function anchor( array $phrase ): ?int {
		foreach ( $phrase as $index => $word ) {
			if ( strlen( $word ) < self::SHORT_WORD || false !== strpbrk( $word, '0123456789' ) ) {
				return $index;
			}
		}
		return null;
	}

	/** Letters that differ between two words: 0, 1 or 2, or 3 for "not this word". */
	public static function distance( string $wanted, string $given ): int {
		if ( $wanted === $given ) {
			return 0;
		}
		if ( isset( self::$distances[ $wanted ][ $given ] ) ) {
			return self::$distances[ $wanted ][ $given ];
		}
		// Three wrong letters is already "not this word" for every caller (at most two are allowed).
		$far = 3;
		if ( abs( strlen( $wanted ) - strlen( $given ) ) > 2
			|| strlen( $wanted ) < self::SHORT_WORD
			|| false !== strpbrk( $wanted, '0123456789' ) || false !== strpbrk( $given, '0123456789' ) ) {
			$distance = $far;
		} else {
			$distance = min( $far, levenshtein( $wanted, $given ) );
		}
		if ( ++self::$remembered > self::CACHE_SIZE ) {
			self::$distances  = array();
			self::$remembered = 0;
		}
		self::$distances[ $wanted ][ $given ] = $distance;
		return $distance;
	}
}
