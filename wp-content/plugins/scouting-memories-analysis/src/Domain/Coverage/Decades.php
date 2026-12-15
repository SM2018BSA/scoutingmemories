<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The decades a memory belongs to.
 *
 * One job: turn a memory's start and end year into decades ("1930" stands for 1930 to
 * 1939). A memory is counted in each decade its years touch. One whose years touch more
 * decades than allowed is not spread over all of them: it is counted once, under "several
 * periods". One with no year is counted under "no year".
 */
final class Decades {

	public const SEVERAL = 'several';
	public const NONE    = 'none';

	/** Years outside these are a typing mistake, not a year of Scouting. */
	private const FIRST = 1850;
	private const LAST  = 2100;

	/**
	 * @param int $max The most decades one memory is counted in.
	 * @return string[] Decade keys ("1930"), or the one key SEVERAL or NONE.
	 */
	public static function of( ?int $start, ?int $end, int $max ): array {
		$years = array_filter( array( $start, $end ), static fn( ?int $year ): bool => null !== $year && $year >= self::FIRST && $year <= self::LAST );
		if ( ! $years ) {
			return array( self::NONE );
		}
		$first = (int) floor( min( $years ) / 10 ) * 10;
		$last  = (int) floor( max( $years ) / 10 ) * 10;
		if ( ( $last - $first ) / 10 + 1 > max( 1, $max ) ) {
			return array( self::SEVERAL );
		}
		$decades = array();
		for ( $decade = $first; $decade <= $last; $decade += 10 ) {
			$decades[] = (string) $decade;
		}
		return $decades;
	}

	/** The words a person reads: "1930s", "Several periods", "No year". */
	public static function label( string $key ): string {
		if ( self::SEVERAL === $key ) {
			return 'Several periods';
		}
		if ( self::NONE === $key ) {
			return 'No year';
		}
		return $key . 's';
	}

	/** True for a real decade, false for "several periods" and "no year". */
	public static function is_decade( string $key ): bool {
		return 1 === preg_match( '/^\d{4}$/', $key );
	}
}
