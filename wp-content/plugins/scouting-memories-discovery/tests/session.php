<?php
/**
 * A short dashboard session for the tests, made without any password.
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/session.php start smtest_admin
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/session.php stop smtest_admin <token>
 *
 * "start" opens a one-hour session for a TEST user (the name must begin with smtest_) and
 * prints the two cookies a browser needs, as one line of JSON. "stop" ends that session.
 * Words after the name on "start" are names of actions: for each, the one-time key (nonce)
 * WordPress would hand that session on a dashboard screen is printed too, so a test can
 * send what a screen would send without opening the screen.
 * No password is read, set or printed, and nothing but WordPress's own list of that user's
 * sessions is written. For a test site only: it refuses to run anywhere but under WP-CLI.
 *
 * @package ScoutingMemories\Discovery
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$smd_command = (string) ( $args[0] ?? '' );
$smd_login   = (string) ( $args[1] ?? '' );

if ( 0 !== strpos( $smd_login, 'smtest_' ) ) {
	WP_CLI::error( 'Only a test user (smtest_...) may be used.' );
}
$smd_user = get_user_by( 'login', $smd_login );
if ( ! $smd_user ) {
	WP_CLI::error( 'There is no user ' . $smd_login . ' on this site.' );
}
$smd_sessions = WP_Session_Tokens::get_instance( $smd_user->ID );

if ( 'stop' === $smd_command ) {
	$smd_sessions->destroy( (string) ( $args[2] ?? '' ) );
	echo wp_json_encode( array( 'stopped' => true ) );
	return;
}
if ( 'start' !== $smd_command ) {
	WP_CLI::error( 'Say "start" or "stop".' );
}

$smd_until     = time() + HOUR_IN_SECONDS;
$smd_token     = $smd_sessions->create( $smd_until );
$smd_logged_in = wp_generate_auth_cookie( $smd_user->ID, $smd_until, 'logged_in', $smd_token );

// WordPress ties a key to the person and to their session, which it reads from the cookie.
$_COOKIE[ LOGGED_IN_COOKIE ] = $smd_logged_in;
wp_set_current_user( $smd_user->ID );
$smd_keys = array();
foreach ( array_slice( $args, 2 ) as $smd_action ) {
	$smd_keys[ (string) $smd_action ] = wp_create_nonce( (string) $smd_action );
}

echo wp_json_encode(
	array(
		'user_id' => (int) $smd_user->ID,
		'token'   => $smd_token,
		'cookies' => array(
			array(
				'name'  => SECURE_AUTH_COOKIE,
				'value' => wp_generate_auth_cookie( $smd_user->ID, $smd_until, 'secure_auth', $smd_token ),
			),
			array(
				'name'  => LOGGED_IN_COOKIE,
				'value' => $smd_logged_in,
			),
		),
		'keys'    => $smd_keys,
	)
);
