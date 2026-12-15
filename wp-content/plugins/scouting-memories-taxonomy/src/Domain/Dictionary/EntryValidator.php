<?php
namespace ScoutingMemories\Taxonomy\Domain\Dictionary;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks a dictionary entry before it is kept.
 *
 * One job: list, in plain words, what is wrong with an entry. An empty list means it may be
 * kept.
 */
final class EntryValidator {

	public const KEY_PATTERN  = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

	/** Lengths that keep every statement that stores an entry far under 16,000 characters. */
	public const WORD_LENGTH  = 190;
	public const NOTES_LENGTH = 6000;
	public const DATE_PATTERN = '/^(\d{4}(-\d{2}-\d{2})?)?$/';
	public const PLACE_KINDS  = array( 'lodge', 'camp', 'council', 'state' );
	public const PLACE_REF    = '/^(sf:(lodge|camp|council|state):\d+)?$/';

	/** A key made from a name: lower-case letters, digits and hyphens. */
	public static function key_from_name( string $name ): string {
		$key = strtolower( trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', $name ), '-' ) );
		return substr( $key, 0, 100 );
	}

	public static function is_key( string $key ): bool {
		return strlen( $key ) <= 100 && (bool) preg_match( self::KEY_PATTERN, $key );
	}

	/** Whether a name or word is short enough to keep. */
	public static function is_word( string $word ): bool {
		return mb_strlen( $word, 'UTF-8' ) <= self::WORD_LENGTH;
	}

	/**
	 * @param string[] $domains The domain slugs the site knows.
	 * @return string[] What is wrong, one sentence each.
	 */
	public static function errors( Entry $entry, array $domains ): array {
		$errors = array();

		if ( ! self::is_key( $entry->entry_key ) ) {
			$errors[] = 'The key may hold only lower-case letters, digits and hyphens, for example national-jamboree-1937.';
		}
		if ( '' === $entry->canonical_name ) {
			$errors[] = 'The entry needs a name.';
		}
		foreach ( array_merge( array( $entry->canonical_name ), $entry->aliases, $entry->ocr_variants, $entry->supporting_terms, $entry->exclusion_terms ) as $word ) {
			if ( ! self::is_word( $word ) ) {
				$errors[] = sprintf( 'A name or word can be %d characters at most.', self::WORD_LENGTH );
			}
		}
		if ( strlen( (string) json_encode( array( $entry->places, $entry->source_refs ) ) ) > self::NOTES_LENGTH ) {
			$errors[] = 'The entry has too much under Sources and Places to keep. Shorten the sources.';
		}
		if ( ! in_array( $entry->domain, $domains, true ) ) {
			$errors[] = 'Choose a kind for the entry from the list under "Kind". A subject that fits none of the others goes under "Other subjects".';
		}
		if ( '' !== $entry->parent_entry_key && ! self::is_key( $entry->parent_entry_key ) ) {
			$errors[] = 'The parent must be the key of another entry.';
		}
		if ( '' !== $entry->parent_entry_key && $entry->parent_entry_key === $entry->entry_key ) {
			$errors[] = 'An entry cannot be its own parent.';
		}
		foreach ( array( 'start' => $entry->date_start, 'end' => $entry->date_end ) as $which => $date ) {
			if ( ! preg_match( self::DATE_PATTERN, $date ) ) {
				$errors[] = 'The ' . $which . ' date must be a year (1937) or a full date (1937-06-30), or empty.';
			}
		}
		if ( '' !== $entry->date_start && '' !== $entry->date_end ) {
			$years = strcmp( substr( $entry->date_end, 0, 4 ), substr( $entry->date_start, 0, 4 ) );
			$both  = 10 === strlen( $entry->date_start ) && 10 === strlen( $entry->date_end );
			if ( $years < 0 || ( 0 === $years && $both && strcmp( $entry->date_end, $entry->date_start ) < 0 ) ) {
				$errors[] = 'The end date is before the start date.';
			}
		}
		foreach ( $entry->places as $place ) {
			if ( ! in_array( $place['kind'], self::PLACE_KINDS, true ) ) {
				$errors[] = 'A place must be a lodge, camp, council or state.';
			}
			if ( ! preg_match( self::PLACE_REF, $place['ref'] ) ) {
				$errors[] = 'A place reference looks like sf:council:571.';
			}
		}
		if ( ! in_array( $entry->verification_status, array( Entry::UNVERIFIED, Entry::VERIFIED ), true ) ) {
			$errors[] = 'An entry is either unverified or verified.';
		}
		if ( ! in_array( $entry->status, array( Entry::CANDIDATE, Entry::APPROVED, Entry::DEPRECATED ), true ) ) {
			$errors[] = 'An entry is a candidate, approved or deprecated.';
		}
		return array_values( array_unique( $errors ) );
	}
}
