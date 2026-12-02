<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suggestions while a visitor types in the text search box.
 *
 * One job: make WordPress's own search address (/wp-json/wp/v2/search) answer the box. A
 * request marked with `sm_suggest=1` is searched the same way as the results page (titles,
 * PDF text, indexing), and every memory it lists also carries:
 *   sm_cover  the address of its PDF's cover picture, or ''
 *   sm_line   its indexing as one readable line
 *
 * No address of our own and no database reads of our own: the request, the paging and the
 * permissions (published posts only) are WordPress's.
 */
final class Suggestions {

	/** The mark the box puts on its requests. */
	public const REQUEST_MARK = 'sm_suggest';

	/** WordPress's own search address. */
	private const ROUTE = '/wp/v2/search';

	private CoverPicture $covers;
	private IndexingLine $lines;

	public function __construct( CoverPicture $covers, IndexingLine $lines ) {
		$this->covers = $covers;
		$this->lines  = $lines;
	}

	/**
	 * Is this a request from the box whose answer is the same for every visitor? The box asks
	 * without a login, so its answers only ever hold published memories; a request made as a
	 * logged-in person (who may see private ones) is not for everyone.
	 */
	public static function is_for_everyone( \WP_REST_Request $request ): bool {
		return 'GET' === $request->get_method()
			&& self::ROUTE === $request->get_route()
			&& (bool) $request->get_param( self::REQUEST_MARK )
			&& ! is_user_logged_in();
	}

	public function register(): void {
		add_filter( 'rest_post_search_query', [ $this, 'search_like_the_results_page' ], 10, 2 );
		add_action( 'rest_api_init', [ $this, 'add_fields' ] );
	}

	/**
	 * @param array            $query_args What WordPress is about to search with.
	 * @param \WP_REST_Request $request    The request.
	 * @return array
	 */
	public function search_like_the_results_page( $query_args, $request ) {
		if ( $request->get_param( self::REQUEST_MARK ) ) {
			$query_args[ TextSearch::QUERY_MARK ] = true;
			// The "Add the picked indexing" tick box, when it is ticked ...
			if ( TextSearch::WITH_PICKS === (string) $request->get_param( TextSearch::INDEXING_VAR ) ) {
				$query_args[ TextSearch::INDEXING_VAR ] = TextSearch::WITH_PICKS;
			}
			// ... and the indexing picked in the search form, which it adds to the search.
			foreach ( array_keys( PickedIndexing::VARS ) as $var ) {
				$value = $request->get_param( $var );
				if ( is_string( $value ) && '' !== $value ) {
					$query_args[ $var ] = $value;
				}
			}
		}
		return $query_args;
	}

	public function add_fields(): void {
		register_rest_field(
			'search-result',
			'sm_cover',
			[
				'get_callback' => function ( $result ) {
					return $this->is_post( $result ) ? $this->covers->url_for( (int) $result['id'] ) : '';
				},
				'schema'       => [
					'description' => 'Address of the cover picture of the memory\'s PDF, or empty.',
					'type'        => 'string',
					'format'      => 'uri',
					'context'     => [ 'view', 'embed' ],
				],
			]
		);
		register_rest_field(
			'search-result',
			'sm_line',
			[
				'get_callback' => function ( $result ) {
					return $this->is_post( $result ) ? $this->lines->for_post( (int) $result['id'] ) : '';
				},
				'schema'       => [
					'description' => 'The memory\'s indexing (state, council, lodge, camp) as one line.',
					'type'        => 'string',
					'context'     => [ 'view', 'embed' ],
				],
			]
		);
	}

	/**
	 * @param mixed $result One search result as WordPress prepared it.
	 */
	private function is_post( $result ): bool {
		// Type is absent when the request asked for a few fields only; the ID then decides.
		return is_array( $result ) && ! empty( $result['id'] ) && 'post' === ( $result['type'] ?? 'post' ) && 'post' === get_post_type( (int) $result['id'] );
	}
}
