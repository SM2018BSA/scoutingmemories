<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's card on the shared page Scouting Memories > Dashboard.
 *
 * One job: say in a few lines how far the newest scan is, with a link to the page.
 */
final class DashboardCard {

	public function __construct( private Services $services ) {}

	public function register(): void {
		/** Shared contract, section 7: each plugin prints its own card. */
		add_action( 'sm_hds_dashboard', array( $this, 'render' ) );
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			return;
		}
		echo '<div class="card" style="max-width:420px;margin:0;">';
		echo '<h2 class="title">Archive Analysis</h2>';
		echo '<p>Reads the archive and reports what it is about. It changes nothing.</p>';
		echo '<p>' . esc_html( OverviewView::status_line( $this->services->scans()->progress() ) ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( ScreenUrl::to() ) . '">Open Archive Analysis</a> ';
		echo '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => LaboratoryScreen::PAGE ), admin_url( 'admin.php' ) ) ) . '">Open the Card Discovery Laboratory</a></p>';
		echo '</div>';
	}
}
