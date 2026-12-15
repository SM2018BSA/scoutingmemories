<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How much two sets of memories are the same set.
 *
 * One job: the share of all the memories in either set that are in both. 1 means the very
 * same memories, 0 means none in common.
 *
 * A candidate is "much the same as something that exists" only when this share is high.
 * It is not enough that the existing thing holds the candidate's memories: the card
 * "Lodges" holds most of the archive, so it holds most memories of almost any subject,
 * and is still not the same thing as that subject.
 */
final class Overlap {

	/**
	 * @param int $mine   How many memories the candidate has.
	 * @param int $theirs How many memories the existing term or collection has.
	 * @param int $shared How many are in both.
	 * @return float 0 to 1, two decimals.
	 */
	public static function share( int $mine, int $theirs, int $shared ): float {
		$shared = max( 0, min( $shared, $mine, $theirs ) );
		$either = $mine + $theirs - $shared;
		return $either > 0 ? round( $shared / $either, 2 ) : 0.0;
	}
}
