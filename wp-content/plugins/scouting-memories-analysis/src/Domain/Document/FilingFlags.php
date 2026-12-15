<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Packs how one memory is filed into two small numbers.
 *
 * One job: "coverage" has one bit per taxonomy the memory has a term in; "disagreements"
 * has two bits per place or year, saying how the term and the memory's own setting differ
 * (see FilingComparison). Both are kept per memory so the reports can count and list
 * without reading every memory again.
 */
final class FilingFlags {

	/**
	 * @param array<string,string[]> $terms Taxonomy => the memory's terms.
	 * @param array<string,int>      $bits  Taxonomy => its bit.
	 */
	public static function coverage( array $terms, array $bits ): int {
		$flags = 0;
		foreach ( $bits as $taxonomy => $bit ) {
			if ( ! empty( $terms[ $taxonomy ] ) ) {
				$flags |= $bit;
			}
		}
		return $flags;
	}

	/**
	 * @param array<string,string[]> $settings   Taxonomy => the values of the memory's setting.
	 * @param array<string,string[]> $term_names Taxonomy => the names of the memory's terms.
	 * @param string[]               $compared   The taxonomies to compare, in their fixed order.
	 */
	public static function disagreements( array $settings, array $term_names, array $compared ): int {
		$flags = 0;
		foreach ( array_values( $compared ) as $position => $taxonomy ) {
			$flags |= FilingComparison::place( FilingComparison::compare( $settings[ $taxonomy ] ?? array(), $term_names[ $taxonomy ] ?? array() ), $position );
		}
		return $flags;
	}
}
