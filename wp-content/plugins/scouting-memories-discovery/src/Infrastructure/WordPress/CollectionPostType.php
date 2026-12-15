<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The "Discovery Collection" post type.
 *
 * One job: tell WordPress the type exists. A collection uses WordPress's own parts and
 * nothing is stored twice: the title is the card title, the excerpt the card text, the
 * featured image the card picture, the parent the card it sits under, the order its place,
 * and draft or published whether visitors see it.
 */
final class CollectionPostType {

	public const NAME = 'sm_collection';

	/** The first part of every collection address: /explore/... */
	public const SLUG = 'explore';

	public const CAPABILITY_TYPE = array( 'sm_collection', 'sm_collections' );

	/** The shared dashboard menu the collections are listed under. */
	public const MENU = 'scouting-memories';

	public function register(): void {
		register_post_type(
			self::NAME,
			array(
				'labels'              => array(
					'name'                  => __( 'Discovery Collections', 'scouting-memories-discovery' ),
					'singular_name'         => __( 'Discovery Collection', 'scouting-memories-discovery' ),
					'menu_name'             => __( 'Scouting Discovery', 'scouting-memories-discovery' ),
					'all_items'             => __( 'Discovery Collections', 'scouting-memories-discovery' ),
					'add_new'               => __( 'Add Collection', 'scouting-memories-discovery' ),
					'add_new_item'          => __( 'Add Collection', 'scouting-memories-discovery' ),
					'edit_item'             => __( 'Edit Collection', 'scouting-memories-discovery' ),
					'new_item'              => __( 'New Collection', 'scouting-memories-discovery' ),
					'view_item'             => __( 'View Collection', 'scouting-memories-discovery' ),
					'search_items'          => __( 'Search Collections', 'scouting-memories-discovery' ),
					'not_found'             => __( 'No collections yet.', 'scouting-memories-discovery' ),
					'not_found_in_trash'    => __( 'No collections in the Trash.', 'scouting-memories-discovery' ),
					'parent_item_colon'     => __( 'Sits under:', 'scouting-memories-discovery' ),
					'attributes'            => __( 'Its place among the cards', 'scouting-memories-discovery' ),
					'featured_image'        => __( 'Card picture', 'scouting-memories-discovery' ),
					'set_featured_image'    => __( 'Set card picture', 'scouting-memories-discovery' ),
					'remove_featured_image' => __( 'Remove card picture', 'scouting-memories-discovery' ),
					'use_featured_image'    => __( 'Use as card picture', 'scouting-memories-discovery' ),
					'archives'              => __( 'Explore', 'scouting-memories-discovery' ),
				),
				'public'              => true,
				'publicly_queryable'  => true,
				'show_ui'             => true,
				// Not in REST, which also means the plain edit screen and not the block editor:
				// there the settings boxes sat in a closed drawer at the foot of the page,
				// where nobody would look for them. Nothing here needs REST.
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'hierarchical'        => true,
				'has_archive'         => self::SLUG,
				'rewrite'             => array(
					'slug'       => self::SLUG,
					'with_front' => false,
				),
				// Listed under the shared "Scouting Memories" menu (shared contract, section 14).
				'show_in_menu'        => self::MENU,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes', 'revisions' ),
				'capability_type'     => self::CAPABILITY_TYPE,
				'map_meta_cap'        => true,
			)
		);
	}
}
