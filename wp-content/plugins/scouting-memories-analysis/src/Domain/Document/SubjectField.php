<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the Subject field of a memory.
 *
 * One job: cut the one line a person typed into its values (they are split by semicolons),
 * and give each value a plain form so that two spellings of the same value can be put side
 * by side: lower case, single spaces, "&" as "and", no full stop or comma at the end.
 * The field itself is never changed.
 */
final class SubjectField {

	/** @return string[] The values as typed, trimmed, empty ones left out. */
	public static function split( string $line ): array {
		$values = array();
		foreach ( explode( ';', $line ) as $value ) {
			$value = trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}
		return $values;
	}

	public static function plain( string $value ): string {
		$value = mb_strtolower( $value, 'UTF-8' );
		$value = str_replace( '&', ' and ', $value );
		$value = (string) preg_replace( '/\s+/u', ' ', $value );
		return trim( $value, " \t.,:" );
	}
}
