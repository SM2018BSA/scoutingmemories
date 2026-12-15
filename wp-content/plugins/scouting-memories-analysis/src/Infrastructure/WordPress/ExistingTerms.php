<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the terms the site already has, to compare a candidate with them.
 *
 * One job: SELECT statements over WordPress's own term tables. It never writes a term or a
 * link. Lists of post numbers go in pieces of 500 at most.
 */
final class ExistingTerms {

	/**
	 * The existing terms that hold most of some memories.
	 *
	 * @param int[]    $post_ids
	 * @param string[] $taxonomies
	 * @return array<int,array{taxonomy:string,name:string,slug:string,memories:int,shared:int}> Most shared first. "memories" is WordPress's own count of published memories under the term.
	 */
	public function sharing( array $post_ids, array $taxonomies, int $limit = 5 ): array {
		global $wpdb;
		if ( ! $post_ids || ! $taxonomies ) {
			return array();
		}
		$names = implode( ',', array_map( array( Sql::class, 'quote' ), $taxonomies ) );
		$found = array();
		foreach ( Sql::number_pieces( $post_ids ) as $piece ) {
			$statement = Sql::note(
				"SELECT tt.term_taxonomy_id id, tt.taxonomy, t.name, t.slug, tt.count, COUNT(*) shared
				FROM {$wpdb->term_relationships} tr
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE tr.object_id IN (" . implode( ',', $piece ) . ") AND tt.taxonomy IN ({$names})
				GROUP BY tt.term_taxonomy_id"
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers and quoted names.
			foreach ( (array) $wpdb->get_results( $statement ) as $row ) {
				$id = (int) $row->id;
				if ( ! isset( $found[ $id ] ) ) {
					$found[ $id ] = array(
						'taxonomy' => (string) $row->taxonomy,
						'name'     => (string) $row->name,
						'slug'     => (string) $row->slug,
						'memories' => (int) $row->count,
						'shared'   => 0,
					);
				}
				$found[ $id ]['shared'] += (int) $row->shared;
			}
		}
		usort( $found, static fn( array $a, array $b ): int => array( $b['shared'], $a['name'] ) <=> array( $a['shared'], $b['name'] ) );
		return array_slice( $found, 0, max( 1, $limit ) );
	}

	/**
	 * The public memories of a scan that carry a term, or a term under it.
	 *
	 * @param string $slug The term; '' means "any term of $taxonomy".
	 * @return array<int,true> Post numbers as keys.
	 */
	public function public_memories( int $run_id, string $taxonomy, string $slug ): array {
		global $wpdb;
		$wanted = array();
		if ( '' !== $slug ) {
			$term = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			if ( ! $term ) {
				return array();
			}
			$wanted = array_merge( array( (int) $term->term_id ), is_taxonomy_hierarchical( $taxonomy ) ? array_map( 'intval', (array) get_term_children( $term->term_id, $taxonomy ) ) : array() );
		}
		$out = array();
		foreach ( $wanted ? Sql::number_pieces( $wanted ) : array( array() ) as $piece ) {
			$statement = Sql::note(
				'SELECT DISTINCT tr.object_id FROM ' . Schema::table( 'documents' ) . " d
				JOIN {$wpdb->term_relationships} tr ON tr.object_id = d.post_id
				JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				WHERE d.run_id = {$run_id} AND d.is_public = 1 AND tt.taxonomy = " . Sql::quote( $taxonomy ) . ( $piece ? ' AND tt.term_id IN (' . implode( ',', $piece ) . ')' : '' )
			);
			foreach ( (array) $wpdb->get_col( $statement ) as $post_id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
				$out[ (int) $post_id ] = true;
			}
		}
		return $out;
	}

	/**
	 * How many terms each taxonomy has, and how many are in use.
	 *
	 * @param string[] $taxonomies
	 * @return array<string,array{terms:int,used:int}>
	 */
	public function term_counts( array $taxonomies ): array {
		global $wpdb;
		$out = array();
		if ( ! $taxonomies ) {
			return $out;
		}
		$names = implode( ',', array_map( array( Sql::class, 'quote' ), $taxonomies ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) $wpdb->get_results( "SELECT taxonomy, COUNT(*) terms, SUM(count > 0) used FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ({$names}) GROUP BY taxonomy" ) as $row ) {
			$out[ (string) $row->taxonomy ] = array(
				'terms' => (int) $row->terms,
				'used'  => (int) $row->used,
			);
		}
		return $out;
	}

	/**
	 * The names of every term in some taxonomies.
	 *
	 * @param string[] $taxonomies
	 * @return array<int,array{taxonomy:string,name:string}>
	 */
	public function names( array $taxonomies ): array {
		global $wpdb;
		if ( ! $taxonomies ) {
			return array();
		}
		$names = implode( ',', array_map( array( Sql::class, 'quote' ), $taxonomies ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT tt.taxonomy, t.name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy IN ({$names})" );
		return array_map(
			static fn( object $row ): array => array(
				'taxonomy' => (string) $row->taxonomy,
				'name'     => (string) $row->name,
			),
			$rows
		);
	}
}
