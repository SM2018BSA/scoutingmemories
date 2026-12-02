<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's text search also finds posts through their PDFs' text and their indexing.
 *
 * One job: widen WordPress's own search (the main query of a `?s=` request, and the
 * suggestions' query, which carries QUERY_MARK). WordPress looks at titles and content. Here
 * the posts whose PDFs hold the words (the text the OCR tool read, kept with each post) are
 * added to its list, and so are the posts whose indexing (state, council, lodge, camp) holds
 * the words, unless the visitor unticked "Also search the indexing" (the query variable
 * INDEXING_VAR is then 0). Paging, counts and the results template stay WordPress's own.
 *
 * While that box is ticked, the indexing the visitor picked in the search form (state, council,
 * lodge, camp, dates: PickedIndexing) is added to the search as well: only the memories that
 * carry it are listed.
 *
 * The words are the ones WordPress itself cuts the search into (its `search_terms`: common
 * words dropped, a "quoted phrase" kept whole), so every part of the search reads the typed
 * text the same way.
 *
 * A results template asks where in a post's PDFs the words are through the filter
 * `sm_text_search_pdf_hits` (see pdf_hits()), and what indexing was added to the search through
 * `sm_text_search_picked_indexing` (see picked_indexing()).
 */
final class TextSearch {

	/** The most posts handed to WordPress by ID: WP Engine drops database reads over 16,384 characters. */
	private const MAX_RESULTS = 2000;

	/** The most words looked for in the PDFs' text. */
	private const MAX_PDF_WORDS = 6;

	private const CACHE_GROUP = 'sm_core_text_search';

	/** A query carrying this mark is widened like the main search (the suggestions use it). */
	public const QUERY_MARK = 'sm_text_search';

	/** The query variable (and the tick box's name): 0 leaves the indexing out of the search. */
	public const INDEXING_VAR = 'sm_indexing';

	/** What the variable holds when the tick box is unticked. */
	public const WITHOUT_INDEXING = '0';

	private IndexingMatcher $indexing;
	private PdfText $pdf_text;
	private PdfTextMatcher $pdfs;
	private PdfTextHits $pdf_hits;
	private PickedIndexing $picked;

	/** The main search this request widened, the posts it found through their PDFs, and the words. */
	private ?\WP_Query $main  = null;
	private array $pdf_ids    = [];
	private array $pdf_words  = [];

	/** The indexing added to the main search: query variable => value. */
	private array $main_picks = [];

	/** Every query widened in this request. */
	private array $widened = [];

	public function __construct( IndexingMatcher $indexing, PdfText $pdf_text, PdfTextMatcher $pdfs, PdfTextHits $pdf_hits, PickedIndexing $picked ) {
		$this->indexing = $indexing;
		$this->pdf_text = $pdf_text;
		$this->pdfs     = $pdfs;
		$this->pdf_hits = $pdf_hits;
		$this->picked   = $picked;
	}

	public function register(): void {
		add_filter( 'query_vars', [ $this, 'allow_indexing_var' ] );
		add_action( 'pre_get_posts', [ $this, 'widen' ], 20 );
		add_filter( 'posts_search', [ $this, 'drop_word_test' ], 20, 2 );
		add_filter( 'sm_text_search_pdf_hits', [ $this, 'pdf_hits' ], 10, 2 );
		add_filter( 'sm_text_search_picked_indexing', [ $this, 'picked_indexing' ] );
	}

	/**
	 * Lets WordPress read the tick box's variable, and the picked indexing, from the address of
	 * a search.
	 *
	 * @param string[] $vars The query variables WordPress accepts.
	 * @return string[]
	 */
	public function allow_indexing_var( $vars ) {
		$vars[] = self::INDEXING_VAR;
		return array_merge( $vars, array_keys( PickedIndexing::VARS ) );
	}

	public function widen( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_search() || ! ( $query->is_main_query() || $query->get( self::QUERY_MARK ) ) ) {
			return;
		}
		$search = trim( (string) $query->get( 's' ) );
		$type   = $query->get( 'post_type' );
		if ( '' === $search || ( $type && 'any' !== $type && ! in_array( 'post', (array) $type, true ) ) ) {
			return;
		}

		// The tick box starts ticked: the indexing is searched unless the variable says 0.
		$with_indexing = self::WITHOUT_INDEXING !== (string) $query->get( self::INDEXING_VAR );
		// The indexing picked in the search form is added to the search while the box is ticked.
		$picks = $with_indexing ? $this->picked->of( $query ) : [];
		$found = $this->find( $search, $type ? $type : 'any', $with_indexing, $picks );
		if ( ! $picks && ! $found['indexing'] && ! $found['pdf'] ) {
			return; // nothing more than WordPress finds by itself: the search stays as it was
		}

		// WordPress's own results first, in its order; then the indexing; then the PDFs.
		$ids = array_values( array_unique( array_merge( $found['own'], $found['indexing'], $found['pdf'] ) ) );

		// Never an empty list: WordPress reads that as "every post".
		$query->set( 'post__in', $ids ? array_slice( $ids, 0, self::MAX_RESULTS ) : [ 0 ] );
		$query->set( 'orderby', 'post__in' );
		$this->widened[] = $query;

		if ( $query->is_main_query() ) {
			$this->main       = $query;
			$this->pdf_ids    = $found['pdf'];
			$this->pdf_words  = $found['pdf_words'];
			$this->main_picks = $picks;
		}
	}

	/**
	 * For the search templates: the indexing added to this page's search, to show it and to
	 * send it along when the visitor searches again.
	 *
	 * @param array $picked What an earlier filter gave (normally nothing).
	 * @return array{fields:array<string,string>,labels:string[]} Hidden field name => value, and
	 *         one line of plain text per kind ("State: California").
	 */
	public function picked_indexing( $picked ) {
		if ( ! $this->main_picks ) {
			return $picked;
		}
		return [
			'fields' => $this->main_picks,
			'labels' => $this->picked->labels( $this->main_picks ),
		];
	}

	/**
	 * The posts are chosen by ID now, so WordPress's word test must not run again: it would
	 * throw out the posts found through their PDFs or their indexing.
	 *
	 * @param string    $search The word test WordPress wrote.
	 * @param \WP_Query $query  The query it is for.
	 */
	public function drop_word_test( $search, $query ) {
		return in_array( $query, $this->widened, true ) ? '' : $search;
	}

	/**
	 * For the results template: where in this post's PDFs the searched words are. Empty when
	 * the post was not found through its PDFs.
	 *
	 * @param array $hits    What an earlier filter gave (normally nothing).
	 * @param int   $post_id The post of the result being drawn.
	 * @return array See PdfTextHits::for_post().
	 */
	public function pdf_hits( $hits, $post_id ) {
		$post_id = (int) $post_id;
		if ( null === $this->main || ! in_array( $post_id, $this->pdf_ids, true ) || post_password_required( $post_id ) ) {
			return $hits;
		}
		return $this->pdf_hits->for_post( $post_id, $this->pdf_words );
	}

	/**
	 * @param string          $search        The typed text.
	 * @param string|string[] $type          Post type(s) of the search.
	 * @param bool            $with_indexing The indexing is searched too.
	 * @param array           $picks         The indexing picked in the search form (PickedIndexing::of()).
	 * @return array{own:int[],indexing:int[],pdf:int[],pdf_words:string[]} What WordPress's own search finds,
	 *         what the indexing (when asked for) and the PDFs' text add, and the words looked for in the PDFs.
	 */
	private function find( string $search, $type, bool $with_indexing, array $picks = [] ): array {
		$statuses  = current_user_can( 'read_private_posts' ) ? [ 'publish', 'private' ] : [ 'publish' ];
		$cache_key = md5( (string) wp_json_encode( [ $search, $type, $statuses, $with_indexing, $picks ] ) ) . ':' . wp_cache_get_last_changed( 'posts' ) . ':' . wp_cache_get_last_changed( 'terms' );
		$found     = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( is_array( $found ) ) {
			return $found;
		}

		// WordPress's own search, in its own order. It carries no mark, so it is not widened itself.
		$own = new \WP_Query(
			[
				's'                      => $search,
				'post_type'              => $type,
				'post_status'            => $statuses,
				'fields'                 => 'ids',
				'nopaging'               => true,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		// "-word" means "without this word" in WordPress's search: not a word to look for.
		$words = array_values(
			array_filter(
				array_map( 'strval', (array) $own->get( 'search_terms' ) ),
				static function ( string $word ): bool {
					return '' !== $word && '-' !== $word[0];
				}
			)
		);
		$pdf_words = array_slice( $this->pdf_text->words_of( implode( ' ', $words ) ), 0, self::MAX_PDF_WORDS );

		$found = [
			'own'       => array_map( 'intval', $own->posts ),
			'indexing'  => ( $with_indexing && $words ) ? $this->indexing->posts_with( $words, $statuses ) : [],
			'pdf'       => $this->pdfs->posts_with( $pdf_words, $statuses ),
			'pdf_words' => $pdf_words,
		];

		// Only the memories that carry the picked indexing stay, in the order they were found.
		$carrying = $this->picked->posts_with( $picks, $statuses );
		if ( null !== $carrying ) {
			foreach ( [ 'own', 'indexing', 'pdf' ] as $list ) {
				$found[ $list ] = array_values( array_intersect( $found[ $list ], $carrying ) );
			}
		}

		wp_cache_set( $cache_key, $found, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $found;
	}
}
