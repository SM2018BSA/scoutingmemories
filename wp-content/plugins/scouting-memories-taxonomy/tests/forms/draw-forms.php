<?php
/**
 * Draws every published form of Scouting Forms as four kinds of visitor and prints what was
 * drawn, so two runs can be compared line by line (before and after a change, or with this
 * plugin switched off and on). It only reads: nothing is sent and nothing is saved.
 *
 * Values that differ on every draw are replaced by a fixed word: the form's security code,
 * the spam guard's time and signature.
 *
 * Run, with this plugin switched off for the run:
 *   ddev wp --skip-plugins=scouting-memories-taxonomy eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/draw-forms.php
 * and with it on:
 *   ddev wp eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/draw-forms.php
 *
 * @package ScoutingMemories\Taxonomy
 */

global $wpdb;

$forms = $wpdb->get_col( "SELECT id FROM {$wpdb->prefix}frm_forms WHERE status = 'published' AND is_template = 0 AND ( parent_form_id IS NULL OR parent_form_id = 0 ) ORDER BY id" );
$users = array( '', 'smtest_subscriber', 'smtest_historian', 'smtest_admin' );

$same_every_time = static function ( string $html ): string {
	$html = (string) preg_replace( '/(name="_sm_form_nonce" value=")[^"]*/', '$1NONCE', $html );
	$html = (string) preg_replace( '/(name="sm_ts" value=")\d+/', '$1TIME', $html );
	$html = (string) preg_replace( '/(name="sm_ts_sig" value=")[^"]*/', '$1SIGNATURE', $html );
	return $html;
};

foreach ( $users as $login ) {
	$user = '' === $login ? null : get_user_by( 'login', $login );
	wp_set_current_user( $user ? $user->ID : 0 );
	foreach ( $forms as $form_id ) {
		$html = $same_every_time( (string) do_shortcode( '[sm_form id="' . (int) $form_id . '"]' ) );
		printf( "=== form %d as %s: %d characters, %s\n", $form_id, '' === $login ? 'a visitor' : $login, strlen( $html ), sha1( $html ) );
		echo $html, "\n";
	}
}
printf( "=== scripts queued: %s\n", implode( ', ', wp_scripts()->queue ) );
