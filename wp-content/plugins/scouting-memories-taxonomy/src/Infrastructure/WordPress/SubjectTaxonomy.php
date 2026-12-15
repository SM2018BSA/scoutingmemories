<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The taxonomy sm_subject: the approved historical subjects, in a tree.
 *
 * One job: register the taxonomy exactly as contract section 2 says, and be the only place
 * that makes, renames or removes one of its terms. It never touches a term of any other
 * taxonomy: every call below names sm_subject itself.
 */
final class SubjectTaxonomy {

	public const NAME = Entry::TAXONOMY;

	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	public function register_taxonomy(): void {
		register_taxonomy(
			self::NAME,
			'post',
			array(
				'labels'             => array(
					'name'          => __( 'Subjects', 'scouting-memories-taxonomy' ),
					'singular_name' => __( 'Subject', 'scouting-memories-taxonomy' ),
					'search_items'  => __( 'Search subjects', 'scouting-memories-taxonomy' ),
					'all_items'     => __( 'All subjects', 'scouting-memories-taxonomy' ),
					'parent_item'   => __( 'Wider subject', 'scouting-memories-taxonomy' ),
					'edit_item'     => __( 'Edit subject', 'scouting-memories-taxonomy' ),
					'add_new_item'  => __( 'Add a subject', 'scouting-memories-taxonomy' ),
					'not_found'     => __( 'No subjects yet.', 'scouting-memories-taxonomy' ),
				),
				'description'        => __( 'Approved historical subjects. A subject is made here when a historian approves a dictionary entry.', 'scouting-memories-taxonomy' ),
				'hierarchical'       => true,
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_in_menu'       => false,
				'show_admin_column'  => true,
				'show_in_rest'       => true,
				'rewrite'            => false,
				'query_var'          => false,
				'capabilities'       => array(
					'manage_terms' => 'smt_manage_vocabulary',
					'edit_terms'   => 'smt_manage_vocabulary',
					'delete_terms' => 'smt_manage_vocabulary',
					'assign_terms' => 'smt_apply_classifications',
				),
			)
		);
	}

	/**
	 * The term for an approved entry: made when it is not there yet. Its slug is the entry's key.
	 *
	 * @return array{term_id:int,error:string}
	 */
	public function make_term( string $name, string $slug, int $parent_term_id ): array {
		$known = get_term_by( 'slug', $slug, self::NAME );
		if ( $known instanceof \WP_Term ) {
			return array(
				'term_id' => (int) $known->term_id,
				'error'   => '',
			);
		}
		$made = wp_insert_term(
			$name,
			self::NAME,
			array(
				'slug'   => $slug,
				'parent' => $parent_term_id,
			)
		);
		if ( is_wp_error( $made ) ) {
			return array(
				'term_id' => 0,
				'error'   => $made->get_error_message(),
			);
		}
		return array(
			'term_id' => (int) $made['term_id'],
			'error'   => '',
		);
	}

	/** Keep a term's name and place in the tree in step with its entry. The slug never changes. */
	public function update_term( int $term_id, string $name, int $parent_term_id ): string {
		$term = get_term( $term_id, self::NAME );
		if ( $term instanceof \WP_Term && ( $term->name !== $name || (int) $term->parent !== $parent_term_id ) ) {
			$changed = wp_update_term(
				$term_id,
				self::NAME,
				array(
					'name'   => $name,
					'parent' => $parent_term_id,
				)
			);
			return is_wp_error( $changed ) ? $changed->get_error_message() : '';
		}
		return '';
	}

	/**
	 * Remove a subject's term, only when no memory at all is filed under it and no other
	 * subject sits under it. True when it is gone.
	 */
	public function remove_unused_term( int $term_id ): bool {
		$term = get_term( $term_id, self::NAME );
		if ( ! $term instanceof \WP_Term ) {
			return true;
		}
		if ( $this->link_count( $term_id ) > 0 || get_term_children( $term_id, self::NAME ) ) {
			return false;
		}
		return true === wp_delete_term( $term_id, self::NAME );
	}

	/** How many memories, in any state, are filed under a term. Counted from the links themselves. */
	public function link_count( int $term_id ): int {
		global $wpdb;
		$term = get_term( $term_id, self::NAME );
		if ( ! $term instanceof \WP_Term ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $term->term_taxonomy_id ) );
	}

	public function term_taxonomy_id( int $term_id ): int {
		$term = get_term( $term_id, self::NAME );
		return $term instanceof \WP_Term ? (int) $term->term_taxonomy_id : 0;
	}

	/** The subject term behind a link number, or null when the number belongs to another taxonomy. */
	public function term_by_taxonomy_id( int $term_taxonomy_id ): ?\WP_Term {
		$term = get_term_by( 'term_taxonomy_id', $term_taxonomy_id );
		return ( $term instanceof \WP_Term && self::NAME === $term->taxonomy ) ? $term : null;
	}
}
