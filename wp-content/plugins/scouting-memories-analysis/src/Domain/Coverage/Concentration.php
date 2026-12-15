<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says when one name holds a large share of the memories of its kind.
 *
 * One job: find the names that dominate (one council with half of all the council
 * memories), and the dominating names of different kinds that sit on the same memories.
 * Such a name is worth a collection of its own, so that it does not flood the others.
 */
final class Concentration {

	/**
	 * @param array<string,array<int,mixed>> $sets  Name => its memories.
	 * @param int                            $all   Distinct memories of the kind.
	 * @param float                          $share From this share of the kind a name dominates (0 to 1).
	 * @return array<string,float> Name => its share, largest first.
	 */
	public static function leaders( array $sets, int $all, float $share ): array {
		$leaders = array();
		if ( $all < 1 ) {
			return $leaders;
		}
		foreach ( $sets as $name => $set ) {
			$part = count( $set ) / $all;
			if ( $part >= $share ) {
				$leaders[ (string) $name ] = round( $part, 2 );
			}
		}
		arsort( $leaders, SORT_NUMERIC );
		return $leaders;
	}

	/**
	 * The memories several dominating names have in common.
	 *
	 * @param array<int,array<int,mixed>> $sets  The memories of each name.
	 * @param float                       $share The part of the SMALLEST of them that must be shared.
	 * @return int How many memories carry all of them; 0 when that is less than the share asked for.
	 */
	public static function together( array $sets, float $share ): int {
		if ( count( $sets ) < 2 ) {
			return 0;
		}
		$smallest = min( array_map( 'count', $sets ) );
		$shared   = count( MemorySets::every( $sets ) );
		return $smallest > 0 && $shared / $smallest >= $share ? $shared : 0;
	}
}
