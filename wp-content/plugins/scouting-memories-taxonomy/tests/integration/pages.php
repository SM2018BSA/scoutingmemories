<?php
/**
 * Integration check that every dashboard page of the plugin draws without a PHP notice.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/pages.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Presentation\Admin;

$s      = ScoutingMemories\Taxonomy\Plugin::services();
$failed = 0;
$notes  = array();
set_error_handler(
	static function ( $number, $text, $file, $line ) use ( &$notes ) {
		$notes[] = "$text ($file:$line)";
		return true;
	}
);
// On the command line WordPress is not "in the dashboard", so the menu is set up here.
$menu = new Admin\AdminMenu( $s );
$menu->register();

$pages = array(
	'Historical Dictionaries' => array( new Admin\DictionaryPage( $s ), 'render' ),
	'Taxonomy Manager'        => array( new Admin\SubjectTreePage( $s ), 'render' ),
	'Processing History'      => array( new Admin\HistoryPage( $s ), 'render' ),
	'Rollback'                => array( new Admin\RollbackPage( $s ), 'render' ),
	'Diagnostics'             => array( Admin\AdminMenu::class, 'diagnostics' ),
	'Settings'                => array( Admin\AdminMenu::class, 'settings' ),
	'Dashboard card'          => array( new Admin\DashboardCard( $s ), 'render' ),
);
foreach ( $pages as $name => $render ) {
	$notes = array();
	ob_start();
	$render();
	$html = (string) ob_get_clean();
	$ok   = ! $notes && strlen( $html ) > 200 && substr_count( $html, '<form' ) === substr_count( $html, '</form>' ) && substr_count( $html, '<table' ) === substr_count( $html, '</table>' );
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $name . ' (' . strlen( $html ) . ' characters)' . ( $notes ? '  => ' . implode( ' | ', array_slice( $notes, 0, 3 ) ) : '' ) . "\n";
	$failed += $ok ? 0 : 1;
	if ( 'Diagnostics' === $name ) {
		echo '      ' . trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( str_replace( array( '</td>', '</th>' ), array( ' | ', ': ' ), substr( $html, (int) strpos( $html, 'Historical subjects (Scouting Memories Taxonomy)' ), 1600 ) ) ) ) ) . "\n";
	}
}
restore_error_handler();

// Contract section 14: the shared menu and its Dashboard, Diagnostics and Settings pages exist once, however often they are asked for.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
global $submenu, $admin_page_hooks;
$menu->add_pages();
$menu->add_pages();
$slugs  = array_count_values( array_column( (array) ( $submenu['scouting-memories'] ?? array() ), 2 ) );
$rights = array_column( (array) ( $submenu['scouting-memories'] ?? array() ), 1, 2 );
$ok     = 1 === ( $slugs['scouting-memories-diagnostics'] ?? 0 ) && 1 === ( $slugs['scouting-memories-settings'] ?? 0 ) && ! isset( $slugs['smt-diagnostics'] )
	&& 'edit_posts' === $rights['scouting-memories-diagnostics'] && 'manage_options' === $rights['scouting-memories-settings'] && ! empty( $admin_page_hooks['scouting-memories'] );
echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . 'the shared Diagnostics (edit_posts) and Settings (manage_options) pages are under the shared menu once' . ( $ok ? '' : '  => ' . wp_json_encode( array( $slugs, $rights ) ) ) . "\n";
$failed += $ok ? 0 : 1;

ob_start();
Admin\AdminMenu::diagnostics();
$diagnostics = (string) ob_get_clean();
ob_start();
Admin\AdminMenu::settings();
$settings = (string) ob_get_clean();
$ok       = false !== strpos( $diagnostics, 'Table <code>' ) && false !== strpos( $settings, 'name="batch_size"' ) && false === strpos( $diagnostics, 'name="batch_size"' );
echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . "this plugin's diagnostics are a section on sm_hds_diagnostics and its settings a section on sm_hds_settings\n";
$failed += $ok ? 0 : 1;

wp_set_current_user( (int) get_user_by( 'login', 'smtest_subscriber' )->ID );
ob_start();
do_action( 'sm_hds_diagnostics' );
do_action( 'sm_hds_settings' );
$nothing = (string) ob_get_clean();
$ok      = false === strpos( $nothing, 'Scouting Memories Taxonomy' );
echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . "a subscriber is shown neither section\n";
$failed += $ok ? 0 : 1;

// A sentence with a number reads right for one and for many.
$plural = \ScoutingMemories\Taxonomy\Presentation\Plural::class;
$ok     = '1 candidate' === $plural::of( 1, '%d candidate', '%d candidates' ) && '0 candidates' === $plural::of( 0, '%d candidate', '%d candidates' ) && '24 candidates' === $plural::of( 24, '%d candidate', '%d candidates' );
echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . "one and many: 1 candidate, 0 candidates, 24 candidates\n";
$failed += $ok ? 0 : 1;
wp_set_current_user( (int) get_user_by( 'login', 'smtest_admin' )->ID );
ob_start();
( new \ScoutingMemories\Taxonomy\Presentation\Admin\DictionaryPage( \ScoutingMemories\Taxonomy\Plugin::services() ) )->render();
$html  = (string) ob_get_clean();
$count = preg_match( '#<strong>(\d+)</strong> (candidates?) ·#', $html, $m ) ? array( (int) $m[1], $m[2] ) : array( -1, '' );
$ok    = $count[0] >= 0 && ( 1 === $count[0] ? 'candidate' : 'candidates' ) === $count[1];
echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . "Historical Dictionaries counts its candidates in the right form ({$count[0]} {$count[1]})\n";
$failed += $ok ? 0 : 1;
echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
