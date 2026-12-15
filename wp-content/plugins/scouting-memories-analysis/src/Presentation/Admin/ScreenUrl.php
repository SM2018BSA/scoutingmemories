<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Addresses inside the Archive Analysis page.
 *
 * One job: build the address of a tab, a page of a report, a phrase or a candidate.
 */
final class ScreenUrl {

	/** @param array<string,string|int> $args For example array( 'report' => 'subjects', 'paged' => 2 ). */
	public static function to( array $args = array() ): string {
		$args = array_filter( $args, static fn( $value ): bool => '' !== (string) $value && 0 !== $value );
		return add_query_arg( array_merge( array( 'page' => ArchiveAnalysisScreen::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The address a cell of a report links to; "" when it links nowhere.
	 *
	 * @param mixed $cell A cell of a report row.
	 */
	public static function of_cell( $cell ): string {
		if ( ! is_array( $cell ) ) {
			return '';
		}
		if ( ! empty( $cell['view'] ) && ! empty( $cell['id'] ) ) {
			return self::to(
				array(
					'view' => (string) $cell['view'],
					'id'   => (int) $cell['id'],
				)
			);
		}
		return (string) ( $cell['url'] ?? '' );
	}

	/** @param mixed $cell A cell of a report row. */
	public static function text_of_cell( $cell ): string {
		return is_array( $cell ) ? (string) ( $cell['text'] ?? '' ) : (string) $cell;
	}
}
