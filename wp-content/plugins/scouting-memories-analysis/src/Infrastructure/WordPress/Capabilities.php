<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may see the reports, run a scan and decide a recommendation.
 *
 * One job: answer WordPress's permission question for the three rights of this plugin from
 * the person's ROLE (config "roles"; shared contract, section 11). Nothing is written to
 * the roles in the database, so switching the plugin off leaves no trace there.
 */
final class Capabilities {

	public const VIEW_REPORTS = 'sma_view_reports';
	public const RUN_SCANS    = 'sma_run_scans';
	public const DECIDE       = 'sma_decide_recommendations';

	/** The right to manage discovery collections, as the shared contract names it (section 13). It belongs to Scouting Memories Discovery. */
	public const MAKE_COLLECTIONS = 'edit_sm_collections';

	public function register(): void {
		add_filter( 'user_has_cap', array( $this, 'grant' ), 20, 4 );
	}

	/**
	 * @param array<string,bool> $allcaps What the person may do.
	 * @param string[]           $caps    What is being asked.
	 * @param array<int,mixed>   $args    The question's details.
	 * @param \WP_User           $user    The person.
	 * @return array<string,bool>
	 */
	public function grant( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $allcaps;
		}
		$roles = Config::roles();
		foreach ( (array) $caps as $cap ) {
			if ( is_string( $cap ) && isset( $roles[ $cap ] ) && array_intersect( $roles[ $cap ], (array) $user->roles ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}
}
