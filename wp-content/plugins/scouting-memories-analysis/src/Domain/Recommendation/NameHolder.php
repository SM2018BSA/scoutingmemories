<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which dictionary entry already holds a name.
 *
 * One job: the rule of shared contract 6.1 for "this name is taken", so that it can be
 * asked before anything is proposed. A name is held by an entry when it is that entry's
 * name or one of its other names, compared without regard to capitals. An entry that is
 * deprecated holds nothing.
 */
final class NameHolder {

	private const DEPRECATED = 'deprecated';

	/**
	 * The key of the first entry that holds one of the names; '' when none does.
	 *
	 * @param string[]                       $names   The name and the other names that would be proposed.
	 * @param array<int,array<string,mixed>> $entries Dictionary entries (shared contract 5.2).
	 */
	public static function among( array $names, array $entries ): string {
		$wanted = array();
		foreach ( $names as $name ) {
			$plain = self::plain( $name );
			if ( '' !== $plain ) {
				$wanted[ $plain ] = true;
			}
		}
		if ( ! $wanted ) {
			return '';
		}
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || self::DEPRECATED === ( $entry['status'] ?? '' ) ) {
				continue;
			}
			$key = is_string( $entry['entry_key'] ?? null ) ? trim( $entry['entry_key'] ) : '';
			if ( '' === $key ) {
				continue;
			}
			$held = array_merge( array( $entry['canonical_name'] ?? '' ), is_array( $entry['aliases'] ?? null ) ? $entry['aliases'] : array() );
			foreach ( $held as $name ) {
				if ( isset( $wanted[ self::plain( $name ) ] ) ) {
					return $key;
				}
			}
		}
		return '';
	}

	/**
	 * A name as it is compared: lower case, one space between words.
	 *
	 * @param mixed $name
	 */
	private static function plain( $name ): string {
		if ( ! is_string( $name ) ) {
			return '';
		}
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}
}
