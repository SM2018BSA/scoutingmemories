<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds collections.
 *
 * One job: turn collection posts into CollectionDefinition objects: one by id, the published
 * ones under a parent (in the administrator's order), and a collection's chain of parents.
 * Read-only.
 */
final class CollectionRepository {

	/** How deep a chain of parents is followed (also stops a loop, should one ever be stored). */
	public const MAX_DEPTH = 10;

	/** The most cards one grid shows. */
	private const MAX_CHILDREN = 100;

	/** The most collections the dashboard screens read. */
	public const MAX_COLLECTIONS = 500;

	/** Every state a collection can be in, except the Trash. */
	public const LIVE_STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future' );

	private CollectionMeta $meta;

	/** True while a person who may edit collections previews one that is not published yet. */
	private bool $with_drafts = false;

	public function __construct( CollectionMeta $meta ) {
		$this->meta = $meta;
	}

	/**
	 * For the rest of this page view, collections that are not published yet count as if
	 * they were: a draft's preview shows the drafts under it and borrows from the drafts
	 * above it. Only ever switched on after the person's right to edit was checked.
	 */
	public function show_drafts(): void {
		$this->with_drafts = true;
	}

	public function showing_drafts(): bool {
		return $this->with_drafts;
	}

	public function find( int $id ): ?CollectionDefinition {
		$post = $id > 0 ? get_post( $id ) : null;
		return $post instanceof \WP_Post ? $this->from_post( $post ) : null;
	}

	public function from_post( \WP_Post $post ): ?CollectionDefinition {
		if ( CollectionPostType::NAME !== $post->post_type ) {
			return null;
		}
		$definition = CollectionDefinition::from_array( $this->meta->read( $post ), Config::entity_type_names() );

		/**
		 * A collection's settings, after they were read and checked.
		 *
		 * @param CollectionDefinition $definition The checked settings.
		 * @param \WP_Post             $post       The collection.
		 */
		$filtered = apply_filters( 'sm_discovery_collection_definition', $definition, $post );

		// A filter may adjust the settings, but only by handing back another checked object.
		return $filtered instanceof CollectionDefinition ? $filtered : $definition;
	}

	/**
	 * The published collections placed under a parent (0 = the top level), in order. In a
	 * preview (see show_drafts) the ones not published yet are among them.
	 *
	 * @return \WP_Post[]
	 */
	public function published_children( int $parent_id ): array {
		return get_posts(
			array(
				'post_type'        => CollectionPostType::NAME,
				'post_status'      => $this->with_drafts ? array( 'publish', 'draft', 'pending', 'future' ) : 'publish',
				'post_parent'      => $parent_id,
				'has_password'     => false,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'numberposts'      => self::MAX_CHILDREN,
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * The published collections an administrator placed in a group of cards, in order,
	 * wherever they sit in the tree.
	 *
	 * @return \WP_Post[]
	 */
	public function published_in_group( string $group ): array {
		if ( '' === $group ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'        => CollectionPostType::NAME,
				'post_status'      => 'publish',
				'has_password'     => false,
				'meta_key'         => CollectionMeta::HOME_GROUP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of collections.
				'meta_value'       => $group, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'numberposts'      => self::MAX_CHILDREN,
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * Every collection that is not in the Trash, whatever its state, in order. For the
	 * dashboard screens and for working out which collections a change touches.
	 *
	 * @param string[] $statuses
	 * @return \WP_Post[]
	 */
	public function all( array $statuses = self::LIVE_STATUSES ): array {
		return get_posts(
			array(
				'post_type'        => CollectionPostType::NAME,
				'post_status'      => $statuses,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'numberposts'      => self::MAX_COLLECTIONS,
				'suppress_filters' => true,
			)
		);
	}

	/**
	 * The collections placed straight under a parent (0 = the top level), whatever their
	 * state (never the Trash), in order.
	 *
	 * @return \WP_Post[]
	 */
	public function children( int $parent_id ): array {
		return get_posts(
			array(
				'post_type'        => CollectionPostType::NAME,
				'post_status'      => self::LIVE_STATUSES,
				'post_parent'      => $parent_id,
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'numberposts'      => self::MAX_COLLECTIONS,
				'suppress_filters' => true,
			)
		);
	}

	/**
	 * Every published collection a visitor can reach by cards from the Explore page, top
	 * level first, each with the collections above it already in the list.
	 *
	 * @return \WP_Post[]
	 */
	public function published_tree( int $parent_id = 0, int $depth = 0 ): array {
		if ( $depth >= self::MAX_DEPTH ) {
			return array();
		}
		$found = array();
		foreach ( $this->published_children( $parent_id ) as $child ) {
			$found[] = $child;
			$found   = array_merge( $found, $this->published_tree( $child->ID, $depth + 1 ) );
		}
		return $found;
	}

	/**
	 * A collection's parents, from the top one down to its own parent. Only published
	 * parents count: a page under an unpublished one does not borrow from it (in a preview,
	 * see show_drafts, the ones not published yet count too).
	 *
	 * @return \WP_Post[]
	 */
	public function ancestors( \WP_Post $post ): array {
		$chain = array();
		$seen  = array( $post->ID => true );
		$next  = (int) $post->post_parent;

		while ( $next > 0 && ! isset( $seen[ $next ] ) && count( $chain ) < self::MAX_DEPTH ) {
			$seen[ $next ] = true;
			$parent        = get_post( $next );
			if ( ! $parent instanceof \WP_Post || CollectionPostType::NAME !== $parent->post_type || ! ( 'publish' === $parent->post_status || ( $this->with_drafts && in_array( $parent->post_status, array( 'draft', 'pending', 'future' ), true ) ) ) ) {
				break;
			}
			array_unshift( $chain, $parent );
			$next = (int) $parent->post_parent;
		}
		return $chain;
	}
}
