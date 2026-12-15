<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts out phrases that are inside one another.
 *
 * One job, three questions about a set of candidate phrases, each with the memories that
 * name it:
 *
 *  - Which are only a piece of a longer phrase? "arrow" is in the same memories as "order
 *    of the arrow", so it is a piece, not a subject of its own.
 *  - Which sit inside a wider subject? "national jamboree" sits inside "jamboree". The
 *    wider phrase that ends the longer one is preferred (in English the last word of a name
 *    says what the thing is).
 *  - Which belong with a stronger candidate without containing it?
 */
final class PhraseNesting {

	/** True when the words of $shorter appear, in order and side by side, inside $longer. */
	public static function contains( string $longer, string $shorter ): bool {
		return $longer !== $shorter && false !== strpos( ' ' . $longer . ' ', ' ' . $shorter . ' ' );
	}

	/**
	 * Phrases that are only a piece of a longer one.
	 *
	 * @param array<string,array<int,mixed>> $memories Phrase => post number => anything.
	 * @param float                          $share    How much of the shorter phrase's memories the longer one must hold (0.85).
	 * @return array<string,string> Piece => the longer phrase it is a piece of.
	 */
	public static function pieces( array $memories, float $share ): array {
		$pieces = array();
		foreach ( $memories as $shorter => $own ) {
			$shorter = (string) $shorter;
			$best    = '';
			$most    = 0;
			foreach ( $memories as $longer => $theirs ) {
				$longer = (string) $longer;
				if ( ! self::contains( $longer, $shorter ) ) {
					continue;
				}
				$shared = count( array_intersect_key( $own, $theirs ) );
				if ( $own && $shared / count( $own ) >= $share && $shared > $most ) {
					$most = $shared;
					$best = $longer;
				}
			}
			if ( '' !== $best ) {
				$pieces[ $shorter ] = $best;
			}
		}
		return $pieces;
	}

	/**
	 * The wider candidate each phrase sits inside.
	 *
	 * @param array<string,int> $strength Phrase => how many memories name it.
	 * @return array<string,string> Phrase => the wider phrase.
	 */
	public static function parents( array $strength ): array {
		$parents = array();
		foreach ( $strength as $longer => $unused ) {
			$longer = (string) $longer;
			$best   = '';
			$rank   = array( -1, -1 );
			foreach ( $strength as $shorter => $named ) {
				$shorter = (string) $shorter;
				if ( ! self::contains( $longer, $shorter ) ) {
					continue;
				}
				$ends = str_ends_with( $longer, ' ' . $shorter ) ? 1 : 0;
				if ( array( $ends, (int) $named ) > $rank ) {
					$rank = array( $ends, (int) $named );
					$best = $shorter;
				}
			}
			if ( '' !== $best ) {
				$parents[ $longer ] = $best;
			}
		}
		return $parents;
	}

	/**
	 * The stronger candidate each phrase belongs with: one that holds most of its memories
	 * and neither contains it nor is contained by it.
	 *
	 * @param array<string,array<int,mixed>> $memories Phrase => post number => anything.
	 * @param float                          $share    How much must be shared (0.6).
	 * @return array<string,string> Phrase => the stronger phrase.
	 */
	public static function related( array $memories, float $share ): array {
		$related = array();
		foreach ( $memories as $phrase => $own ) {
			$phrase = (string) $phrase;
			$best   = '';
			$most   = 0.0;
			foreach ( $memories as $other => $theirs ) {
				$other = (string) $other;
				if ( $other === $phrase || count( $theirs ) <= count( $own ) || self::contains( $phrase, $other ) || self::contains( $other, $phrase ) ) {
					continue;
				}
				$part = $own ? count( array_intersect_key( $own, $theirs ) ) / count( $own ) : 0.0;
				if ( $part >= $share && $part > $most ) {
					$most = $part;
					$best = $other;
				}
			}
			if ( '' !== $best ) {
				$related[ $phrase ] = $best;
			}
		}
		return $related;
	}
}
