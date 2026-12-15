<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The numbered page links under a list.
 *
 * One job: print them. On the 2026 theme they are the theme's own page boxes
 * (scouting_memories_2026_pagination), the same ones every list of memories ends with; on
 * another theme, WordPress's plain page links. The links keep the search box's choices.
 */
final class Pagination {

	/** Page links for a list of memories. */
	public static function for_query( \WP_Query $query ): void {
		if ( $query->max_num_pages < 2 ) {
			return;
		}
		if ( function_exists( 'scouting_memories_2026_pagination' ) ) {
			scouting_memories_2026_pagination( $query );
			return;
		}
		echo wp_kses_post(
			(string) paginate_links(
				array(
					'base'    => str_replace( '999999999', '%#%', get_pagenum_link( 999999999, false ) ),
					'current' => max( 1, (int) get_query_var( 'paged' ) ),
					'total'   => (int) $query->max_num_pages,
					'type'    => 'list',
				)
			)
		);
	}

	/** Page links for a list that is not a WordPress query (lodges, camps, councils). */
	public static function for_pages( int $pages ): void {
		$carrier                = new \WP_Query();
		$carrier->max_num_pages = $pages;
		self::for_query( $carrier );
	}
}
