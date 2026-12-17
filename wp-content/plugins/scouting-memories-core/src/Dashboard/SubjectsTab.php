<?php
namespace ScoutingMemories\Core\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The My Account page's Subjects tab: the Historical Dictionaries of the Scouting Memories
 * Taxonomy plugin, kept from the front of the site.
 *
 * One job: say whether the tab is there and hand the theme's script what it needs. The tab
 * keeps nothing itself and decides nothing: every list, change and permission comes from
 * the Taxonomy plugin's own REST routes (namespace sm-taxonomy/v1), which check the right
 * smt_manage_vocabulary on every request. Without that plugin the tab is not shown.
 */
final class SubjectsTab {

	/** The Taxonomy plugin's REST namespace (its RestRoutes::SPACE). */
	private const SPACE = 'sm-taxonomy/v1';

	/** The Taxonomy plugin's right to keep the dictionaries. */
	private const RIGHT = 'smt_manage_vocabulary';

	/** True when the Taxonomy plugin is switched on and the person may keep its dictionaries. */
	public static function can_use(): bool {
		return is_user_logged_in()
			&& null !== apply_filters( 'sm_taxonomy_api', null )
			&& current_user_can( self::RIGHT );
	}

	/** What the theme's script (javascript/subjects.js) is handed. */
	public static function page_data(): array {
		return array(
			'endpoint' => esc_url_raw( rest_url( self::SPACE ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'admin'    => esc_url_raw( admin_url( 'admin.php?page=smt-dictionaries' ) ),
		);
	}
}
