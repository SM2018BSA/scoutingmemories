<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks WordPress for memories.
 *
 * One job: turn a CollectionQuery into a WP_Query and run it. Every question is for
 * published memories only, never one behind a password, never one the Members plugin keeps
 * for certain roles, and the site's own access filters stay switched on. It only reads.
 */
final class WordPressQueryAdapter {

	/** The Members plugin's "only these roles may read this" mark on a post. */
	private const MEMBERS_RESTRICTION_KEY = '_members_access_role';

	/** @var array<string,array<int,int[]>> Term links read in this page view, by taxonomy. */
	private array $links = array();

	/** One page of memories. An unbounded question gets an empty answer, never the whole archive. */
	public function memories( CollectionQuery $query ): \WP_Query {
		if ( $query->is_unbounded() ) {
			return new \WP_Query();
		}
		return new \WP_Query( $this->arguments( $query ) );
	}

	/** How many memories match (all pages together). */
	public function count( CollectionQuery $query ): int {
		if ( $query->is_unbounded() ) {
			return 0;
		}
		$arguments                           = $this->arguments( $query->on_page( 1 ) );
		$arguments['posts_per_page']         = 1;
		$arguments['fields']                 = 'ids';
		$arguments['update_post_term_cache'] = false;

		return (int) ( new \WP_Query( $arguments ) )->found_posts;
	}

	/**
	 * The numbers of every memory that matches, all pages together. Only numbers are read.
	 *
	 * @return int[]
	 */
	public function ids( CollectionQuery $query ): array {
		if ( $query->is_unbounded() ) {
			return array();
		}
		$arguments                           = $this->arguments( $query->on_page( 1 ) );
		$arguments['posts_per_page']         = -1;
		$arguments['fields']                 = 'ids';
		$arguments['no_found_rows']          = true;
		$arguments['update_post_term_cache'] = false;
		unset( $arguments['paged'] );

		return array_map( 'intval', (array) ( new \WP_Query( $arguments ) )->posts );
	}

	/**
	 * Which memories carry which term of one taxonomy: term id => the numbers of the posts
	 * that carry it. One short question to the database, asked once per page view; nothing
	 * about who may see a memory is decided here (the caller keeps to the public ones).
	 *
	 * @return array<int,int[]>
	 */
	public function term_links( string $taxonomy ): array {
		if ( isset( $this->links[ $taxonomy ] ) ) {
			return $this->links[ $taxonomy ];
		}
		global $wpdb;
		$this->links[ $taxonomy ] = array();
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a read of the links, kept for the page view.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s",
				$taxonomy
			),
			ARRAY_N
		);
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$this->links[ $taxonomy ][ (int) $row[0] ][] = (int) $row[1];
		}
		return $this->links[ $taxonomy ];
	}

	/** @return array<string,mixed> */
	private function arguments( CollectionQuery $query ): array {
		$tax_query = array( 'relation' => 'AND' );
		foreach ( $query->conditions as $condition ) {
			// "Every one of them": each chosen term must be there. "At least one": one of the
			// chosen terms is enough. A term stands for itself and the terms beneath it (the
			// way WordPress reads a category), so each term of "every one" is its own test.
			$not    = ! empty( $condition['not'] );
			$clause = array( 'relation' => ( $condition['all'] || $not ) ? 'AND' : 'OR' );
			foreach ( $condition['terms'] as $taxonomy => $term_ids ) {
				foreach ( $condition['all'] ? array_chunk( $term_ids, 1 ) : array( $term_ids ) as $terms ) {
					$clause[] = array(
						'taxonomy'         => $taxonomy,
						'field'            => 'term_id',
						'terms'            => $terms,
						'operator'         => $not ? 'NOT IN' : 'IN',
						'include_children' => true,
					);
				}
			}
			// "Filed under anything in this taxonomy."
			if ( '' !== (string) ( $condition['any_of'] ?? '' ) ) {
				$clause[] = array(
					'taxonomy' => (string) $condition['any_of'],
					'operator' => $not ? 'NOT EXISTS' : 'EXISTS',
				);
			}
			if ( count( $clause ) > 1 ) {
				$tax_query[] = $clause;
			}
		}

		$arguments = array(
			'post_type'              => 'post',
			'post_status'            => 'publish',
			'has_password'           => false,
			'ignore_sticky_posts'    => true,
			'posts_per_page'         => $query->per_page,
			'paged'                  => $query->page,
			'suppress_filters'       => false,
			// The card reads what it needs post by post. Nothing loads every found post's
			// meta in one go: a memory's meta can hold the whole text of its PDF.
			'update_post_meta_cache' => false,
			'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one NOT EXISTS test.
				array(
					'key'     => self::MEMBERS_RESTRICTION_KEY,
					'compare' => 'NOT EXISTS',
				),
			),
		);

		if ( count( $tax_query ) > 1 ) {
			$arguments['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- indexed term relationships.
		}
		if ( $query->post_ids ) {
			$arguments['post__in'] = $query->post_ids;
		}

		switch ( $query->order ) {
			case CollectionDefinition::ORDER_OLDEST:
				$arguments['orderby'] = 'date';
				$arguments['order']   = 'ASC';
				break;
			case CollectionDefinition::ORDER_ALPHABETICAL:
				$arguments['orderby'] = 'title';
				$arguments['order']   = 'ASC';
				break;
			default:
				$arguments['orderby'] = 'date';
				$arguments['order']   = 'DESC';
		}

		return $arguments;
	}
}
