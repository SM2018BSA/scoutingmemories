<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the collections under one parent have in common.
 *
 * One job: for each of them, the memories it shares with each of the others, and whether
 * it is "much the same" as another (they share most of their memories). Such a collection
 * is flagged for the historian. It is never dropped.
 */
final class SiblingOverlap {

	/**
	 * @param array<string,array<int,mixed>> $sets  Key => memories.
	 * @param float                          $share From this share of the memories in either, two are much the same.
	 * @return array<string,array<int,array{key:string,shared:int,share:float,much_the_same:bool}>> Key => the others it shares memories with, most shared first.
	 */
	public static function of( array $sets, float $share ): array {
		$out = array_fill_keys( array_map( 'strval', array_keys( $sets ) ), array() );
		foreach ( $sets as $key => $set ) {
			foreach ( $sets as $other => $theirs ) {
				if ( (string) $key === (string) $other ) {
					continue;
				}
				$shared = MemorySets::shared( $set, $theirs );
				if ( $shared < 1 ) {
					continue;
				}
				$part                   = MemorySets::share( $set, $theirs );
				$out[ (string) $key ][] = array(
					'key'           => (string) $other,
					'shared'        => $shared,
					'share'         => round( $part, 2 ),
					'much_the_same' => $part >= $share,
				);
			}
			usort( $out[ (string) $key ], static fn( array $a, array $b ): int => $b['shared'] <=> $a['shared'] ?: strcmp( $a['key'], $b['key'] ) );
		}
		return $out;
	}
}
