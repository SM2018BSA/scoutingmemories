<?php
namespace ScoutingMemories\Taxonomy\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plural of a singular name, and the singular of a plural one.
 *
 * One job: give a name's simple other number by fixed rules on its last word, so that
 * "Conclave" also finds "Conclaves" and "Camporees" also finds "Camporee" without both
 * having to be typed. Nothing is guessed from the text and no word list is consulted: the
 * same name always gives the same answer. A form made here that is no real word is harmless,
 * because it is then simply never found.
 */
final class WordForms {

	/** The shortest word that is given another number: "boys" has one, "bus" has none. */
	private const SHORTEST = 4;

	/** Words that end in "s" and are not plurals, where dropping the "s" would make another word. */
	private const NOT_PLURAL = array( 'news', 'series', 'species', 'means', 'headquarters', 'always', 'perhaps', 'sometimes', 'overseas', 'lens', 'does', 'goes', 'yours', 'ours', 'theirs', 'hers' );

	/**
	 * A phrase's other number, or null when it has none.
	 *
	 * @param string $phrase Its words in lower case, joined by single spaces (Tokenizer::key()).
	 */
	public static function other_number( string $phrase ): ?string {
		$at   = strrpos( $phrase, ' ' );
		$last = false === $at ? $phrase : substr( $phrase, $at + 1 );
		$form = self::of_word( $last );
		return null === $form ? null : ( false === $at ? '' : substr( $phrase, 0, $at + 1 ) ) . $form;
	}

	/** One word's other number, or null: a short word, a number, or a word that is not plain a to z has none. */
	public static function of_word( string $word ): ?string {
		$length = strlen( $word );
		if ( $length < self::SHORTEST || ! ctype_lower( $word ) || in_array( $word, self::NOT_PLURAL, true ) ) {
			return null;
		}

		// Plural to singular.
		if ( 'ies' === substr( $word, -3 ) ) {
			return $length > 4 ? substr( $word, 0, -3 ) . 'y' : null;
		}
		foreach ( array( 'sses', 'shes', 'ches', 'xes' ) as $ending ) {
			if ( substr( $word, -strlen( $ending ) ) === $ending ) {
				return substr( $word, 0, -2 );
			}
		}
		$two = substr( $word, -2 );
		if ( 'ss' === $two || 'us' === $two ) {
			return $word . 'es'; // A singular: class, campus.
		}
		if ( 'is' === $two ) {
			return null;
		}
		if ( 's' === $word[ $length - 1 ] ) {
			return substr( $word, 0, -1 );
		}

		// Singular to plural.
		if ( 'y' === $word[ $length - 1 ] && false === strpos( 'aeiou', $word[ $length - 2 ] ) ) {
			return substr( $word, 0, -1 ) . 'ies';
		}
		if ( in_array( $word[ $length - 1 ], array( 'x', 'z' ), true ) || in_array( $two, array( 'ch', 'sh' ), true ) ) {
			return $word . 'es';
		}
		return $word . 's';
	}
}
