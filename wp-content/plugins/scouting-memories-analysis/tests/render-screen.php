<?php
/**
 * Draws the Archive Analysis page the way an administrator sees it, without a browser.
 *
 * Run: ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/render-screen.php <tab> [show] [search]
 * <tab> is "overview", "settings", "dashboard", a report's short name, "phrase:<text>" or "candidate:<title>".
 * It prints the page's HTML. It writes nothing.
 */

use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Plugin;
use ScoutingMemories\Analysis\Presentation\Admin\ArchiveAnalysisScreen;
use ScoutingMemories\Analysis\Presentation\Admin\Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sma_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );

$sma_tab  = (string) ( $args[0] ?? 'overview' );
$sma_run  = Plugin::services()->runs()->latest_with_status( RunRepository::COMPLETED );
$_GET     = array( 'page' => ArchiveAnalysisScreen::PAGE );
if ( 'dashboard' === $sma_tab ) {
	( new \ScoutingMemories\Analysis\Presentation\Admin\DashboardCard( Plugin::services() ) )->register();
	Menu::dashboard();
	return;
}
if ( str_starts_with( $sma_tab, 'phrase:' ) && $sma_run ) {
	$sma_found    = Plugin::services()->reports()->phrase_detail()->by_phrase( $sma_run, substr( $sma_tab, 7 ), 1 );
	$_GET['view'] = 'phrase';
	$_GET['id']   = (string) ( $sma_found['term_id'] ?? 0 );
} elseif ( str_starts_with( $sma_tab, 'candidate:' ) && $sma_run ) {
	$sma_found    = Plugin::services()->reports()->candidate_detail()->by_title( $sma_run, substr( $sma_tab, 10 ) );
	$_GET['view'] = 'candidate';
	$_GET['id']   = (string) ( $sma_found['recommendation_id'] ?? 0 );
} elseif ( 'overview' !== $sma_tab ) {
	$_GET['report'] = $sma_tab;
}
if ( isset( $args[1] ) ) {
	$_GET['show'] = (string) $args[1];
}
if ( isset( $args[2] ) ) {
	$_GET['s'] = (string) $args[2];
}

( new ArchiveAnalysisScreen( Plugin::services() ) )->render();
