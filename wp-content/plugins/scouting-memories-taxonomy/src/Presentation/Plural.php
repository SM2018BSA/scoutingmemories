<?php
/**
 * One and many: every sentence that holds a number reads right for 1 and for any other number.
 *
 * @package ScoutingMemories\Taxonomy
 */

declare( strict_types=1 );

namespace ScoutingMemories\Taxonomy\Presentation;

final class Plural {

	/**
	 * The sentence for this number, with the number put in where %d stands.
	 *
	 * @param int    $number How many.
	 * @param string $one    The sentence for exactly one, for example '%d result'.
	 * @param string $many   The sentence for none or several, for example '%d results'.
	 */
	public static function of( int $number, string $one, string $many ): string {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralSingular, WordPress.WP.I18n.NonSingularStringLiteralPlural -- every caller hands in two fixed sentences.
		return sprintf( _n( $one, $many, $number, 'scouting-memories-taxonomy' ), $number );
	}
}
