<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The titles of memories, for the reports.
 *
 * One job: give a report the title and a link for each memory in one page of rows, and
 * never show the title of a memory the person looking may not open. It reads only.
 */
final class MemoryTitles {

	/**
	 * @param int[] $post_ids One page of rows (a few dozen).
	 * @return array<int,array{title:string,url:string,status:string}>
	 */
	public function of( array $post_ids ): array {
		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		if ( ! $post_ids ) {
			return array();
		}
		_prime_post_caches( $post_ids, false, false );

		$command_line = defined( 'WP_CLI' ) && WP_CLI;
		$statuses     = get_post_statuses();
		$out          = array();
		foreach ( $post_ids as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				$out[ $post_id ] = array(
					'title'  => sprintf( 'Memory %d (no longer there)', $post_id ),
					'url'    => '',
					'status' => '',
				);
				continue;
			}
			$may_open = $command_line || current_user_can( 'read_post', $post_id );
			$url      = '';
			if ( ! $command_line && current_user_can( 'edit_post', $post_id ) ) {
				$url = (string) get_edit_post_link( $post_id, 'raw' );
			} elseif ( $may_open && 'publish' === $post->post_status ) {
				$url = (string) get_permalink( $post_id );
			}
			$title           = trim( wp_strip_all_tags( (string) $post->post_title ) );
			$out[ $post_id ] = array(
				'title'  => $may_open ? ( '' === $title ? sprintf( 'Memory %d (no title)', $post_id ) : $title ) : sprintf( 'Memory %d (you may not open it)', $post_id ),
				'url'    => $url,
				'status' => (string) ( $statuses[ $post->post_status ] ?? $post->post_status ),
			);
		}
		return $out;
	}
}
