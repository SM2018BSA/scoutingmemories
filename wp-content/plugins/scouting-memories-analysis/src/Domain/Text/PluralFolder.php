<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Treats a plural and its singular as one word.
 *
 * One job: give "jamborees" and "jamboree", "ceremonies" and "ceremony", "patches" and
 * "patch" the same key, so two spellings of one subject are offered as one candidate.
 * These are the three rules of Harman's "S" stemmer (1991); nothing else is cut, so the key
 * is never shown to a person and never stored.
 */
final class PluralFolder {

	/** The key of a whole phrase: each word folded. */
	public static function key( string $phrase ): string {
		return implode( ' ', array_map( array( self::class, 'word' ), explode( ' ', $phrase ) ) );
	}

	public static function word( string $word ): string {
		$length = strlen( $word );
		if ( $length < 4 || ctype_digit( $word ) ) {
			return $word;
		}
		if ( str_ends_with( $word, 'ies' ) && ! str_ends_with( $word, 'eies' ) && ! str_ends_with( $word, 'aies' ) ) {
			return substr( $word, 0, -3 ) . 'y';
		}
		if ( str_ends_with( $word, 'ches' ) || str_ends_with( $word, 'shes' ) || str_ends_with( $word, 'sses' ) || str_ends_with( $word, 'xes' ) ) {
			return substr( $word, 0, -2 );
		}
		if ( str_ends_with( $word, 's' ) && ! str_ends_with( $word, 'us' ) && ! str_ends_with( $word, 'ss' ) && ! str_ends_with( $word, 'is' ) ) {
			return substr( $word, 0, -1 );
		}
		return $word;
	}
}
