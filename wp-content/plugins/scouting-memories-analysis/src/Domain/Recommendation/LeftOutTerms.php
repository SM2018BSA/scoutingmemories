<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The subjects a draft collection was made WITHOUT (shared contract 6.2, "skipped_terms").
 *
 * One job: read the pairs of taxonomy and slug the Discovery plugin says it left out of a
 * draft because they do not exist on the site, and keep them as one short note beside the
 * decision ("sm_subject:national-jamboree,sm_subject:world-jamboree"), so that the page
 * can still say so the next day and after the next scan.
 */
final class LeftOutTerms {

	/** The note is kept in a column of 191 characters. */
	private const NOTE_LENGTH = 191;

	/**
	 * The pairs of an answer, cleaned: only whole pairs, each once.
	 *
	 * @param mixed $pairs What the other plugin answered under "skipped_terms".
	 * @return array<int,array{taxonomy:string,slug:string}>
	 */
	public static function read( $pairs ): array {
		$out = array();
		foreach ( is_array( $pairs ) ? $pairs : array() as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			$taxonomy = self::plain( $pair['taxonomy'] ?? '' );
			$slug     = self::plain( $pair['slug'] ?? '' );
			if ( '' !== $taxonomy && '' !== $slug ) {
				$out[ $taxonomy . ':' . $slug ] = array(
					'taxonomy' => $taxonomy,
					'slug'     => $slug,
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * @param array<int,array{taxonomy:string,slug:string}> $pairs
	 * @return string '' when nothing was left out. Never cut in the middle of a pair.
	 */
	public static function to_note( array $pairs ): string {
		$note = '';
		foreach ( self::read( $pairs ) as $pair ) {
			$next = ( '' === $note ? '' : $note . ',' ) . $pair['taxonomy'] . ':' . $pair['slug'];
			if ( strlen( $next ) > self::NOTE_LENGTH ) {
				break;
			}
			$note = $next;
		}
		return $note;
	}

	/** @return array<int,array{taxonomy:string,slug:string}> */
	public static function from_note( string $note ): array {
		$pairs = array();
		foreach ( explode( ',', $note ) as $one ) {
			$parts = explode( ':', $one, 2 );
			if ( 2 === count( $parts ) ) {
				$pairs[] = array(
					'taxonomy' => $parts[0],
					'slug'     => $parts[1],
				);
			}
		}
		return self::read( $pairs );
	}

	/**
	 * What a person reads on the line of a card that was made without its subjects.
	 *
	 * @param array<int,array{taxonomy:string,slug:string}> $pairs
	 * @return string '' when nothing was left out.
	 */
	public static function in_words( array $pairs ): string {
		$slugs = array_column( self::read( $pairs ), 'slug' );
		if ( ! $slugs ) {
			return '';
		}
		if ( 1 === count( $slugs ) ) {
			return sprintf( 'The draft collection was made without its subject "%s": that subject does not exist on the site yet, so the Discovery plugin left it out. Open the draft collection and pick a subject there. Until one is picked, the collection lists nothing.', $slugs[0] );
		}
		return sprintf( 'The draft collection was made without these subjects: "%s". They do not exist on the site yet, so the Discovery plugin left them out. Open the draft collection and pick a subject there. Until one is picked, the collection lists nothing.', implode( '", "', $slugs ) );
	}

	/** Lower-case letters, digits, hyphens and underscores only. */
	private static function plain( $value ): string {
		return is_scalar( $value ) ? (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) : '';
	}
}
