<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's place in the dashboard menu (shared contract, section 14).
 *
 * One job: add this plugin's two pages, "Archive Analysis" and "Card Discovery Laboratory",
 * under the shared menu "Scouting Memories", and add the shared menu and its three shared
 * pages (Dashboard, Diagnostics, Settings) when no other plugin has added them yet. On a
 * shared page each plugin prints its own part and checks the reader's rights itself.
 */
final class Menu {

	public const PARENT      = 'scouting-memories';
	public const DIAGNOSTICS = 'scouting-memories-diagnostics';
	public const SETTINGS    = 'scouting-memories-settings';

	/** The right the shared menu, its Dashboard and its Diagnostics page ask for. */
	private const SHARED_RIGHT = 'edit_posts';

	public function __construct(
		private ArchiveAnalysisScreen $screen,
		private LaboratoryScreen $laboratory
	) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add' ) );
		// Late, so the two shared pages come after every plugin's own pages.
		add_action( 'admin_menu', array( $this, 'add_shared_pages' ), 99 );
	}

	public function add(): void {
		if ( empty( $GLOBALS['admin_page_hooks'][ self::PARENT ] ) ) {
			add_menu_page(
				'Scouting Memories',
				'Scouting Memories',
				self::SHARED_RIGHT,
				self::PARENT,
				array( self::class, 'dashboard' ),
				'dashicons-archive',
				27
			);
			add_submenu_page( self::PARENT, 'Scouting Memories', 'Dashboard', self::SHARED_RIGHT, self::PARENT, array( self::class, 'dashboard' ) );
		}

		$hook = add_submenu_page(
			self::PARENT,
			'Archive Analysis',
			'Archive Analysis',
			Capabilities::VIEW_REPORTS,
			ArchiveAnalysisScreen::PAGE,
			array( $this->screen, 'render' )
		);
		if ( $hook ) {
			// The page's style sheet and script load on this page only.
			add_action( 'load-' . $hook, fn() => add_action( 'admin_enqueue_scripts', array( $this->screen, 'enqueue' ) ) );
		}

		$hook = add_submenu_page(
			self::PARENT,
			'Card Discovery Laboratory',
			'Card Discovery Laboratory',
			Capabilities::VIEW_REPORTS,
			LaboratoryScreen::PAGE,
			array( $this->laboratory, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, fn() => add_action( 'admin_enqueue_scripts', array( $this->laboratory, 'enqueue' ) ) );
		}
	}

	public function add_shared_pages(): void {
		if ( ! self::has_page( self::DIAGNOSTICS ) ) {
			add_submenu_page( self::PARENT, 'Diagnostics', 'Diagnostics', self::SHARED_RIGHT, self::DIAGNOSTICS, array( self::class, 'diagnostics' ) );
		}
		if ( ! self::has_page( self::SETTINGS ) ) {
			add_submenu_page( self::PARENT, 'Settings', 'Settings', 'manage_options', self::SETTINGS, array( self::class, 'settings' ) );
		}
	}

	/** The shared Dashboard page: each plugin prints its own card. */
	public static function dashboard(): void {
		echo '<div class="wrap"><h1>Scouting Memories</h1>';
		echo '<p>Each part of the Historical Discovery System that is switched on shows its card here.</p>';
		echo '<div class="sm-hds-dashboard" style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start;">';
		/** Shared contract, section 7: each plugin prints its own card. */
		do_action( 'sm_hds_dashboard' );
		echo '</div></div>';
	}

	/** The shared Diagnostics page: each plugin prints its own section. */
	public static function diagnostics(): void {
		echo '<div class="wrap"><h1>Diagnostics</h1>';
		echo '<p>Each part of the Historical Discovery System that is switched on shows its own checks here. Nothing on this page changes anything.</p>';
		/** Shared contract, section 14: each plugin prints its own section and checks the reader's rights itself. */
		do_action( 'sm_hds_diagnostics' );
		echo '</div>';
	}

	/** The shared Settings page: each plugin prints and saves its own section. */
	public static function settings(): void {
		echo '<div class="wrap"><h1>Settings</h1>';
		echo '<p>Each part of the Historical Discovery System that is switched on shows its own settings here, with its own Save button.</p>';
		/** Shared contract, section 14: each plugin prints and saves its own section. */
		do_action( 'sm_hds_settings' );
		echo '</div>';
	}

	/** True when some plugin has already added a page with this address under the shared menu. */
	private static function has_page( string $slug ): bool {
		foreach ( (array) ( $GLOBALS['submenu'][ self::PARENT ] ?? array() ) as $item ) {
			if ( isset( $item[2] ) && $slug === $item[2] ) {
				return true;
			}
		}
		return false;
	}
}
