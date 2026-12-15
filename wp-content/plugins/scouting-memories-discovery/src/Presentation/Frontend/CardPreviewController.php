<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The card preview: one collection's card, alone on a plain page, drawn by the site's own
 * theme so it looks exactly as it will on the Explore page.
 *
 *   /explore/?smd_preview=<collection number>
 *
 * One job: show that page to a signed-in person who may edit that collection, drafts
 * included, and to nobody else. The dashboard shows it inside a frame (the Collection Preview
 * page and the "Card preview" box on a collection). It only reads.
 */
final class CardPreviewController {

	public const QUERY = 'smd_preview';

	public function __construct(
		private CardFactory $cards,
		private TemplateLoader $templates,
		private CollectionUrls $urls,
		private CollectionRepository $collections
	) {}

	public function register(): void {
		add_action( 'wp', array( $this, 'hide_toolbar' ) );
		add_action( 'template_redirect', array( $this, 'show' ), 1 );
	}

	/** The address of one collection's card preview. */
	public function url( int $collection_id ): string {
		return add_query_arg( self::QUERY, $collection_id, $this->urls->explore() );
	}

	/** The black WordPress toolbar would sit on top of the card: leave it out of the preview. */
	public function hide_toolbar(): void {
		if ( $this->asked() ) {
			add_filter( 'show_admin_bar', '__return_false' );
		}
	}

	public function show(): void {
		$id = $this->asked();
		if ( ! $id ) {
			return;
		}
		$post = get_post( $id );
		if ( ! $post instanceof \WP_Post || CollectionPostType::NAME !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You may not preview this collection.', 'scouting-memories-discovery' ), '', array( 'response' => 403 ) );
		}

		// The card of a collection that is not published yet counts what it would open once
		// it and the drafts under it are published.
		if ( 'publish' !== $post->post_status ) {
			$this->collections->show_drafts();
		}

		nocache_headers();
		send_frame_options_header();
		header( 'X-Robots-Tag: noindex, nofollow' );

		$file = $this->templates->page( 'card-preview' );
		if ( '' !== $file ) {
			load_template( $file, false, array( 'card' => $this->cards->for_collection( $post ) ) );
		}
		exit;
	}

	/** The collection number asked for; 0 on every other page view. */
	private function asked(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading a number to show a page; the person's right to see it is checked.
		$asked = isset( $_GET[ self::QUERY ] ) && is_scalar( $_GET[ self::QUERY ] ) ? absint( $_GET[ self::QUERY ] ) : 0;
		return $asked > 0 && ! is_admin() ? $asked : 0;
	}
}
