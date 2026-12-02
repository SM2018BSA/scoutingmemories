<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each answer to the suggestions box is worked out once and kept for every visitor.
 *
 * One job. Working out a list of suggestions (titles, PDF text, indexing, a picture and a line
 * for each memory) takes about half a second on a slow server, and every visitor who types the
 * same words asked for it again. Here the first answer is kept (Transients API) and handed to
 * everyone who asks the same thing, for an hour at most.
 *
 * Nothing stale is ever handed out: the answers are kept under a stamp, and the stamp changes
 * the moment something a search looks at changes (a memory is saved or deleted, its indexing is
 * set, an indexing name is edited, the text of a PDF arrives). Answers kept under an old stamp
 * are simply never asked for again, and WordPress clears them away when their hour is up.
 *
 * Only the answer every visitor gets is kept (see Suggestions::is_for_everyone): a request made
 * as a logged-in person, who may see private memories, is always worked out afresh.
 */
final class SavedSuggestions {

	/** An answer is kept under this name plus a fingerprint of the stamp and the request. */
	private const KEPT = 'sm_core_suggest_';

	/** The option holding the stamp. */
	private const STAMP = 'sm_core_suggest_stamp';

	/** How long an answer is kept when nothing changes. */
	private const KEEP_FOR = HOUR_IN_SECONDS;

	/** Longer words than this are not worth keeping: nobody types them twice. */
	private const LONGEST_WORDS = 80;

	/** The header that says where an answer came from: "saved" or "fresh". */
	public const HEADER = 'X-SM-Suggestions';

	/** True once the stamp has been changed in this request (a batch of changes needs one change). */
	private bool $forgotten = false;

	/**
	 * The name each request's answer is kept under, worked out when the request arrives.
	 * WordPress tidies a request's values while it works it out ("12" becomes 12), so the
	 * name is not worked out a second time afterwards.
	 *
	 * @var array<int, string> Request (its object number) => name.
	 */
	private array $names = [];

	public function register(): void {
		add_filter( 'rest_pre_dispatch', [ $this, 'hand_out' ], 10, 3 );
		// After WordPress has cut the answer down to the fields that were asked for (10).
		add_filter( 'rest_post_dispatch', [ $this, 'keep' ], 20, 3 );

		// Everything a search looks at: the memories, their indexing, the text of their PDFs.
		foreach ( [ 'save_post', 'deleted_post', 'set_object_terms', 'edited_term', 'delete_term' ] as $hook ) {
			add_action( $hook, [ $this, 'forget_all' ], 10, 0 );
		}
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ $this, 'on_meta_change' ], 10, 3 );
		}
	}

	/**
	 * Before WordPress works a request out: the kept answer, when there is one.
	 *
	 * @param mixed            $result  An answer another part already gave, or null.
	 * @param \WP_REST_Server  $server  Unused.
	 * @param \WP_REST_Request $request The request.
	 * @return mixed
	 */
	public function hand_out( $result, $server, $request ) {
		if ( null !== $result || ! $this->may_keep( $request ) ) {
			return $result;
		}
		$name                                     = $this->name_for( $request );
		$this->names[ spl_object_id( $request ) ] = $name;
		$kept                                     = get_transient( $name );
		if ( ! is_array( $kept ) || ! isset( $kept['data'], $kept['headers'] ) || ! is_array( $kept['headers'] ) ) {
			return $result;
		}
		$response = new \WP_REST_Response( $kept['data'], 200, $kept['headers'] );
		$response->header( self::HEADER, 'saved' );
		return $response;
	}

	/**
	 * After WordPress has worked a request out: keep the answer for the next visitor.
	 *
	 * @param mixed            $response The answer.
	 * @param \WP_REST_Server  $server   Unused.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public function keep( $response, $server, $request ) {
		$name = $request instanceof \WP_REST_Request ? ( $this->names[ spl_object_id( $request ) ] ?? '' ) : '';
		if ( '' === $name || ! $response instanceof \WP_REST_Response ) {
			return $response; // not a request whose answer is kept
		}
		$headers = $response->get_headers();
		if ( 'saved' === ( $headers[ self::HEADER ] ?? '' ) ) {
			return $response; // it came from here
		}
		if ( 200 === $response->get_status() ) {
			set_transient(
				$name,
				[
					'data'    => $response->get_data(),
					'headers' => $headers,
				],
				self::KEEP_FOR
			);
		}
		$response->header( self::HEADER, 'fresh' );
		return $response;
	}

	/**
	 * Something a search looks at has changed: no kept answer may be handed out again.
	 */
	public function forget_all(): void {
		if ( $this->forgotten ) {
			return;
		}
		$this->forgotten = true;
		update_option( self::STAMP, uniqid( '', true ), true );
	}

	/**
	 * @param int|int[] $meta_id  Unused.
	 * @param int       $post_id  Unused.
	 * @param string    $meta_key The meta key that changed.
	 */
	public function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( PdfText::WORDS_KEY === $meta_key ) {
			$this->forget_all();
		}
	}

	/**
	 * Is this a request whose answer is kept?
	 *
	 * @param mixed $request The request.
	 */
	private function may_keep( $request ): bool {
		if ( ! $request instanceof \WP_REST_Request || ! Suggestions::is_for_everyone( $request ) ) {
			return false;
		}
		$words = $request->get_param( 'search' );
		return is_string( $words ) && '' !== trim( $words ) && strlen( $words ) <= self::LONGEST_WORDS;
	}

	/**
	 * The name an answer is kept under: the stamp, and everything the request asked for. The
	 * words are the same whatever their capitals and however many spaces are between them.
	 */
	private function name_for( \WP_REST_Request $request ): string {
		$asked = $request->get_query_params();
		if ( isset( $asked['search'] ) && is_string( $asked['search'] ) ) {
			$words           = preg_replace( '/\s+/', ' ', trim( $asked['search'] ) );
			$asked['search'] = strtolower( is_string( $words ) ? $words : $asked['search'] );
		}
		ksort( $asked );
		$stamp = get_option( self::STAMP, '' );
		return self::KEPT . md5( ( is_string( $stamp ) ? $stamp : '' ) . '|' . (string) wp_json_encode( $asked ) );
	}
}
