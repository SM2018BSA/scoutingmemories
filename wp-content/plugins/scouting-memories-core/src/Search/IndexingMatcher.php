<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the posts whose indexing holds the typed words.
 *
 * One job: words in, post IDs out. The indexing is the site's own taxonomies: state, council,
 * lodge and camp. Their terms are spelled for machines (Camp_Wabaningo_16145, NY), so each
 * term is first turned into the words a person would type (camp wabaningo 16145, new york).
 *
 * A post is found when EVERY word is in the name of at least one of its indexing terms.
 * A word of one or two letters only counts as a state code, and only when typed in capitals
 * ("NY"), so "in", "or" and "me" do not turn into Indiana, Oregon and Maine.
 *
 * Only documented WordPress functions are used: get_terms() and WP_Query's tax_query.
 */
final class IndexingMatcher {

	public const TAXONOMIES = [ 'state', 'council', 'lodge', 'camp' ];

	private const CACHE_GROUP = 'sm_core_indexing_search';

	private StateNames $state_names;

	public function __construct( StateNames $state_names ) {
		$this->state_names = $state_names;
	}

	/**
	 * @param string[] $words    The search words as typed (a quoted phrase is one word).
	 * @param string[] $statuses Post statuses the visitor may see.
	 * @return int[] Post IDs, newest first.
	 */
	public function posts_with( array $words, array $statuses ): array {
		$found = null;
		foreach ( $words as $word ) {
			$terms = $this->terms_holding( (string) $word );
			if ( ! $terms ) {
				return []; // a word that is in no indexing name: nothing can hold every word
			}
			$ids   = $this->posts_carrying( $terms, $statuses );
			$found = null === $found ? $ids : array_values( array_intersect( $found, $ids ) );
			if ( ! $found ) {
				return [];
			}
		}
		return $found ?? [];
	}

	/**
	 * The terms whose readable name holds the word.
	 *
	 * @return array<string,int[]> Taxonomy => term IDs.
	 */
	private function terms_holding( string $word ): array {
		$needle = $this->plain( $word );
		if ( '' === $needle ) {
			return [];
		}
		$short   = mb_strlen( $needle ) < 3;
		$as_code = ( ctype_alpha( $word ) && strtoupper( $word ) === $word ) ? $word : '';
		if ( $short && '' === $as_code ) {
			return [];
		}

		$holding = [];
		foreach ( $this->readable_terms() as $term ) {
			if ( 'state' === $term['taxonomy'] && '' !== $as_code && $term['name'] === $as_code ) {
				$holding['state'][] = $term['id'];
			} elseif ( ! $short && str_contains( $term['readable'], $needle ) ) {
				$holding[ $term['taxonomy'] ][] = $term['id'];
			}
		}
		return $holding;
	}

	/**
	 * Every indexing term in use, with the words a person would type for it, lower case.
	 *
	 * @return array<int,array{id:int,taxonomy:string,name:string,readable:string}>
	 */
	private function readable_terms(): array {
		$cache_key = 'terms:' . wp_cache_get_last_changed( 'terms' );
		$list      = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $list ) ) {
			return $list;
		}

		$states = $this->state_names->all();
		$list   = [];
		$terms  = get_terms( [ 'taxonomy' => self::TAXONOMIES, 'hide_empty' => true ] );
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$readable = 'state' === $term->taxonomy ? ( $states[ $term->name ] ?? '' ) : $term->name;
			$list[]   = [
				'id'       => (int) $term->term_id,
				'taxonomy' => $term->taxonomy,
				'name'     => $term->name,
				'readable' => $this->plain( $readable ),
			];
		}
		wp_cache_set( $cache_key, $list, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $list;
	}

	/**
	 * Lower case, with the underscores and other marks between words turned into one space.
	 */
	private function plain( string $text ): string {
		$text = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', remove_accents( wp_strip_all_tags( $text ) ) );
		return trim( mb_strtolower( (string) $text ) );
	}

	/**
	 * @param array<string,int[]> $terms    Taxonomy => term IDs.
	 * @param string[]            $statuses Post statuses.
	 * @return int[] IDs of the posts carrying any of the terms, newest first.
	 */
	private function posts_carrying( array $terms, array $statuses ): array {
		$tax_query = [ 'relation' => 'OR' ];
		foreach ( $terms as $taxonomy => $term_ids ) {
			$tax_query[] = [
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $term_ids,
				'include_children' => false,
			];
		}
		$query = new \WP_Query(
			[
				'post_type'              => 'post',
				'post_status'            => $statuses,
				'has_password'           => false,
				'fields'                 => 'ids',
				'nopaging'               => true,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			]
		);
		return array_map( 'intval', $query->posts );
	}
}
