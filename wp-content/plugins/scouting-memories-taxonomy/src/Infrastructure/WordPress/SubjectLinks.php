<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The links between memories and subjects: the one change this system makes to existing
 * memories.
 *
 * One job: add or take away a single link between a memory and a term of sm_subject, with
 * WordPress's own functions. It is the only class in the plugin that does so, and it can
 * reach no other taxonomy: the taxonomy is never taken from a caller. It decides nothing;
 * the filing and undo services decide, and they write the log first.
 */
final class SubjectLinks {

	private const TAXONOMY = SubjectTaxonomy::NAME;

	/** Whether the memory is filed under the term right now, read from the database. */
	public function has( int $post_id, int $term_id ): bool {
		$ids = wp_get_object_terms( $post_id, self::TAXONOMY, array( 'fields' => 'ids' ) );
		return is_array( $ids ) && in_array( $term_id, array_map( 'intval', $ids ), true );
	}

	/** File a memory under a subject, leaving every other link of the memory as it is. */
	public function add( int $post_id, int $term_id ): bool {
		if ( ! $this->is_subject( $term_id ) || 'post' !== get_post_type( $post_id ) ) {
			return false;
		}
		$done = wp_add_object_terms( $post_id, array( $term_id ), self::TAXONOMY );
		return ! is_wp_error( $done );
	}

	/** Take a memory out from under a subject, leaving every other link of the memory as it is. */
	public function remove( int $post_id, int $term_id ): bool {
		if ( ! $this->is_subject( $term_id ) ) {
			return false;
		}
		return true === wp_remove_object_terms( $post_id, array( $term_id ), self::TAXONOMY );
	}

	private function is_subject( int $term_id ): bool {
		$term = get_term( $term_id );
		return $term instanceof \WP_Term && self::TAXONOMY === $term->taxonomy;
	}
}
