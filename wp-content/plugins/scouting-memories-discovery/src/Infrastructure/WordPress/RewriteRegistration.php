<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The addresses under /explore/ that are more than a collection's own page.
 *
 *   /explore/index/                                       the general index
 *   /explore/{collection}/page/2/
 *   /explore/{collection}/category/{category}/            (+ /page/2/)
 *   /explore/{collection}/state/{state}/                  (+ /page/2/)
 *   /explore/{collection}/entity/{type}/{id}/
 *   /explore/{collection}/entity/{type}/{id}/category/{category}/   (+ /page/2/)
 *   /explore/{collection}/term/{term}/                    (+ /page/2/)
 *   /explore/{collection}/term/{term}/category/{category}/          (+ /page/2/)
 *
 * One job: teach WordPress these addresses. They all sit under /explore/, which nothing
 * else on the site uses, so no existing address changes. WordPress keeps its address list
 * in one saved setting; it is rebuilt only when the plugin is switched on or off, or when a
 * new version changes the list. Never on an ordinary page view.
 *
 * A collection cannot be reached under these words, so a collection should not be given the
 * address name "page", "category", "entity", "term" or "state", and a top-level one not
 * "index".
 */
final class RewriteRegistration {

	public const VAR_ENTITY_TYPE = 'smd_entity_type';
	public const VAR_ENTITY_ID   = 'smd_entity_id';
	public const VAR_TERM        = 'smd_term';
	public const VAR_STATE       = 'smd_state';
	public const VAR_GROUP       = 'smd_group';
	public const VAR_CATEGORY    = 'smd_category';
	public const VAR_PAGE        = 'smd_page';
	public const VAR_INDEX       = 'smd_index';

	/** The address word of the general index, under /explore/. */
	public const INDEX_SLUG = 'index';

	/** Raised whenever the rules below change, so the saved list is rebuilt once. */
	public const RULES_VERSION = '4';

	public const VERSION_OPTION = 'smd_rewrite_version';

	public function register(): void {
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'init', array( $this, 'add_rules' ), 11 );
		add_action( 'init', array( $this, 'rebuild_when_changed' ), 99 );
		add_filter( 'redirect_canonical', array( $this, 'keep_address' ) );
	}

	/**
	 * @param string[] $vars
	 * @return string[]
	 */
	public function query_vars( $vars ) {
		return array_merge( (array) $vars, array( self::VAR_ENTITY_TYPE, self::VAR_ENTITY_ID, self::VAR_TERM, self::VAR_STATE, self::VAR_GROUP, self::VAR_CATEGORY, self::VAR_PAGE, self::VAR_INDEX ) );
	}

	public function add_rules(): void {
		$base       = '^' . CollectionPostType::SLUG . '/(.+?)';
		$collection = 'index.php?' . CollectionPostType::NAME . '=$matches[1]';
		$types      = implode( '|', array_map( 'preg_quote', Config::entity_type_names() ) );
		$entity     = '/entity/(' . $types . ')/([0-9]+)';
		$term       = '/term/([^/]+)';
		$category   = '/category/([^/]+)';
		$page       = '/page/([0-9]+)';
		$entity_to  = $collection . '&' . self::VAR_ENTITY_TYPE . '=$matches[2]&' . self::VAR_ENTITY_ID . '=$matches[3]';
		$term_to    = $collection . '&' . self::VAR_TERM . '=$matches[2]';
		$state      = '/state/([^/]+)';
		$state_to   = $collection . '&' . self::VAR_STATE . '=$matches[2]';
		$group      = '/group/([^/]+)';
		$group_to   = $collection . '&' . self::VAR_GROUP . '=$matches[2]';

		// The general index comes first: "index" is never read as a collection's name.
		add_rewrite_rule( '^' . CollectionPostType::SLUG . '/' . self::INDEX_SLUG . '/?$', 'index.php?post_type=' . CollectionPostType::NAME . '&' . self::VAR_INDEX . '=1', 'top' );

		// The longer addresses come before the shorter ones they end like.
		add_rewrite_rule( $base . $entity . $category . $page . '/?$', $entity_to . '&' . self::VAR_CATEGORY . '=$matches[4]&' . self::VAR_PAGE . '=$matches[5]', 'top' );
		add_rewrite_rule( $base . $entity . $category . '/?$', $entity_to . '&' . self::VAR_CATEGORY . '=$matches[4]', 'top' );
		add_rewrite_rule( $base . $entity . '/?$', $entity_to, 'top' );
		add_rewrite_rule( $base . $term . $category . $page . '/?$', $term_to . '&' . self::VAR_CATEGORY . '=$matches[3]&' . self::VAR_PAGE . '=$matches[4]', 'top' );
		add_rewrite_rule( $base . $term . $category . '/?$', $term_to . '&' . self::VAR_CATEGORY . '=$matches[3]', 'top' );
		add_rewrite_rule( $base . $term . $page . '/?$', $term_to . '&' . self::VAR_PAGE . '=$matches[3]', 'top' );
		add_rewrite_rule( $base . $term . '/?$', $term_to, 'top' );
		add_rewrite_rule( $base . $state . $page . '/?$', $state_to . '&' . self::VAR_PAGE . '=$matches[3]', 'top' );
		add_rewrite_rule( $base . $state . '/?$', $state_to, 'top' );
		add_rewrite_rule( $base . $group . $page . '/?$', $group_to . '&' . self::VAR_PAGE . '=$matches[3]', 'top' );
		add_rewrite_rule( $base . $group . '/?$', $group_to, 'top' );
		add_rewrite_rule( $base . $category . $page . '/?$', $collection . '&' . self::VAR_CATEGORY . '=$matches[2]&' . self::VAR_PAGE . '=$matches[3]', 'top' );
		add_rewrite_rule( $base . $category . '/?$', $collection . '&' . self::VAR_CATEGORY . '=$matches[2]', 'top' );
		add_rewrite_rule( $base . $page . '/?$', $collection . '&' . self::VAR_PAGE . '=$matches[2]', 'top' );
	}

	/** Rebuilds WordPress's saved address list once after the rules changed. */
	public function rebuild_when_changed(): void {
		if ( self::RULES_VERSION !== get_option( self::VERSION_OPTION ) ) {
			flush_rewrite_rules( false );
			update_option( self::VERSION_OPTION, self::RULES_VERSION, true );
		}
	}

	/** On switching the plugin off: forget the version, so switching it on again rebuilds. */
	public static function forget(): void {
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * WordPress would send these addresses back to the collection's plain address: it must not.
	 *
	 * @param string|false $redirect_url
	 * @return string|false
	 */
	public function keep_address( $redirect_url ) {
		foreach ( array( self::VAR_ENTITY_ID, self::VAR_TERM, self::VAR_STATE, self::VAR_GROUP, self::VAR_CATEGORY, self::VAR_PAGE, self::VAR_INDEX ) as $var ) {
			if ( '' !== (string) get_query_var( $var ) ) {
				return false;
			}
		}
		return $redirect_url;
	}
}
