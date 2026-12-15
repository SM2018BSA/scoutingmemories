<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives a candidate subject its score from 0 to 100, and says why.
 *
 * One job: the score. It is never how often a phrase occurs alone. Only memories the
 * public may see are counted. The parts:
 *
 *   up to 35  how many memories NAME it in the title or the Subject field (levels off at 40)
 *   up to 20  how many of the memories that hold it are ABOUT it, not a passing mention
 *   up to 20  how rare it is in the archive (a phrase in every memory says nothing)
 *   up to 15  how many more memories repeat it in their description or PDF text (levels off at 10)
 *          10 when a person typed it as a value of the Subject field
 *   minus 30  when it is the name of a lodge, camp, council or state already in the index
 *   minus 25  when an existing term already holds almost the same memories
 *   minus 25  when an existing discovery collection already holds almost the same memories
 */
final class CandidateScorer {

	/**
	 * @param array{public_memories:int,primary:int,secondary:int,all_public_memories:int,is_subject_value:bool,in_index:bool,same_as_term:bool,same_as_collection:bool} $facts
	 * @return array{score:int,parts:array<int,array{points:int,why:string}>}
	 */
	public static function score( array $facts ): array {
		$holding = max( 1, (int) $facts['public_memories'] );
		$primary = max( 0, (int) $facts['primary'] );
		$second  = max( 0, (int) $facts['secondary'] );
		$all     = max( 2, (int) $facts['all_public_memories'] );
		$parts   = array();

		$points  = (int) round( 35 * min( 1, log( 1 + $primary ) / log( 41 ) ) );
		$parts[] = self::part( $points, sprintf( 1 === $primary ? '%s public memory names it in the title or the Subject field.' : '%s public memories name it in the title or the Subject field.', number_format( $primary ) ) );

		$about   = min( $holding, $primary + $second );
		$points  = (int) round( 20 * $about / $holding );
		$parts[] = self::part(
			$points,
			$about === $holding
				? 'Every public memory that holds it is about it; none only mentions it in passing.'
				: sprintf( '%s of the %s public memories that hold it %s about it; the rest mention it in passing.', number_format( $about ), number_format( $holding ), 1 === $about ? 'is' : 'are' )
		);

		$points  = (int) round( 20 * min( 1, max( 0, log( $all / $holding ) / log( $all / 2 ) ) ) );
		$parts[] = self::part( $points, sprintf( 'It is in %s of %s public memories, so it tells memories apart.', number_format( $holding ), number_format( $all ) ) );

		$points  = (int) round( 15 * min( 1, $second / 10 ) );
		$parts[] = self::part( $points, 0 === $second ? 'No other public memory repeats it in its description or PDF text.' : sprintf( 1 === $second ? '%s more public memory repeats it in its description or PDF text.' : '%s more public memories repeat it in their description or PDF text.', number_format( $second ) ) );

		if ( ! empty( $facts['is_subject_value'] ) ) {
			$parts[] = self::part( 10, 'A person typed it as a value of the Subject field.' );
		}
		if ( ! empty( $facts['in_index'] ) ) {
			$parts[] = self::part( -30, 'It is the name of a lodge, camp, council or state that the index already lists.' );
		}
		if ( ! empty( $facts['same_as_term'] ) ) {
			$parts[] = self::part( -25, 'An existing term already holds almost the same memories.' );
		}
		if ( ! empty( $facts['same_as_collection'] ) ) {
			$parts[] = self::part( -25, 'An existing discovery collection already holds almost the same memories.' );
		}

		$score = 0;
		foreach ( $parts as $part ) {
			$score += $part['points'];
		}
		return array(
			'score' => max( 0, min( 100, $score ) ),
			'parts' => $parts,
		);
	}

	/** @return array{points:int,why:string} */
	private static function part( int $points, string $why ): array {
		return array(
			'points' => $points,
			'why'    => $why,
		);
	}
}
