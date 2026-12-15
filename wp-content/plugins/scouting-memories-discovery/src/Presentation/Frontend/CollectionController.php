<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\LandingPageService;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\RewriteRegistration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers a request for a discovery page.
 *
 * One job: when WordPress has found a collection (or the Explore page), read what was asked
 * for, have the page put together, and hand WordPress the template. An address that names
 * something that is not there gets WordPress's own "page not found". The Explore page and the
 * general index get their templates here too. It also gives the page
 * its browser-tab title and its one true address (so search engines do not file the same
 * page under its search-box variants). It acts on discovery pages only.
 */
final class CollectionController {

	private ?LandingPage $page = null;

	public function __construct(
		private LandingPageService $pages,
		private TemplateLoader $templates,
		private CollectionRepository $collections
	) {}

	public function register(): void {
		add_action( 'wp', array( $this, 'resolve' ) );
		add_filter( 'template_include', array( $this, 'template' ), 20 );
		add_filter( 'document_title_parts', array( $this, 'title' ) );
		add_filter( 'get_canonical_url', array( $this, 'canonical' ), 10, 2 );
	}

	/** The page being shown; null on every page that is not a collection's. */
	public function page(): ?LandingPage {
		return $this->page;
	}

	public function resolve(): void {
		if ( is_admin() || ! is_singular( CollectionPostType::NAME ) ) {
			return;
		}
		$post = get_queried_object();
		// A collection behind a password is left to WordPress, which asks for the password.
		if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
			return;
		}

		// The preview of a collection that is not published yet, for a person who may edit it:
		// the drafts under it show too, with the memories and numbers they would have.
		$previewing = is_preview() && current_user_can( 'edit_post', $post->ID );
		if ( $previewing ) {
			$this->collections->show_drafts();
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a public search box: reading choices, changing nothing.
		$request = new PageRequest(
			$post,
			(string) get_query_var( RewriteRegistration::VAR_ENTITY_TYPE ),
			absint( get_query_var( RewriteRegistration::VAR_ENTITY_ID ) ),
			(string) get_query_var( RewriteRegistration::VAR_CATEGORY ),
			max( 1, absint( get_query_var( RewriteRegistration::VAR_PAGE ) ) ),
			isset( $_GET['smd_q'] ) && is_string( $_GET['smd_q'] ) ? wp_unslash( $_GET['smd_q'] ) : '',
			isset( $_GET['smd_letter'] ) && is_string( $_GET['smd_letter'] ) ? wp_unslash( $_GET['smd_letter'] ) : '',
			isset( $_GET['smd_all'] ) && '1' === $_GET['smd_all'],
			(string) get_query_var( RewriteRegistration::VAR_TERM ),
			(string) get_query_var( RewriteRegistration::VAR_STATE ),
			(string) get_query_var( RewriteRegistration::VAR_GROUP )
		);
		// phpcs:enable

		$this->page = $this->pages->build( $request );
		// A step that would not narrow anything (one card, one name) is passed over.
		if ( $this->page && '' !== $this->page->redirect && ! $previewing ) {
			nocache_headers();
			wp_safe_redirect( $this->page->redirect, 302, 'Scouting Memories Discovery' );
			exit;
		}
		if ( ! $this->page ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * @param string $template
	 * @return string
	 */
	public function template( $template ) {
		if ( $this->page ) {
			// The theme's page links read the page number from WordPress's own setting.
			set_query_var( 'paged', $this->page->page_number );
			$file = $this->templates->page( 'single-collection' );
		} elseif ( $this->is_index() ) {
			$file = $this->templates->page( 'collection-index' );
		} elseif ( is_post_type_archive( CollectionPostType::NAME ) ) {
			$file = $this->templates->page( 'collection-archive' );
		} else {
			return $template;
		}
		return '' !== $file ? $file : $template;
	}

	/**
	 * @param array<string,string> $parts
	 * @return array<string,string>
	 */
	public function title( $parts ) {
		if ( $this->page && is_array( $parts ) ) {
			$parts['title'] = $this->page->title();
		} elseif ( is_array( $parts ) && $this->is_index() ) {
			$parts['title'] = __( 'General index', 'scouting-memories-discovery' );
		} elseif ( is_array( $parts ) && is_post_type_archive( CollectionPostType::NAME ) ) {
			// The browser tab says what the page's own heading says, not the dashboard's name for the list.
			$parts['title'] = __( 'Explore', 'scouting-memories-discovery' );
		}
		return $parts;
	}

	/** True on the general index page (/explore/index/). */
	private function is_index(): bool {
		return is_post_type_archive( CollectionPostType::NAME ) && '' !== (string) get_query_var( RewriteRegistration::VAR_INDEX );
	}

	/**
	 * @param string   $url
	 * @param \WP_Post $post
	 * @return string
	 */
	public function canonical( $url, $post ) {
		if ( $this->page && $post instanceof \WP_Post && $post->ID === $this->page->post->ID ) {
			return $this->page->url;
		}
		return $url;
	}
}
