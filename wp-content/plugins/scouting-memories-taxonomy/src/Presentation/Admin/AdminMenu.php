<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Rest\RestRoutes;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's pages in the dashboard menu.
 *
 * One job: add the pages under the shared menu "Scouting Memories" (contract section 14:
 * the menu and its Dashboard, Diagnostics and Settings pages are added only when no other
 * plugin has added them yet), and load the built screen file on the three pages that use
 * it. What each page shows lives in its own class.
 */
final class AdminMenu {

	public const PARENT      = 'scouting-memories';
	public const DIAGNOSTICS = 'scouting-memories-diagnostics';
	public const SETTINGS    = 'scouting-memories-settings';

	/** The three pages drawn by the built screen file: page slug => screen name. */
	private const SCREENS = array(
		'smt-rules'  => 'rules',
		'smt-queue'  => 'queue',
		'smt-review' => 'review',
	);

	public function __construct( private Services $services ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_pages' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_assets' ) );
		add_action( 'sm_hds_dashboard', array( new DashboardCard( $this->services ), 'render' ) );
		add_action( 'sm_hds_diagnostics', array( new DiagnosticsSection( $this->services ), 'render' ) );
		add_action( 'sm_hds_settings', array( new SettingsSection( $this->services ), 'render' ) );
	}

	public function add_pages(): void {
		global $admin_page_hooks;
		if ( empty( $admin_page_hooks[ self::PARENT ] ) ) {
			add_menu_page( 'Scouting Memories', 'Scouting Memories', 'edit_posts', self::PARENT, array( self::class, 'dashboard' ), 'dashicons-book-alt', 27 );
			add_submenu_page( self::PARENT, 'Scouting Memories', 'Dashboard', 'edit_posts', self::PARENT, array( self::class, 'dashboard' ) );
		}

		$s     = $this->services;
		$pages = array(
			array( 'smt-dictionaries', 'Historical Dictionaries', 'smt_manage_vocabulary', array( new DictionaryPage( $s ), 'render' ) ),
			array( 'smt-taxonomy', 'Taxonomy Manager', 'smt_review', array( new SubjectTreePage( $s ), 'render' ) ),
			array( 'smt-rules', 'Classification Rules', 'smt_manage_rules', array( $this, 'screen' ) ),
			array( 'smt-queue', 'Processing Queue', 'smt_run_queue', array( $this, 'screen' ) ),
			array( 'smt-review', 'Historian Review', 'smt_review', array( $this, 'screen' ) ),
			array( 'smt-history', 'Processing History', 'smt_review', array( new HistoryPage( $s ), 'render' ) ),
			array( 'smt-rollback', 'Rollback', 'smt_apply_classifications', array( new RollbackPage( $s ), 'render' ) ),
		);
		foreach ( $pages as list( $slug, $title, $right, $render ) ) {
			add_submenu_page( self::PARENT, $title, $title, $right, $slug, $render );
		}

		// The two shared pages. Each plugin prints its own section on them.
		if ( ! self::has_page( self::DIAGNOSTICS ) ) {
			add_submenu_page( self::PARENT, 'Diagnostics', 'Diagnostics', 'edit_posts', self::DIAGNOSTICS, array( self::class, 'diagnostics' ) );
		}
		if ( ! self::has_page( self::SETTINGS ) ) {
			add_submenu_page( self::PARENT, 'Settings', 'Settings', 'manage_options', self::SETTINGS, array( self::class, 'settings' ) );
		}
	}

	/** Whether a page with this slug is already under the shared menu. */
	private static function has_page( string $slug ): bool {
		global $submenu;
		foreach ( (array) ( $submenu[ self::PARENT ] ?? array() ) as $item ) {
			if ( ( $item[2] ?? '' ) === $slug ) {
				return true;
			}
		}
		return false;
	}

	/** The shared Diagnostics page: each plugin that is switched on prints its own section. */
	public static function diagnostics(): void {
		echo '<div class="wrap"><h1>Diagnostics</h1>';
		do_action( 'sm_hds_diagnostics' );
		echo '</div>';
	}

	/** The shared Settings page: each plugin that is switched on prints and saves its own section. */
	public static function settings(): void {
		echo '<div class="wrap"><h1>Settings</h1>';
		do_action( 'sm_hds_settings' );
		echo '</div>';
	}

	/** The shared Dashboard page: each plugin that is switched on prints its own card. */
	public static function dashboard(): void {
		echo '<div class="wrap"><h1>Scouting Memories</h1><div class="smt-cards">';
		do_action( 'sm_hds_dashboard' );
		echo '</div></div>';
	}

	/** A page drawn by the built screen file. */
	public function screen(): void {
		$page = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only names the page.
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		echo '<div id="smt-app" data-screen="' . esc_attr( self::SCREENS[ $page ] ?? 'review' ) . '"><p>Loading…</p></div></div>';
	}

	public function add_assets( string $hook ): void {
		$page = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( self::PARENT, self::DIAGNOSTICS, self::SETTINGS ), true ) && 0 !== strpos( $page, 'smt-' ) ) {
			return;
		}
		wp_enqueue_style( 'smt-pages', plugins_url( 'assets/pages.css', SMT_FILE ), array(), SMT_VERSION . '-' . (string) @filemtime( SMT_DIR . 'assets/pages.css' ) );
		if ( 'smt-dictionaries' === $page ) {
			wp_enqueue_script( 'smt-pages', plugins_url( 'assets/js/pages.js', SMT_FILE ), array(), SMT_VERSION . '-' . (string) @filemtime( SMT_DIR . 'assets/js/pages.js' ), true );
		}

		if ( ! isset( self::SCREENS[ $page ] ) ) {
			return;
		}
		$built = SMT_DIR . 'assets/admin/app.js';
		$stamp = file_exists( $built ) ? (string) filemtime( $built ) : SMT_VERSION;
		wp_enqueue_style( 'smt-app', plugins_url( 'assets/admin/app.css', SMT_FILE ), array(), $stamp );
		wp_enqueue_script( 'smt-app', plugins_url( 'assets/admin/app.js', SMT_FILE ), array(), $stamp, true );
		wp_add_inline_script(
			'smt-app',
			'window.smtApp = ' . wp_json_encode(
				array(
					'rest'    => esc_url_raw( rest_url( RestRoutes::SPACE ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'rights'  => array_fill_keys( array_filter( array_keys( Config::rights() ), 'current_user_can' ), true ),
					'modes'   => JobMode::LABELS,
					'limits'  => array(
						'batch_size'       => $this->services->settings()->batch_size(),
						'preview_memories' => Config::limit( 'preview_memories' ),
					),
					'pages'   => array(
						'dictionaries' => admin_url( 'admin.php?page=smt-dictionaries' ),
						'review'       => admin_url( 'admin.php?page=smt-review' ),
						'queue'        => admin_url( 'admin.php?page=smt-queue' ),
						'rules'        => admin_url( 'admin.php?page=smt-rules' ),
						'rollback'     => admin_url( 'admin.php?page=smt-rollback' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
