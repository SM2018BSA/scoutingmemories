<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the archive supports a collection.
 *
 * One job: the rule. Evidence is the number of distinct public memories that are about the
 * subject, never how often a word is found and never how many names a registry holds.
 *  - "recommended": it holds at least the smallest sub-collection and, when it sits under
 *    a collection with memories of its own, it narrows that collection (it holds fewer).
 *  - "not_enough": the site can count it, and it holds too few (or all of its parent).
 *  - "missing": the site holds nothing to work it out from.
 */
final class Verdict {

	public const RECOMMENDED = 'recommended';
	public const NOT_ENOUGH  = 'not_enough';
	public const MISSING     = 'missing';

	/**
	 * Met often in titles and Subject fields, and covered by no line. It is listed so a
	 * person can judge it; it is never recommended, because frequency alone is no reason.
	 */
	public const SEEN = 'seen';

	/**
	 * The index of names holds the fact this line needs (active or not, the years), but the
	 * Discovery plugin has not said yet for how many names with memories it is filled in.
	 */
	public const WAITS = 'waits';

	/**
	 * @param int      $memories  Distinct public memories about it.
	 * @param int|null $in_parent Distinct public memories of the collection above it; null when that one lists none of its own.
	 * @param int      $smallest  The smallest sub-collection.
	 * @param bool     $countable False when the site holds nothing to count it from.
	 */
	public static function of( int $memories, ?int $in_parent, int $smallest, bool $countable = true ): string {
		if ( ! $countable ) {
			return self::MISSING;
		}
		if ( $memories < max( 1, $smallest ) ) {
			return self::NOT_ENOUGH;
		}
		if ( null !== $in_parent && $memories >= $in_parent ) {
			return self::NOT_ENOUGH; // It does not narrow the collection above it.
		}
		return self::RECOMMENDED;
	}

	/** The sentence shown with a verdict. */
	public static function in_words( string $verdict, int $memories, ?int $in_parent, int $smallest ): string {
		$count = number_format( $memories ) . ( 1 === $memories ? ' public memory is' : ' public memories are' ) . ' about it';
		if ( self::MISSING === $verdict ) {
			return 'The site holds nothing to work this out from.';
		}
		if ( self::RECOMMENDED === $verdict ) {
			return sprintf( '%s. That is at least the smallest sub-collection (%d).', $count, $smallest );
		}
		if ( $memories >= max( 1, $smallest ) && null !== $in_parent ) {
			return sprintf( '%s, the same memories as the collection above it. It would not narrow anything.', $count );
		}
		return sprintf( '%s. The smallest sub-collection is %d.', $count, $smallest );
	}

	/**
	 * A line the scan would not recommend today that stays in the tree all the same, because
	 * a person approved it or a collection was made for it: what that means, in words.
	 *
	 * @param string $collection "published" or "draft" when it has a collection; '' when it has none.
	 */
	public static function kept_in_words( string $verdict, int $memories, int $smallest, string $collection ): string {
		$count = 0 === $memories ? 'no public memory' : ( 1 === $memories ? '1 public memory' : number_format( $memories ) . ' public memories' );
		$why   = self::NOT_ENOUGH === $verdict && $memories < $smallest
			? sprintf( 'The newest scan found %1$s about it. That is fewer than %2$d, the smallest sub-collection, so the scan would not recommend it today.', $count, $smallest )
			: 'The newest scan would not recommend it today: the reasons are below.';
		if ( '' === $collection ) {
			return $why . ' It was approved, and the approval stays until a person takes it back.';
		}
		return $why . ( 'published' === $collection
			? ' Its collection is published and stays published until a person changes it.'
			: ' Its draft collection stays until a person changes it.' );
	}

	/** @return array<string,string> */
	public static function labels(): array {
		return array(
			self::RECOMMENDED => 'Recommended',
			self::NOT_ENOUGH  => 'Not enough yet',
			self::MISSING     => 'Data that is missing',
			self::SEEN        => 'Seen often, not recommended',
			self::WAITS       => 'Waits for the list of names',
		);
	}
}
