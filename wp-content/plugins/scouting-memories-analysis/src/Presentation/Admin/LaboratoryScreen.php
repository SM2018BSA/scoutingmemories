<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RestController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page Scouting Memories > Card Discovery Laboratory.
 *
 * One job: print the empty frame the Laboratory is drawn in and load its script. The page
 * itself is a Vue 3 application (admin/src, built to assets/admin/laboratory.js); it talks
 * to this plugin's own addresses (sm-analysis/v1) with the signed-in person's cookie and a
 * one-time key, and every address checks the person's right again.
 */
final class LaboratoryScreen {

	public const PAGE = 'sma-laboratory';

	public function enqueue(): void {
		$script = SMA_DIR . 'assets/admin/laboratory.js';
		$style  = SMA_DIR . 'assets/admin/laboratory.css';
		if ( ! is_readable( $script ) ) {
			return;
		}
		$version = SMA_VERSION . '-' . (string) filemtime( $script );
		if ( is_readable( $style ) ) {
			wp_enqueue_style( 'sma-laboratory', plugins_url( 'assets/admin/laboratory.css', SMA_FILE ), array(), $version );
		}
		wp_enqueue_script( 'sma-laboratory', plugins_url( 'assets/admin/laboratory.js', SMA_FILE ), array(), $version, true );
		wp_add_inline_script(
			'sma-laboratory',
			'window.smaLaboratory = ' . wp_json_encode(
				array(
					'root'       => esc_url_raw( rest_url( RestController::NAMESPACE ) ),
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'mayDecide'  => current_user_can( Capabilities::DECIDE ),
					'scanUrl'    => ScreenUrl::to(),
					'reportsUrl' => ScreenUrl::to( array( 'report' => 'candidates' ) ),
				)
			) . ';',
			'before'
		);
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( 'You may not see the Card Discovery Laboratory.', 403 );
		}
		echo '<div class="wrap">';
		echo '<h1>Card Discovery Laboratory</h1>';
		echo '<p class="description" style="max-width:60em">The candidates the newest finished scan found, with what speaks for each. Approving a subject or a rule hands it to the historical dictionary as a candidate entry or a draft rule; nothing is published, no memory is filed and no memory is changed from this page.</p>';
		if ( ! is_readable( SMA_DIR . 'assets/admin/laboratory.js' ) ) {
			Message::enqueue_style();
			Message::show( Message::ERROR, 'The file assets/admin/laboratory.js is missing from the plugin, so this page cannot be drawn. The plugin folder is not complete.' );
		}
		echo '<div id="sma-laboratory" class="sma-lab"><noscript>This page needs JavaScript.</noscript></div>';
		echo '</div>';
	}
}
