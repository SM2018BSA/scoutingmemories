<?php
namespace ScoutingMemories\Analysis;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CliCommand;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyController;
use ScoutingMemories\Analysis\Infrastructure\WordPress\LaboratoryController;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RestController;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Presentation\Admin\ArchiveAnalysisScreen;
use ScoutingMemories\Analysis\Presentation\Admin\CsvExport;
use ScoutingMemories\Analysis\Presentation\Admin\DashboardCard;
use ScoutingMemories\Analysis\Presentation\Admin\LaboratoryScreen;
use ScoutingMemories\Analysis\Presentation\Admin\Menu;
use ScoutingMemories\Analysis\Presentation\Admin\SettingsView;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Starts the plugin.
 *
 * One job: hook each part of the plugin into WordPress. The plugin reads the archive and
 * writes only to its own tables (wp_sma_*) and its own options (sma_*). It adds nothing to
 * the public website and changes no memory, term or setting. What a person approves in the
 * Card Discovery Laboratory is handed to the plugin that owns it, through that plugin's API.
 */
final class Plugin {

	private static ?Services $services = null;

	public static function services(): Services {
		if ( null === self::$services ) {
			self::$services = new Services();
		}
		return self::$services;
	}

	public static function boot(): void {
		Schema::ensure();
		( new Capabilities() )->register();

		// Shared contract, section 2: say which contract this plugin follows.
		add_filter(
			'sm_hds_contract_versions',
			static function ( $versions ) {
				$versions                              = is_array( $versions ) ? $versions : array();
				$versions['scouting-memories-analysis'] = SMA_CONTRACT;
				return $versions;
			}
		);

		// Shared contract, section 6.3: other code reaches this plugin with
		// apply_filters( 'sm_analysis_api', null ), from "init" priority 20 on.
		add_filter( 'sm_analysis_api', static fn() => self::services()->api() );

		add_action(
			'rest_api_init',
			static function (): void {
				( new RestController( self::services()->scans() ) )->register();
				( new LaboratoryController( self::services()->laboratory(), self::services()->decisions(), self::services()->ticked() ) )->register();
				( new HierarchyController( self::services()->hierarchy_view(), self::services()->hierarchy_decisions(), self::services()->manual_recommendations(), self::services()->draft_tree() ) )->register();
			}
		);

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'sm-analysis', new CliCommand( self::services() ) );
		}

		if ( is_admin() ) {
			$screen = new ArchiveAnalysisScreen( self::services() );
			( new Menu( $screen, new LaboratoryScreen() ) )->register();
			( new CsvExport( self::services() ) )->register();
			( new SettingsView( self::services() ) )->register();
			( new DashboardCard( self::services() ) )->register();
		}
	}

	/** Switching on makes the plugin's own tables. Nothing else is written. */
	public static function activate(): void {
		Schema::install();
	}

	/**
	 * Switching off removes nothing: the tables and options stay, so switching on again
	 * shows the same reports. No role is changed at any time (rights are worked out from
	 * the role while the plugin is on), so there is nothing to undo.
	 */
	public static function deactivate(): void {}
}
