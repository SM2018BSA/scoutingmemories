<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An answer to the suggestions box may be used again for a few minutes without asking.
 *
 * One job: say so in the answer (the Cache-Control header). A visitor's browser then shows the
 * list at once when the same words are typed again, and a cache in front of the site (WP
 * Engine's, on the live site) can hand one answer to every visitor without starting WordPress.
 *
 * Only the answer every visitor gets is marked (see Suggestions::is_for_everyone); WordPress
 * itself marks an answer made for a logged-in person as never to be kept.
 */
final class ReusableSuggestions {

	/** How long an answer may be used again, in seconds. */
	private const SECONDS = 5 * MINUTE_IN_SECONDS;

	public function register(): void {
		add_filter( 'rest_post_dispatch', [ $this, 'mark' ], 30, 3 );
	}

	/**
	 * @param mixed            $response The answer.
	 * @param \WP_REST_Server  $server   Unused.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public function mark( $response, $server, $request ) {
		if ( $response instanceof \WP_REST_Response && $request instanceof \WP_REST_Request
			&& 200 === $response->get_status() && Suggestions::is_for_everyone( $request ) ) {
			$response->header( 'Cache-Control', 'public, max-age=' . self::SECONDS );
		}
		return $response;
	}
}
