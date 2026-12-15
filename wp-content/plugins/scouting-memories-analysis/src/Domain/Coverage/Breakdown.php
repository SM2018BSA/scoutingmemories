<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Splits a set of memories by something each memory has: its categories, decades or states.
 *
 * One job: count. A memory with two categories is counted under both, so the parts can add
 * up to more than the set holds; the set's own size stays the number of distinct memories.
 */
final class Breakdown {

	/**
	 * @param array<int,mixed>       $set Memories (post numbers as keys).
	 * @param array<int,string[]>    $by  Post number => the keys that memory has.
	 * @return array<string,int> Key => memories, most first; equal numbers by key.
	 */
	public static function count( array $set, array $by ): array {
		$counts = array();
		foreach ( $set as $post_id => $unused ) {
			foreach ( $by[ $post_id ] ?? array() as $key ) {
				$counts[ (string) $key ] = ( $counts[ (string) $key ] ?? 0 ) + 1;
			}
		}
		uksort(
			$counts,
			static fn( $a, $b ): int => $counts[ $b ] <=> $counts[ $a ] ?: strcmp( (string) $a, (string) $b )
		);
		return $counts;
	}

	/**
	 * How many memories of the set have none of the keys.
	 *
	 * @param array<int,mixed>    $set
	 * @param array<int,string[]> $by
	 */
	public static function without( array $set, array $by ): int {
		$none = 0;
		foreach ( $set as $post_id => $unused ) {
			$none += empty( $by[ $post_id ] ) ? 1 : 0;
		}
		return $none;
	}
}
