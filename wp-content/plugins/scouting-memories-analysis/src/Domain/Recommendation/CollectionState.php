<?php
/**
 * What a collection that was made or found for a recommendation is TODAY.
 *
 * One job: turn the state Scouting Memories Discovery reports for a collection, at the
 * moment a screen is shown, into one of three answers and the words a person reads. A
 * screen never says what was true when a button was pressed.
 *
 * @package ScoutingMemories\Analysis
 */

declare( strict_types = 1 );

namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CollectionState {

	public const PUBLISHED = 'published';
	public const DRAFT     = 'draft';
	public const GONE      = 'gone';
	/** Scouting Memories Discovery could not be asked. */
	public const UNKNOWN = 'unknown';

	/**
	 * @param string|null $status What Discovery reports ("publish", "draft", ...); null when
	 *                            its list of collections does not hold the collection.
	 */
	public static function from_status( ?string $status ): string {
		if ( null === $status || 'trash' === $status ) {
			return self::GONE;
		}
		return 'publish' === $status ? self::PUBLISHED : self::DRAFT;
	}

	/** The mark on a line. */
	public static function label( string $state ): string {
		switch ( $state ) {
			case self::PUBLISHED:
				return 'Published';
			case self::DRAFT:
				return 'Draft, not published yet';
			case self::GONE:
				return 'Its collection was removed';
			default:
				return 'Scouting Memories Discovery is switched off, so the state of its collection is not known';
		}
	}

	/** A whole sentence about collection number $id. */
	public static function sentence( string $state, int $id ): string {
		switch ( $state ) {
			case self::PUBLISHED:
				return sprintf( 'Its collection (number %d) is published: visitors see it.', $id );
			case self::DRAFT:
				return sprintf( 'Its collection (number %d) is a draft: visitors do not see it until a person publishes it.', $id );
			case self::GONE:
				return sprintf( 'Its collection (number %d) was removed: it is in the bin or deleted.', $id );
			default:
				return sprintf( 'Its collection has the number %d. Scouting Memories Discovery is switched off, so whether it is a draft or published is not known.', $id );
		}
	}

	/**
	 * The count line for the collections made from here, for example
	 * "22 collections made: 19 published, 3 still drafts."
	 *
	 * @param array<string,int> $by_state State => how many.
	 */
	public static function count_line( array $by_state ): string {
		$total = array_sum( $by_state );
		if ( 0 === $total ) {
			return 'No collection made from here yet.';
		}
		$words = array(
			self::PUBLISHED => '%s published',
			self::DRAFT     => 1 === (int) ( $by_state[ self::DRAFT ] ?? 0 ) ? '%s still a draft' : '%s still drafts',
			self::GONE      => '%s removed since',
			self::UNKNOWN   => '%s in a state that is not known (Scouting Memories Discovery is switched off)',
		);
		$parts = array();
		foreach ( $words as $state => $text ) {
			if ( (int) ( $by_state[ $state ] ?? 0 ) > 0 ) {
				$parts[] = sprintf( $text, number_format( (int) $by_state[ $state ] ) );
			}
		}
		return sprintf( '%s made: %s.', 1 === $total ? '1 collection' : number_format( $total ) . ' collections', implode( ', ', $parts ) );
	}
}
