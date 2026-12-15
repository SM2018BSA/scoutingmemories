<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compares the two places a memory's State, Council, Camp, Lodge and years are kept.
 *
 * The site keeps each of them twice: as a term (what the lists and search read) and as a
 * setting of the memory (what the memory's own page shows). One job: say, for one of them,
 * whether the two copies agree. Nothing is repaired; this only reports.
 */
final class FilingComparison {

	public const SAME         = 0;
	public const SETTING_ONLY = 1; // The setting has a value, but there is no term.
	public const TERM_ONLY    = 2; // There is a term, but the setting is empty.
	public const DIFFERENT    = 3; // Both are there and they do not say the same.

	/** How many bits one comparison takes in the stored flags. */
	public const BITS = 2;

	/**
	 * @param string[] $setting Values of the memory's setting.
	 * @param string[] $terms   Names of the memory's terms.
	 */
	public static function compare( array $setting, array $terms ): int {
		$setting = self::clean( $setting );
		$terms   = self::clean( $terms );

		if ( ! $setting && ! $terms ) {
			return self::SAME;
		}
		if ( $setting && ! $terms ) {
			return self::SETTING_ONLY;
		}
		if ( $terms && ! $setting ) {
			return self::TERM_ONLY;
		}
		return $setting === $terms ? self::SAME : self::DIFFERENT;
	}

	/** One comparison's result, read back out of the stored flags. */
	public static function at( int $flags, int $position ): int {
		return ( $flags >> ( $position * self::BITS ) ) & 3;
	}

	/** One comparison's result, placed in the stored flags. */
	public static function place( int $result, int $position ): int {
		return $result << ( $position * self::BITS );
	}

	/** @return array<int,string> Result => the words a person reads. */
	public static function labels(): array {
		return array(
			self::SETTING_ONLY => 'The setting has a value, but the memory has no term',
			self::TERM_ONLY    => 'The memory has a term, but the setting is empty',
			self::DIFFERENT    => 'The setting and the term say different things',
		);
	}

	/**
	 * Lower case, trimmed, no empty values, each once, in order.
	 *
	 * @param string[] $values
	 * @return string[]
	 */
	private static function clean( array $values ): array {
		$out = array();
		foreach ( $values as $value ) {
			$value = mb_strtolower( trim( (string) $value ), 'UTF-8' );
			if ( '' !== $value ) {
				$out[ $value ] = true;
			}
		}
		$out = array_map( 'strval', array_keys( $out ) );
		sort( $out, SORT_STRING );
		return $out;
	}
}
