<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Terms read from WordPress.
 *
 * One job: answer the SubjectTermProvider questions with WordPress's own term functions
 * (get_terms, get_term_by, get_ancestors). It only reads: it never creates, renames, moves
 * or deletes a term and never files a memory.
 */
final class WordPressSubjectTermProvider implements SubjectTermProvider {

	/** The most terms one list reads (a list is drawn 48 to a page). */
	private const MAX_TERMS = 1000;

	private TaxonomyRepository $taxonomies;

	public function __construct( TaxonomyRepository $taxonomies ) {
		$this->taxonomies = $taxonomies;
	}

	public function supports( string $taxonomy ): bool {
		return isset( $this->taxonomies->approved()[ $taxonomy ] );
	}

	public function words( string $taxonomy ): array {
		$object = get_taxonomy( $taxonomy );
		return array(
			'one'  => $object ? mb_strtolower( (string) $object->labels->singular_name ) : $taxonomy,
			'many' => $object ? mb_strtolower( (string) $object->labels->name ) : $taxonomy,
		);
	}

	public function children( string $taxonomy, int $parent_id ): array {
		return $this->read(
			$taxonomy,
			array( 'parent' => max( 0, $parent_id ) )
		);
	}

	public function descendants( string $taxonomy, int $parent_id ): array {
		return $this->read(
			$taxonomy,
			$parent_id > 0 ? array( 'child_of' => $parent_id ) : array()
		);
	}

	public function find( string $taxonomy, int $term_id ): ?SubjectTerm {
		if ( $term_id < 1 || ! $this->supports( $taxonomy ) ) {
			return null;
		}
		$term = get_term( $term_id, $taxonomy );
		return $term instanceof \WP_Term ? self::from_term( $term ) : null;
	}

	public function find_by_slug( string $taxonomy, string $slug ): ?SubjectTerm {
		if ( '' === $slug || ! $this->supports( $taxonomy ) ) {
			return null;
		}
		$term = get_term_by( 'slug', $slug, $taxonomy );
		return $term instanceof \WP_Term ? self::from_term( $term ) : null;
	}

	public function trail( SubjectTerm $term, int $stop_at ): ?array {
		$trail = array();
		$found = 0 === $stop_at;
		// get_ancestors() answers nearest first; the trail reads top first.
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
			if ( (int) $ancestor_id === $stop_at ) {
				$found = true;
				break;
			}
			$ancestor = $this->find( $term->taxonomy, (int) $ancestor_id );
			if ( $ancestor ) {
				array_unshift( $trail, $ancestor );
			}
		}
		return $found ? $trail : null;
	}

	/**
	 * @param array<string,mixed> $where
	 * @return SubjectTerm[]
	 */
	private function read( string $taxonomy, array $where ): array {
		if ( ! $this->supports( $taxonomy ) ) {
			return array();
		}
		$terms = get_terms(
			array_merge(
				array(
					'taxonomy'               => $taxonomy,
					'hide_empty'             => false,
					'number'                 => self::MAX_TERMS,
					'update_term_meta_cache' => false,
				),
				$where
			)
		);
		$found = array_map( array( self::class, 'from_term' ), is_array( $terms ) ? array_values( $terms ) : array() );

		// "1937 National Jamboree" before "1950 National Jamboree" before "National Jamboree 2".
		usort( $found, static fn( SubjectTerm $a, SubjectTerm $b ): int => strnatcasecmp( $a->name, $b->name ) );
		return $found;
	}

	private static function from_term( \WP_Term $term ): SubjectTerm {
		return new SubjectTerm(
			(string) $term->taxonomy,
			(int) $term->term_id,
			(string) $term->slug,
			(string) $term->name,
			(int) $term->parent,
			trim( wp_strip_all_tags( (string) $term->description ) )
		);
	}
}
