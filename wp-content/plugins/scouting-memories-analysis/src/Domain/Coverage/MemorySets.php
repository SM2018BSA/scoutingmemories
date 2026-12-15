<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

use ScoutingMemories\Analysis\Domain\Recommendation\Overlap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sets of memories, and what two or more of them have in common.
 *
 * One job: the arithmetic. A set is an array with the memories' post numbers as its keys.
 * A total over several sets is the number of DISTINCT memories in them, so a memory that
 * sits in two sibling collections is never counted twice.
 */
final class MemorySets {

	/**
	 * @param int[] $post_ids
	 * @return array<int,true>
	 */
	public static function of( array $post_ids ): array {
		return array_fill_keys( array_map( 'intval', $post_ids ), true );
	}

	/**
	 * @param array<int,mixed> $a
	 * @param array<int,mixed> $b
	 * @return array<int,mixed> The memories in both.
	 */
	public static function both( array $a, array $b ): array {
		return array_intersect_key( $a, $b );
	}

	/**
	 * @param array<int,array<int,mixed>> $sets
	 * @return array<int,true> The memories in at least one of them.
	 */
	public static function any( array $sets ): array {
		$all = array();
		foreach ( $sets as $set ) {
			$all += array_fill_keys( array_keys( $set ), true );
		}
		return $all;
	}

	/**
	 * @param array<int,array<int,mixed>> $sets
	 * @return array<int,mixed> The memories in every one of them; empty for no sets.
	 */
	public static function every( array $sets ): array {
		$sets = array_values( $sets );
		if ( ! $sets ) {
			return array();
		}
		$all = array_shift( $sets );
		foreach ( $sets as $set ) {
			$all = array_intersect_key( $all, $set );
		}
		return $all;
	}

	/**
	 * @param array<int,mixed> $a
	 * @param array<int,mixed> $b
	 * @return array<int,mixed> The memories of $a that are not in $b.
	 */
	public static function without( array $a, array $b ): array {
		return array_diff_key( $a, $b );
	}

	/** How many memories are in both. */
	public static function shared( array $a, array $b ): int {
		return count( self::both( $a, $b ) );
	}

	/** The part of all the memories in either set that are in both, 0 to 1 (see Overlap). */
	public static function share( array $a, array $b ): float {
		return Overlap::share( count( $a ), count( $b ), self::shared( $a, $b ) );
	}

	/**
	 * How many distinct memories several sets hold together.
	 *
	 * @param array<int|string,array<int,mixed>> $sets
	 */
	public static function distinct( array $sets ): int {
		return count( self::any( $sets ) );
	}
}
