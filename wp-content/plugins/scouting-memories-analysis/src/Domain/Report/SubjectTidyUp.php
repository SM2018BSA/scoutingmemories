<?php
namespace ScoutingMemories\Analysis\Domain\Report;

use ScoutingMemories\Analysis\Domain\Text\PluralFolder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the Subject field values that are one subject spelled several ways.
 *
 * One job: put values together that differ only in capitals, punctuation, singular or
 * plural, or one or two letters, and say for each value what a person may want to look at.
 * It is advice for a report. It changes nothing.
 */
final class SubjectTidyUp {

	/** Only the most used values are compared letter by letter (the rest are still grouped by same words). */
	public const NEAR_LIMIT = 2000;

	public const USED_ONCE = 'Used in one memory only.';

	/**
	 * @param array<int,array{raw:string,plain:string,memories:int,public:int}> $values
	 * @return array<int,array{raw:string,memories:int,public:int,other_spellings:string[],suggested:string,notes:string[]}> In the order given.
	 */
	public static function review( array $values ): array {
		$values = array_values( $values );
		$group  = array(); // Value number => group number (the lowest value number in the group).
		$why    = array(); // Group number => reasons.
		$keys   = array();
		$first  = array(); // Key => first value number with it.

		foreach ( $values as $number => $value ) {
			$plain            = (string) $value['plain'];
			$key              = PluralFolder::key( $plain );
			$keys[ $number ]  = $key;
			$group[ $number ] = $number;
			if ( isset( $first[ $key ] ) ) {
				$group[ $number ]        = $first[ $key ];
				$other                   = (string) $values[ $first[ $key ] ]['plain'];
				$why[ $first[ $key ] ][] = $other === $plain ? 'The same words with different capitals, spaces or punctuation.' : 'Singular and plural of the same words.';
			} else {
				$first[ $key ] = $number;
			}
		}

		// One or two letters apart: most likely a typing slip.
		$heads = array_slice( array_values( $first ), 0, self::NEAR_LIMIT );
		$count = count( $heads );
		for ( $a = 0; $a < $count; $a++ ) {
			$one    = $keys[ $heads[ $a ] ];
			$length = strlen( $one );
			if ( $length < 6 || $length > 250 ) {
				continue;
			}
			for ( $b = $a + 1; $b < $count; $b++ ) {
				$two = $keys[ $heads[ $b ] ];
				if ( abs( strlen( $two ) - $length ) > 2 || strlen( $two ) < 6 || strlen( $two ) > 250 ) {
					continue;
				}
				if ( preg_replace( '/\D+/', ' ', $one ) !== preg_replace( '/\D+/', ' ', $two ) ) {
					continue; // "NOAC 2022" and "NOAC 2024" are two subjects.
				}
				$allowed = min( $length, strlen( $two ) ) >= 12 ? 2 : 1;
				if ( levenshtein( $one, $two ) > $allowed ) {
					continue;
				}
				$root_a = self::root( $group, $heads[ $a ] );
				$root_b = self::root( $group, $heads[ $b ] );
				if ( $root_a !== $root_b ) {
					$low            = min( $root_a, $root_b );
					$high           = max( $root_a, $root_b );
					$group[ $high ] = $low;
					$why[ $low ]    = array_merge( $why[ $low ] ?? array(), $why[ $high ] ?? array(), array( 'Nearly the same spelling (one or two letters apart).' ) );
				}
			}
		}

		$members = array();
		foreach ( array_keys( $values ) as $number ) {
			$members[ self::root( $group, $number ) ][] = $number;
		}

		$out = array();
		foreach ( $values as $number => $value ) {
			$root      = self::root( $group, $number );
			$together  = $members[ $root ];
			$others    = array();
			$suggested = '';
			$notes     = array();
			if ( count( $together ) > 1 ) {
				$best = $together[0];
				foreach ( $together as $other ) {
					if ( $other !== $number ) {
						$others[] = (string) $values[ $other ]['raw'];
					}
					if ( $values[ $other ]['memories'] > $values[ $best ]['memories'] ) {
						$best = $other;
					}
				}
				$suggested = (string) $values[ $best ]['raw'];
				$notes     = array_values( array_unique( $why[ $root ] ?? array() ) );
			}
			$notes = array_merge( $notes, self::notes_on( (string) $value['raw'], (int) $value['memories'] ) );
			$out[] = array(
				'raw'             => (string) $value['raw'],
				'memories'        => (int) $value['memories'],
				'public'          => (int) $value['public'],
				'other_spellings' => $others,
				'suggested'       => $suggested === (string) $value['raw'] ? '' : $suggested,
				'notes'           => $notes,
			);
		}
		return $out;
	}

	/**
	 * What a person may want to look at in one value.
	 *
	 * @return string[]
	 */
	public static function notes_on( string $raw, int $memories ): array {
		$notes = array();
		if ( strlen( $raw ) > 60 ) {
			$notes[] = 'Long: it reads like a sentence, not a subject.';
		}
		if ( str_contains( $raw, ',' ) ) {
			$notes[] = 'Has a comma: it may be two subjects typed as one (subjects are split on ";").';
		}
		if ( 1 === preg_match( '/^\s*\d{4}(\s*-\s*\d{2,4})?\s*$/', $raw ) ) {
			$notes[] = 'A year, not a subject.';
		}
		if ( 1 === $memories ) {
			$notes[] = self::USED_ONCE;
		}
		return $notes;
	}

	/** @param array<int,int> $group */
	private static function root( array &$group, int $number ): int {
		while ( $group[ $number ] !== $number ) {
			$group[ $number ] = $group[ $group[ $number ] ];
			$number           = $group[ $number ];
		}
		return $number;
	}
}
