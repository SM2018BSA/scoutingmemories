<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

use ScoutingMemories\Analysis\Domain\Text\FieldFlags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells "this memory is about the subject" from "this memory mentions it in passing".
 *
 * One job: the rule of the shared contract, section 5.5 (version 1.3.0), word for word:
 * a memory is ABOUT a subject when the subject is in its title or its Subject field, or
 * the memory carries a term for it. Found only in the description, the excerpt or the PDF
 * text, it is a passing mention. A passing mention is counted apart and never by itself
 * supports a card.
 */
final class Aboutness {

	/** True when the places a name was found in make the memory about it: the title or the Subject field. */
	public static function is_about( int $fields ): bool {
		return FieldFlags::is_primary( $fields );
	}

	/**
	 * @param array<int,mixed> $carriers Memories that carry a term for the subject.
	 * @param array<int,int>   $found    Post number => where its names were found (FieldFlags, joined).
	 * @return array{about:array<int,true>,passing:array<int,true>}
	 */
	public static function split( array $carriers, array $found ): array {
		$about   = array_fill_keys( array_keys( $carriers ), true );
		$passing = array();
		foreach ( $found as $post_id => $fields ) {
			if ( self::is_about( (int) $fields ) ) {
				$about[ (int) $post_id ] = true;
			}
		}
		foreach ( $found as $post_id => $fields ) {
			if ( ! isset( $about[ (int) $post_id ] ) ) {
				$passing[ (int) $post_id ] = true;
			}
		}
		return array(
			'about'   => $about,
			'passing' => $passing,
		);
	}
}
