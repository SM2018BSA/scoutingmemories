<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's section on the shared Settings page (contract section 14).
 *
 * One job: offer the two settings of the queue. They can only make a step smaller, never
 * larger than the limits of the contract. Saving goes through AdminActions, which checks
 * the right again.
 */
final class SettingsSection {

	public function __construct( private Services $services ) {}

	public function render(): void {
		if ( ! current_user_can( 'smt_run_queue' ) ) {
			return;
		}
		$settings = $this->services->settings();

		echo '<div class="smt-page smt-section"><h2>Historical subjects (Scouting Memories Taxonomy)</h2>';
		AdminActions::print_note();
		echo '<p>How much the Processing Queue does in one step. The largest allowed is ' . (int) Config::limit( 'batch_size' ) . ' memories and ' . (int) Config::limit( 'batch_seconds' ) . ' seconds; a smaller number makes each step lighter and the whole job slower.</p>';
		echo AdminActions::form( 'save_settings', array(), 'smt-form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in AdminActions::form.
		printf( '<p><label>Memories in one step<br><input type="number" name="batch_size" min="1" max="%d" value="%d"></label></p>', (int) Config::limit( 'batch_size' ), (int) $settings->batch_size() );
		printf( '<p><label>Seconds in one step<br><input type="number" name="batch_seconds" min="1" max="%d" value="%d"></label></p>', (int) Config::limit( 'batch_seconds' ), (int) $settings->batch_seconds() );
		echo '<p><button class="button button-primary">Save the queue settings</button></p></form></div>';
	}
}
