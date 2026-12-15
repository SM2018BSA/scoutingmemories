<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The weight of a phrase in a memory (TF-IDF).
 *
 * One job: the one formula, used everywhere (the scan's SQL uses the same one):
 *
 *     weight = ( 1 + ln( times in the memory ) ) x ln( all memories / memories that hold it )
 *
 * A phrase a memory repeats weighs more; a phrase nearly every memory holds weighs almost
 * nothing. A phrase in every memory weighs 0.
 */
final class TfIdf {

	public static function weight( int $times_in_memory, int $memories_with_phrase, int $all_memories ): float {
		if ( $memories_with_phrase < 1 || $all_memories < 1 ) {
			return 0.0;
		}
		$times = max( 1, $times_in_memory );
		return round( ( 1 + log( $times ) ) * log( max( 1, $all_memories / $memories_with_phrase ) ), 4 );
	}
}
