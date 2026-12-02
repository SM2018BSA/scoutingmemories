<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The indexing a visitor picked in the search form (state, council, lodge, camp, dates), as it
 * is added to a text search.
 *
 * One job: the picks of one search. It reads them from the search's query variables, says
 * which posts carry them, and names them for showing ("State: California").
 *
 * Which posts carry the picks is decided by the site's own Indexing class, the same one the
 * Info Page and the category pages use, so a pick means the same thing everywhere: a picked
 * council stands in for its state, the picks of different kinds are alternatives, and dates
 * are a range the memory's start or end year falls in.
 */
final class PickedIndexing {

	/** Query variable (also the hidden field's name) => what the Indexing class calls it. */
	public const VARS = [
		'sm_state'      => 'state',
		'sm_council'    => 'council',
		'sm_lodge'      => 'lodge',
		'sm_camp'       => 'camp',
		'sm_start_date' => 'start_date',
		'sm_end_date'   => 'end_date',
	];

	/** The kinds of picks that are lists of names, and what a visitor reads for each. */
	private const KINDS = [
		'sm_state'   => [ 'state', 'State' ],
		'sm_council' => [ 'council', 'Council' ],
		'sm_lodge'   => [ 'lodge', 'Lodge' ],
		'sm_camp'    => [ 'camp', 'Camp' ],
	];

	private IndexingLine $names;

	public function __construct( IndexingLine $names ) {
		$this->names = $names;
	}

	/**
	 * The picks a search carries.
	 *
	 * @param \WP_Query $query The search.
	 * @return array<string,string> Query variable => value (several names joined by commas). Empty: nothing picked.
	 */
	public function of( \WP_Query $query ): array {
		$picks = [];
		foreach ( array_keys( self::VARS ) as $var ) {
			$value = $query->get( $var );
			$value = is_array( $value ) ? implode( ',', $value ) : (string) $value;
			$value = trim( wp_strip_all_tags( wp_unslash( $value ) ) );
			if ( '' !== $value ) {
				$picks[ $var ] = $value;
			}
		}
		// Dates are a range: both years, or neither.
		$years = [ $picks['sm_start_date'] ?? '', $picks['sm_end_date'] ?? '' ];
		if ( ! preg_match( '/^\d{4}$/', $years[0] ) || ! preg_match( '/^\d{4}$/', $years[1] ) ) {
			unset( $picks['sm_start_date'], $picks['sm_end_date'] );
		}
		return $picks;
	}

	/**
	 * The posts that carry the picks.
	 *
	 * @param array<string,string> $picks    From of().
	 * @param string[]             $statuses Post statuses the visitor may see.
	 * @return int[]|null Post IDs, or null when nothing is picked (every post may be found).
	 */
	public function posts_with( array $picks, array $statuses ): ?array {
		if ( ! $picks || ! class_exists( '\Indexing' ) ) {
			return null;
		}
		$filters = [];
		foreach ( $picks as $var => $value ) {
			$filters[ self::VARS[ $var ] ] = $value;
		}
		$indexing = new \Indexing( null, 1, $filters );

		$args = [
			'post_type'              => 'post',
			'post_status'            => $statuses,
			'has_password'           => false,
			'fields'                 => 'ids',
			'nopaging'               => true,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'tax_query'              => $indexing->query['tax_query'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
		];
		if ( ! empty( $indexing->query['meta_query'] ) ) {
			$args['meta_query'] = $indexing->query['meta_query']; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		$query = new \WP_Query( $args );
		return array_map( 'intval', $query->posts );
	}

	/**
	 * The picks in words a visitor reads, one entry per kind: "State: California, New York".
	 * Plain text: the caller escapes it.
	 *
	 * @param array<string,string> $picks From of().
	 * @return string[]
	 */
	public function labels( array $picks ): array {
		$labels = [];
		foreach ( self::KINDS as $var => [ $taxonomy, $word ] ) {
			if ( empty( $picks[ $var ] ) ) {
				continue;
			}
			$names = [];
			foreach ( explode( ',', $picks[ $var ] ) as $term_name ) {
				$name = $this->names->name_of( trim( $term_name ), $taxonomy );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			if ( $names ) {
				$labels[] = $word . ': ' . implode( ', ', $names );
			}
		}
		if ( isset( $picks['sm_start_date'], $picks['sm_end_date'] ) ) {
			$labels[] = sprintf( 'Dates: %1$s to %2$s', $picks['sm_start_date'], $picks['sm_end_date'] );
		}
		return $labels;
	}
}
