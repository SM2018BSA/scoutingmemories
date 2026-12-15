<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The taxonomies and terms a collection may choose from.
 *
 * One job: find, on this copy of the site, the taxonomies of memories a collection may use
 * (the categories, and the historical subjects when the Taxonomy plugin has registered
 * them), offer their terms to the pickers, and check that a stored choice is still a real
 * one. It registers no taxonomy and never creates, renames or assigns a term.
 *
 * A choice is stored as "taxonomy:term id", for example "category:3". For a list of terms,
 * "taxonomy:0" means the taxonomy's own top level.
 */
final class TaxonomyRepository {

	private const CHOICE = '/^([a-z0-9_-]+):(\d+)$/';

	/**
	 * The taxonomies a collection may choose terms from, by name.
	 *
	 * @return array<string,\WP_Taxonomy>
	 */
	public function approved(): array {
		$names = array();
		foreach ( get_object_taxonomies( 'post', 'objects' ) as $name => $taxonomy ) {
			if ( in_array( $name, Config::reserved_taxonomies(), true ) ) {
				continue;
			}
			// The subject taxonomy is not public by itself (a subject is seen only through a
			// collection), so it is let in by name.
			if ( $taxonomy->public || Config::subject_taxonomy() === $name ) {
				$names[] = (string) $name;
			}
		}

		/**
		 * The taxonomies that may feed a collection (shared contract, section 8).
		 *
		 * @param string[] $names Taxonomy names.
		 */
		$filtered = apply_filters( 'sm_discovery_approved_taxonomies', $names );

		// Whatever a filter returns, only real taxonomies of memories are kept.
		$approved = array();
		foreach ( is_array( $filtered ) ? $filtered : $names as $name ) {
			$taxonomy = is_string( $name ) && is_object_in_taxonomy( 'post', $name ) ? get_taxonomy( $name ) : false;
			if ( $taxonomy instanceof \WP_Taxonomy ) {
				$approved[ $name ] = $taxonomy;
			}
		}
		return $approved;
	}

	/**
	 * What the "Categories to show" picker offers for the words typed so far, grouped by
	 * taxonomy, in the form the picker reads. A taxonomy with more terms than the limit is
	 * searched, never listed whole.
	 *
	 * @return array<int,array{text:string,children:array<int,array<string,mixed>>}>
	 */
	public function search( string $words ): array {
		$groups = array();
		foreach ( $this->approved() as $name => $taxonomy ) {
			$children = $this->matching_terms( $name, $words );
			if ( $children ) {
				$groups[] = array(
					'text'     => (string) $taxonomy->labels->name,
					'children' => $children,
				);
			}
		}
		return $groups;
	}

	/**
	 * What the "List the subjects under" picker offers: for each taxonomy its own top level,
	 * and, where terms can sit under terms, every term.
	 *
	 * @return array<int,array{text:string,children:array<int,array<string,mixed>>}>
	 */
	public function search_parents( string $words ): array {
		$groups = array();
		foreach ( $this->approved() as $name => $taxonomy ) {
			$children = array();
			$top      = $this->top_level_label( $taxonomy );
			if ( '' === $words || false !== stripos( $top, $words ) ) {
				$children[] = array(
					'id'   => $name . ':0',
					'text' => $top,
				);
			}
			if ( $taxonomy->hierarchical ) {
				$children = array_merge( $children, $this->matching_terms( $name, $words ) );
			}
			if ( $children ) {
				$groups[] = array(
					'text'     => (string) $taxonomy->labels->name,
					'children' => $children,
				);
			}
		}
		return $groups;
	}

	/**
	 * The words shown for stored choices: "category:3" => "History".
	 *
	 * @param array<int|string,mixed> $choices
	 * @return array<string,string>
	 */
	public function labels( array $choices ): array {
		$approved = $this->source_taxonomies();
		$labels   = array();
		foreach ( $choices as $choice ) {
			if ( ! is_string( $choice ) || ! preg_match( self::CHOICE, $choice, $parts ) || ! isset( $approved[ $parts[1] ] ) ) {
				continue;
			}
			if ( '0' === $parts[2] ) {
				$labels[ $choice ] = $this->top_level_label( $approved[ $parts[1] ] );
				continue;
			}
			$term = get_term( (int) $parts[2], $parts[1] );
			if ( $term instanceof \WP_Term ) {
				$labels[ $choice ] = $this->path( $term );
			}
		}
		return $labels;
	}

	/**
	 * Stored choices with everything that is not a real term of a taxonomy a source may name taken out.
	 *
	 * @param mixed $value
	 * @return string[]
	 */
	public function clean_choices( $value ): array {
		$clean = array();
		foreach ( $this->terms_of( (array) $value ) as $taxonomy => $term_ids ) {
			foreach ( $term_ids as $term_id ) {
				$clean[] = $taxonomy . ':' . $term_id;
			}
		}
		return $clean;
	}

	/**
	 * Stored choices as taxonomy => term ids, checked against the site as it is now.
	 *
	 * @param array<int|string,mixed> $choices
	 * @return array<string,int[]>
	 */
	public function terms_of( array $choices ): array {
		$approved = $this->source_taxonomies();
		$terms    = array();
		foreach ( $choices as $choice ) {
			if ( ! is_string( $choice ) || ! preg_match( self::CHOICE, $choice, $parts ) ) {
				continue;
			}
			$term_id = (int) $parts[2];
			if ( $term_id > 0 && isset( $approved[ $parts[1] ] ) && term_exists( $term_id, $parts[1] ) ) {
				$terms[ $parts[1] ][ $term_id ] = $term_id;
			}
		}
		return array_map( 'array_values', $terms );
	}

	/**
	 * The stored "list the terms under" choice, checked: the taxonomy and the term the list
	 * sits under (0 = the top level). Null when it names nothing real.
	 *
	 * @param mixed $choice
	 * @return array{taxonomy:string,term_id:int}|null
	 */
	public function parent_of( $choice ): ?array {
		if ( ! is_string( $choice ) || ! preg_match( self::CHOICE, $choice, $parts ) || ! isset( $this->approved()[ $parts[1] ] ) ) {
			return null;
		}
		$term_id = (int) $parts[2];
		if ( $term_id > 0 && ! term_exists( $term_id, $parts[1] ) ) {
			return null;
		}
		return array(
			'taxonomy' => $parts[1],
			'term_id'  => $term_id,
		);
	}

	/**
	 * The taxonomies an "only memories that have" row may name: the ones a collection may
	 * choose terms from, and the place taxonomies (state, council, camp, lodge).
	 *
	 * @return array<string,\WP_Taxonomy>
	 */
	public function condition_taxonomies(): array {
		$found = $this->approved();
		foreach ( Config::entity_type_names() as $name ) {
			$taxonomy = is_object_in_taxonomy( 'post', $name ) ? get_taxonomy( $name ) : false;
			if ( $taxonomy instanceof \WP_Taxonomy ) {
				$found[ $name ] = $taxonomy;
			}
		}
		return $found;
	}

	/**
	 * The taxonomies whose terms a collection may show the memories of ("Categories to
	 * show", and a source sent by another plugin): every taxonomy a memory carries that a
	 * collection may use, the place taxonomies included. So one lodge, camp, council or state
	 * can be a collection's source (shared contract, 5.6).
	 *
	 * @return array<string,\WP_Taxonomy>
	 */
	public function source_taxonomies(): array {
		return $this->condition_taxonomies();
	}

	/**
	 * A stored "only memories that have" choice, checked: the taxonomy and the term
	 * (0 = any term of the taxonomy). Null when it names nothing real.
	 *
	 * @param mixed $choice "taxonomy:term id", or "taxonomy:0" for any term.
	 * @return array{taxonomy:string,term_id:int}|null
	 */
	public function condition_of( $choice ): ?array {
		if ( ! is_string( $choice ) || ! preg_match( self::CHOICE, $choice, $parts ) || ! isset( $this->condition_taxonomies()[ $parts[1] ] ) ) {
			return null;
		}
		$term_id = (int) $parts[2];
		if ( $term_id > 0 && ! term_exists( $term_id, $parts[1] ) ) {
			return null;
		}
		return array(
			'taxonomy' => $parts[1],
			'term_id'  => $term_id,
		);
	}

	/**
	 * The same choice, cleaned for saving.
	 *
	 * @param mixed $value
	 */
	public function clean_condition( $value ): string {
		$condition = $this->condition_of( $value );
		return $condition ? $condition['taxonomy'] . ':' . $condition['term_id'] : '';
	}

	/**
	 * The same choice, cleaned for saving: itself when real, nothing otherwise.
	 *
	 * @param mixed $value
	 */
	public function clean_parent( $value ): string {
		$parent = $this->parent_of( $value );
		return $parent ? $parent['taxonomy'] . ':' . $parent['term_id'] : '';
	}

	/**
	 * A taxonomy's terms that match the words, as picker rows. A taxonomy with more terms
	 * than the limit shows a line asking for a few letters until some are typed.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function matching_terms( string $taxonomy, string $words ): array {
		$total = (int) wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		if ( $total < 1 ) {
			// The subjects are always named in the picker, so it is plain that they are offered
			// even before a historian has approved the first one.
			if ( '' === $words && Config::subject_taxonomy() === $taxonomy ) {
				return array(
					array(
						'id'       => '',
						'text'     => __( 'No subjects have been approved yet.', 'scouting-memories-discovery' ),
						'disabled' => true,
					),
				);
			}
			return array();
		}
		$large = $total > Config::max_terms_in_picker();
		if ( $large && '' === $words ) {
			return array(
				array(
					'id'       => '',
					/* translators: %s: a number. */
					'text'     => sprintf( __( 'Type a few letters to search the %s names here.', 'scouting-memories-discovery' ), number_format_i18n( $total ) ),
					'disabled' => true,
				),
			);
		}

		$arguments = array(
			'taxonomy'               => $taxonomy,
			'hide_empty'             => false,
			'orderby'                => 'name',
			'number'                 => $large ? Config::picker_search_limit() : 0,
			'update_term_meta_cache' => false,
		);
		if ( '' !== $words ) {
			$arguments['search'] = $words;
		}
		$terms = get_terms( $arguments );

		$rows = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$rows[] = array(
				'id'   => $taxonomy . ':' . $term->term_id,
				'text' => $this->path( $term ),
			);
		}
		return $rows;
	}

	/** A term's name with the names above it: "National Jamborees › 1937 National Jamboree". */
	private function path( \WP_Term $term ): string {
		$names = array( $term->name );
		if ( is_taxonomy_hierarchical( $term->taxonomy ) ) {
			foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
				$ancestor = get_term( (int) $ancestor_id, $term->taxonomy );
				if ( $ancestor instanceof \WP_Term ) {
					array_unshift( $names, $ancestor->name );
				}
			}
		}
		return implode( ' › ', $names );
	}

	private function top_level_label( \WP_Taxonomy $taxonomy ): string {
		/* translators: %s: the taxonomy's name for many, such as subjects or categories. */
		return sprintf( __( 'All %s (the top level)', 'scouting-memories-discovery' ), mb_strtolower( (string) $taxonomy->labels->name ) );
	}
}
