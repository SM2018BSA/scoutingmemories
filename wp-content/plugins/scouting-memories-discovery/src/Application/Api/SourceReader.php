<?php
namespace ScoutingMemories\Discovery\Application\Api;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TaxonomyRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes a "source" as the shared contract spells it (section 5.6):
 *
 *   terms        [ { taxonomy, slug } ]   slug '' = the taxonomy's own top level; the taxonomy may
 *                                         also be lodge, camp, council or state (one name)
 *   match        'any' | 'all'
 *   entity_type  '' | 'lodge' | 'camp' | 'council'
 *
 * One job: turn such an array, which comes from another plugin and is trusted for nothing,
 * into checked term numbers, and turn a collection's settings back into such an array. Terms
 * cross the boundary by taxonomy and slug, never by number. It only reads.
 */
final class SourceReader {

	public function __construct( private TaxonomyRepository $taxonomies ) {}

	/**
	 * @param mixed $source
	 * @return array{terms:array<string,int[]>,whole:string[],skipped:array<int,array{taxonomy:string,slug:string}>,all:bool,entity_type:string}
	 *         terms: taxonomy => term ids that are real; whole: taxonomies named with an
	 *         empty slug; skipped: what named nothing real or nothing a collection may use.
	 */
	public function read( $source ): array {
		$source   = is_array( $source ) ? $source : array();
		// Any taxonomy of memories a collection may use, the place taxonomies included: a term
		// that exists is kept. Only what is not on the site is skipped.
		$approved = $this->taxonomies->source_taxonomies();
		$out      = array(
			'terms'       => array(),
			'whole'       => array(),
			'skipped'     => array(),
			'all'         => 'all' === ( $source['match'] ?? '' ),
			'entity_type' => '',
		);

		$entity_type = $source['entity_type'] ?? '';
		if ( is_string( $entity_type ) && in_array( $entity_type, Config::entity_type_names(), true ) ) {
			$out['entity_type'] = $entity_type;
		}

		foreach ( array_slice( (array) ( $source['terms'] ?? array() ), 0, CollectionDefinition::CURATED_MAX ) as $row ) {
			$taxonomy = is_array( $row ) && is_string( $row['taxonomy'] ?? null ) ? sanitize_key( $row['taxonomy'] ) : '';
			$slug     = is_array( $row ) && is_string( $row['slug'] ?? null ) ? sanitize_title( $row['slug'] ) : '';
			if ( '' === $taxonomy ) {
				continue;
			}
			if ( ! isset( $approved[ $taxonomy ] ) ) {
				$out['skipped'][] = compact( 'taxonomy', 'slug' );
				continue;
			}
			if ( '' === $slug ) {
				$out['whole'][ $taxonomy ] = $taxonomy;
				continue;
			}
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$out['terms'][ $taxonomy ][ (int) $term->term_id ] = (int) $term->term_id;
			} else {
				$out['skipped'][] = compact( 'taxonomy', 'slug' );
			}
		}
		$out['terms'] = array_map( 'array_values', $out['terms'] );
		$out['whole'] = array_values( $out['whole'] );

		return $out;
	}

	/**
	 * The "only memories that have" rows of a source (contract 1.3.0): three at most, each a
	 * taxonomy, a term by its slug ('*' = any term of the taxonomy) and has / has not.
	 *
	 * @param mixed $source
	 * @return array{rows:array<int,array{taxonomy:string,term_id:int,has:bool}>,skipped:array<int,array{taxonomy:string,slug:string}>}
	 */
	public function conditions( $source ): array {
		$allowed = $this->taxonomies->condition_taxonomies();
		$out     = array(
			'rows'    => array(),
			'skipped' => array(),
		);
		$given   = is_array( $source ) && is_array( $source['conditions'] ?? null ) ? $source['conditions'] : array();
		foreach ( array_slice( $given, 0, CollectionDefinition::CONDITIONS_MAX ) as $row ) {
			$taxonomy = is_array( $row ) && is_string( $row['taxonomy'] ?? null ) ? sanitize_key( $row['taxonomy'] ) : '';
			$slug     = is_array( $row ) && is_string( $row['slug'] ?? null ) ? trim( $row['slug'] ) : '';
			if ( '' === $taxonomy ) {
				continue;
			}
			$term_id = 0;
			if ( '*' !== $slug ) {
				$term    = isset( $allowed[ $taxonomy ] ) && '' !== $slug ? get_term_by( 'slug', sanitize_title( $slug ), $taxonomy ) : false;
				$term_id = $term instanceof \WP_Term ? (int) $term->term_id : 0;
			}
			if ( ! isset( $allowed[ $taxonomy ] ) || ( '*' !== $slug && $term_id < 1 ) ) {
				$out['skipped'][] = compact( 'taxonomy', 'slug' );
				continue;
			}
			$out['rows'][] = array(
				'taxonomy' => $taxonomy,
				'term_id'  => $term_id,
				'has'      => ! array_key_exists( 'has', $row ) || ! empty( $row['has'] ),
			);
		}
		return $out;
	}

	/**
	 * A collection's settings as a source.
	 *
	 * @return array{terms:array<int,array{taxonomy:string,slug:string}>,match:string,entity_type:string,group_by:string,group_order:string,conditions:array<int,array{taxonomy:string,slug:string,has:bool}>}
	 */
	public function write( CollectionDefinition $collection ): array {
		$terms = array();
		if ( $collection->is_term_directory() ) {
			// A list of terms names the one term it sits under; an empty slug is the top level.
			if ( '' !== $collection->parent_taxonomy ) {
				$terms[] = array(
					'taxonomy' => $collection->parent_taxonomy,
					'slug'     => $this->slug( $collection->parent_taxonomy, $collection->parent_term_id ),
				);
			}
		} else {
			foreach ( $collection->terms as $taxonomy => $term_ids ) {
				foreach ( $term_ids as $term_id ) {
					$slug = $this->slug( (string) $taxonomy, (int) $term_id );
					if ( '' !== $slug ) {
						$terms[] = array(
							'taxonomy' => (string) $taxonomy,
							'slug'     => $slug,
						);
					}
				}
			}
		}
		return array(
			'terms'       => $terms,
			'match'       => CollectionDefinition::MATCH_ALL === $collection->match_mode ? 'all' : 'any',
			'entity_type' => $collection->entity_type,
			'group_by'    => $collection->is( Presentation::GROUPED_DIRECTORY ) ? $collection->group_by : '',
			'group_order' => $collection->group_order,
			'conditions'  => array_map(
				fn( array $condition ): array => array(
					'taxonomy' => $condition['taxonomy'],
					'slug'     => $condition['term_id'] > 0 ? $this->slug( $condition['taxonomy'], $condition['term_id'] ) : '*',
					'has'      => $condition['has'],
				),
				$collection->conditions
			),
		);
	}

	private function slug( string $taxonomy, int $term_id ): string {
		$term = $term_id > 0 ? get_term( $term_id, $taxonomy ) : null;
		return $term instanceof \WP_Term ? (string) $term->slug : '';
	}
}
