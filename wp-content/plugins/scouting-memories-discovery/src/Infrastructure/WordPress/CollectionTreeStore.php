<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where each collection sits in the tree, read and written.
 *
 * One job: read every collection's parent, position and address name, and write a new parent
 * and position for the ones that move. Only those two values are ever written, and only on
 * rows of this plugin's own post type: a collection's title, text, settings, address name,
 * state and dates are left exactly as they were. Collections in the Trash are not part of
 * the tree.
 */
final class CollectionTreeStore {

	public function __construct( private CollectionRepository $collections ) {}

	/**
	 * Every collection that is not in the Trash, in the order the tree shows them.
	 *
	 * @return array<int,array{parent:int,order:int,slug:string,title:string,status:string}> Collection number => its place.
	 */
	public function nodes(): array {
		$nodes = array();
		foreach ( $this->collections->all() as $post ) {
			$nodes[ (int) $post->ID ] = array(
				'parent' => (int) $post->post_parent,
				'order'  => (int) $post->menu_order,
				'slug'   => (string) $post->post_name,
				'title'  => (string) $post->post_title,
				'status' => (string) $post->post_status,
			);
		}
		return $nodes;
	}

	/**
	 * Writes the new places.
	 *
	 * @param array<int,array{parent:int,order:int}> $changes Collection number => its new parent and position.
	 * @return int How many collections were moved.
	 */
	public function apply( array $changes ): int {
		global $wpdb;

		$moved = 0;
		foreach ( $changes as $id => $place ) {
			$written = $wpdb->update(
				$wpdb->posts,
				array(
					'post_parent' => (int) $place['parent'],
					'menu_order'  => (int) $place['order'],
				),
				array(
					'ID'        => (int) $id,
					'post_type' => CollectionPostType::NAME,
				),
				array( '%d', '%d' ),
				array( '%d', '%s' )
			);
			if ( $written ) {
				++$moved;
			}
			clean_post_cache( (int) $id );
		}
		return $moved;
	}
}
