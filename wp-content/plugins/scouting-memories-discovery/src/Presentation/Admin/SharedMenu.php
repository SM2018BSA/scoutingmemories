<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's part in the shared "Scouting Memories" dashboard menu (shared contract,
 * section 14). The three Scouting Memories plugins share one menu; whichever is switched on
 * adds what is missing, so the menu is whole with any one, two or three of them.
 *
 * One job:
 *   - add the top-level menu and its Dashboard page, only when no plugin has added them yet;
 *   - add the Diagnostics and Settings pages, only when no plugin has added them yet;
 *   - keep this plugin's own pages together, straight after Dashboard;
 *   - send the address of the old Status page to Diagnostics, where its content now is.
 *
 * The three shared pages print nothing of their own: each plugin prints its own card or
 * section through the actions sm_hds_dashboard, sm_hds_diagnostics and sm_hds_settings.
 */
final class SharedMenu {

	public const SLUG        = CollectionPostType::MENU;
	public const DIAGNOSTICS = 'scouting-memories-diagnostics';
	public const SETTINGS    = 'scouting-memories-settings';

	/** The right every shared page asks for, and where the menu sits (contract, section 14). */
	private const RIGHT    = 'edit_posts';
	private const POSITION = 27;

	/** The slug every page of this plugin starts with. */
	public const OWN_PREFIX = 'smd-';

	/** The Status page's address before the menu moved. */
	private const OLD_STATUS_PAGE = 'smd-status';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'forward_old_address' ), 1 );
		// Before the other plugins' pages and before WordPress lists the collections under the menu.
		add_action( 'admin_menu', array( $this, 'add_menu' ), 9 );
		// After every plugin had its turn.
		add_action( 'admin_menu', array( $this, 'add_shared_pages' ), 30 );
		add_action( 'admin_menu', array( $this, 'group_own_pages' ), 999 );
	}

	public static function url( string $page ): string {
		return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
	}

	public function add_menu(): void {
		global $admin_page_hooks;
		if ( ! empty( $admin_page_hooks[ self::SLUG ] ) ) {
			return;
		}
		add_menu_page(
			__( 'Scouting Memories', 'scouting-memories-discovery' ),
			__( 'Scouting Memories', 'scouting-memories-discovery' ),
			self::RIGHT,
			self::SLUG,
			array( $this, 'dashboard' ),
			'dashicons-book-alt',
			self::POSITION
		);
		add_submenu_page(
			self::SLUG,
			__( 'Scouting Memories', 'scouting-memories-discovery' ),
			__( 'Dashboard', 'scouting-memories-discovery' ),
			self::RIGHT,
			self::SLUG,
			array( $this, 'dashboard' )
		);
	}

	public function add_shared_pages(): void {
		if ( ! $this->has( self::DIAGNOSTICS ) ) {
			add_submenu_page(
				self::SLUG,
				__( 'Diagnostics', 'scouting-memories-discovery' ),
				__( 'Diagnostics', 'scouting-memories-discovery' ),
				self::RIGHT,
				self::DIAGNOSTICS,
				array( $this, 'diagnostics' )
			);
		}
		if ( ! $this->has( self::SETTINGS ) ) {
			add_submenu_page(
				self::SLUG,
				__( 'Settings', 'scouting-memories-discovery' ),
				__( 'Settings', 'scouting-memories-discovery' ),
				'manage_options',
				self::SETTINGS,
				array( $this, 'settings' )
			);
		}
	}

	/**
	 * Puts this plugin's pages straight after Dashboard, in the order they were added. No
	 * other plugin's page is added, removed or renamed; theirs keep their order.
	 */
	public function group_own_pages(): void {
		global $submenu;
		if ( empty( $submenu[ self::SLUG ] ) || ! is_array( $submenu[ self::SLUG ] ) ) {
			return;
		}
		$first  = array();
		$own    = array();
		$others = array();
		foreach ( $submenu[ self::SLUG ] as $item ) {
			$slug = (string) ( $item[2] ?? '' );
			if ( self::SLUG === $slug ) {
				$first[] = $item;
			} elseif ( 0 === strpos( $slug, self::OWN_PREFIX ) || false !== strpos( $slug, 'post_type=' . CollectionPostType::NAME ) ) {
				$own[] = $item;
			} else {
				$others[] = $item;
			}
		}
		// The list of collections leads this plugin's group.
		usort( $own, static fn( $a, $b ): int => ( 0 === strpos( (string) $a[2], self::OWN_PREFIX ) ) <=> ( 0 === strpos( (string) $b[2], self::OWN_PREFIX ) ) );

		$submenu[ self::SLUG ] = array_merge( $first, $own, $others ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the order of this plugin's own entries in the shared menu.
	}

	/** The old Status address still opens: it leads to Diagnostics. */
	public function forward_old_address(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which page was asked for; nothing is changed.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
		$type = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : '';
		// phpcs:enable
		if ( 'edit.php' === $pagenow && self::OLD_STATUS_PAGE === $page && CollectionPostType::NAME === $type ) {
			wp_safe_redirect( self::url( self::DIAGNOSTICS ) );
			exit;
		}
	}

	public function dashboard(): void {
		$this->page( __( 'Scouting Memories', 'scouting-memories-discovery' ), 'sm_hds_dashboard' );
	}

	public function diagnostics(): void {
		$this->page( __( 'Diagnostics', 'scouting-memories-discovery' ), 'sm_hds_diagnostics' );
	}

	public function settings(): void {
		$this->page( __( 'Settings', 'scouting-memories-discovery' ), 'sm_hds_settings' );
	}

	private function page( string $title, string $action ): void {
		echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
		/**
		 * Each Scouting Memories plugin prints its own card or section here (shared
		 * contract, sections 7 and 14).
		 */
		do_action( $action ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the three shared action names of the contract.
		echo '</div>';
	}

	private function has( string $page ): bool {
		global $submenu;
		foreach ( (array) ( $submenu[ self::SLUG ] ?? array() ) as $item ) {
			if ( $page === ( $item[2] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}
}
