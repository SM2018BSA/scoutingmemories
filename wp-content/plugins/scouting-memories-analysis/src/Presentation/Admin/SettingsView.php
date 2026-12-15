<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Settings;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's settings and checks.
 *
 * One job: the two numbers a person may lower (how much one step reads), and a list of
 * checks: what the plugin can reach, and exactly what it has stored. They are shown in
 * three places: the tab "Settings and checks" of the Archive Analysis page, and this
 * plugin's own section of the shared pages Scouting Memories > Settings and Scouting
 * Memories > Diagnostics (shared contract, section 14). Each place checks the reader's
 * rights itself.
 */
final class SettingsView {

	public const ACTION = 'sma_save_settings';

	public function __construct( private Services $services ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
		add_action( 'sm_hds_settings', array( $this, 'shared_settings' ) );
		add_action( 'sm_hds_diagnostics', array( $this, 'shared_checks' ) );
	}

	/** This plugin's section of the shared Settings page. */
	public function shared_settings(): void {
		if ( ! current_user_can( Capabilities::RUN_SCANS ) ) {
			return;
		}
		Message::enqueue_style();
		echo '<div class="sma"><h2>Archive Analysis</h2>';
		$this->settings_form( 'shared' );
		echo '</div>';
	}

	/** This plugin's section of the shared Diagnostics page. */
	public function shared_checks(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			return;
		}
		Message::enqueue_style();
		echo '<div class="sma"><h2>Archive Analysis</h2>';
		$this->checks();
		echo '</div>';
	}

	public function save(): void {
		if ( ! current_user_can( Capabilities::RUN_SCANS ) ) {
			wp_die( 'You may not change these settings.', 403 );
		}
		check_admin_referer( self::ACTION );
		$typed   = array(
			'batch_size' => isset( $_POST['batch_size'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_size'] ) ) : '',
			'time_limit' => isset( $_POST['time_limit'] ) ? sanitize_text_field( wp_unslash( $_POST['time_limit'] ) ) : '',
		);
		if ( isset( $_POST['smallest_sub_collection'] ) ) {
			$typed['smallest_sub_collection'] = sanitize_text_field( wp_unslash( $_POST['smallest_sub_collection'] ) );
		}
		$refused = $this->services->settings()->refused_field( $typed );
		if ( '' === $refused ) {
			$before = $this->services->settings()->smallest_sub_collection();
			$this->services->settings()->save( $typed );
			// The recommended hierarchy depends on the smallest sub-collection: it is worked out again at once.
			if ( $before !== $this->services->settings()->smallest_sub_collection() ) {
				$this->services->manual_recommendations()->rebuild();
			}
			$answer = array( 'sma_saved' => 1 );
		} else {
			// Nothing is saved; the page the person comes back to says which box and what was typed.
			$answer = array(
				'sma_refused' => $refused,
				'sma_typed'   => substr( $typed[ $refused ], 0, 20 ),
			);
		}
		$from_shared = isset( $_POST['sma_from'] ) && 'shared' === sanitize_key( wp_unslash( $_POST['sma_from'] ) );
		wp_safe_redirect(
			add_query_arg(
				array_map( 'rawurlencode', array_map( 'strval', $answer ) ),
				$from_shared
					? add_query_arg( array( 'page' => Menu::SETTINGS ), admin_url( 'admin.php' ) )
					: ScreenUrl::to( array( 'report' => 'settings' ) )
			)
		);
		exit;
	}

	/** The tab "Settings and checks" of the Archive Analysis page. */
	public function render(): void {
		echo '<h2>Settings</h2>';
		$this->settings_form( 'tab' );
		echo '<h2>Checks</h2>';
		$this->checks();
	}

	/** @param string $from "tab" or "shared": where Save goes back to. */
	private function settings_form( string $from ): void {
		$settings = $this->services->settings();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only says which answer to show; nothing is changed.
		$refusal = isset( $_GET['sma_refused'] ) ? Settings::refusal( sanitize_key( wp_unslash( $_GET['sma_refused'] ) ), isset( $_GET['sma_typed'] ) ? sanitize_text_field( wp_unslash( $_GET['sma_typed'] ) ) : '' ) : '';
		if ( '' !== $refusal ) {
			Message::show( Message::ERROR, esc_html( 'Not saved. ' . $refusal . ' The numbers below are the ones in use.' ) );
		} elseif ( isset( $_GET['sma_saved'] ) ) {
			Message::show( Message::DONE, 'Saved. The next scan uses the new numbers.' );
		}
		// phpcs:enable

		if ( current_user_can( Capabilities::RUN_SCANS ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
			echo '<input type="hidden" name="sma_from" value="' . esc_attr( $from ) . '">';
			wp_nonce_field( self::ACTION );
			echo '<table class="form-table" role="presentation"><tbody>';
			printf(
				'<tr><th scope="row"><label for="sma-batch">Memories read in one step</label></th><td><input type="number" id="sma-batch" name="batch_size" min="1" max="%1$d" value="%2$d" class="small-text" required><p class="description">From 1 to %1$d. Lower it if a step takes too long on a slow server.</p></td></tr>',
				(int) Config::max_batch_size(),
				(int) $settings->batch_size()
			);
			printf(
				'<tr><th scope="row"><label for="sma-time">Seconds one step may take</label></th><td><input type="number" id="sma-time" name="time_limit" min="1" max="%1$d" value="%2$d" class="small-text" required><p class="description">From 1 to %1$d. A step stops reading when this time is up, even if it has read fewer memories.</p></td></tr>',
				(int) Config::max_time_limit(),
				(int) $settings->time_limit()
			);
			printf(
				'<tr><th scope="row"><label for="sma-smallest">Smallest sub-collection</label></th><td><input type="number" id="sma-smallest" name="smallest_sub_collection" min="1" max="%1$d" value="%2$d" class="small-text" required><p class="description">From 1 to %1$d public memories. A collection under another is recommended only when the archive holds at least this many public memories for it. Below that it is listed under "Not enough yet". The tab "Recommended hierarchy" of the Card Discovery Laboratory uses a new number as soon as it is saved.</p></td></tr>',
				(int) Settings::MAX_SMALLEST,
				(int) $settings->smallest_sub_collection()
			);
			echo '</tbody></table>';
			submit_button( 'Save' );
			echo '</form>';
		} else {
			echo '<p>' . esc_html( sprintf( 'One step reads at most %d memories and takes at most %d seconds. The smallest sub-collection is %d public memories. Changing this needs the role Administrator or Manager.', $settings->batch_size(), $settings->time_limit(), $settings->smallest_sub_collection() ) ) . '</p>';
		}

	}

	private function checks(): void {
		$taxonomy  = $this->services->taxonomy_api();
		$discovery = $this->services->discovery_api();

		echo '<table class="widefat striped sma-table sma-narrow" style="max-width:70em"><tbody>';
		self::row( 'This plugin', sprintf( 'Scouting Memories Analysis %s, shared contract %s', SMA_VERSION, SMA_CONTRACT ) );
		self::row( 'Its own tables', Schema::is_complete() ? 'All twelve are there.' : 'Some are missing. Switch the plugin off and on again to make them.' );
		self::row( 'The lodge, camp and council index (Scouting Forms)', $this->services->index()->is_available() ? 'Found. Places are matched to it.' : 'Not found. Scans still run; places are left out and no candidate is checked against the index.' );
		self::row( 'Approved subjects (Scouting Memories Taxonomy)', self::state( $this->services->vocabulary()->state(), $this->services->vocabulary()->reported_version(), 'Scans mark the phrases that are approved subjects.', 'Scans still run; no phrase is marked as an approved subject.' ) );
		self::row( 'Discovery collections (Scouting Discovery)', self::state( $this->services->collections()->state(), $this->services->collections()->reported_version(), 'Candidates are compared with the published collections.', 'Scans still run; candidates are not compared with collections.' ) );
		self::row( 'Sending approved subjects and rules on (Scouting Memories Taxonomy)', $taxonomy->offers( 'propose_entry' ) && $taxonomy->offers( 'propose_rule' ) ? 'Ready. An approved subject becomes a candidate entry there, an approved rule a draft rule. Nothing is approved or filed.' : self::reason( $taxonomy->why_unavailable( 'propose_entry' ) ?? $taxonomy->why_unavailable( 'propose_rule' ) ) . ' An approved recommendation waits as "Approved" until it can be sent.' );
		self::row( 'Create draft discovery collection (Scouting Memories Discovery)', $discovery->offers( 'create_draft_collection' ) ? 'Ready. The draft is made there and is never published from here.' : self::reason( $discovery->why_unavailable( 'create_draft_collection' ) ) . ' The button is not offered.' );
		$tree = $this->services->draft_tree()->why_unavailable();
		self::row( 'Create the draft collections of the recommended hierarchy (Scouting Memories Discovery)', null === $tree ? 'Ready. Each approved line becomes a draft collection there, a parent before the collections under it. Nothing is published from here.' : self::reason( $tree ) );
		self::row( 'Decisions remembered', number_format( array_sum( $this->services->decision_store()->counts() ) ) );
		self::row( 'Everyday words set aside in the Laboratory', number_format( $this->services->everyday_words()->count() ) );
		self::row( 'Memories with PDF text', number_format( $this->services->reader()->total( true ) ) . ' of ' . number_format( $this->services->reader()->total() ) );
		echo '</tbody></table>';

		echo '<h3>What this plugin has stored</h3>';
		echo '<p class="description">Everything the plugin writes is in these twelve tables of its own and in two settings of its own (' . esc_html( Schema::VERSION_OPTION . ', ' . Settings::OPTION ) . '). It writes nowhere else. The newest three finished scans are kept; older ones are removed when a scan finishes. Decisions and everyday words are kept apart from the scans and stay. When a person approves a subject or a rule, the Taxonomy plugin writes its own candidate entry or draft rule; this plugin only asks it to.</p>';
		echo '<table class="widefat striped sma-table sma-narrow" style="max-width:70em"><thead><tr><th scope="col">Table</th><th scope="col">Rows</th></tr></thead><tbody>';
		foreach ( Schema::row_counts() as $table => $rows ) {
			self::row( $table, number_format( $rows ) );
		}
		echo '</tbody></table>';
	}

	private static function state( string $state, string $version, string $on, string $off ): string {
		switch ( $state ) {
			case 'on':
				return sprintf( 'On (contract %s). %s', $version, $on );
			case 'version':
				return sprintf( 'On, but it follows contract %s, which does not fit the contract this plugin follows (%s), so it is not used. %s', $version, SMA_CONTRACT, $off );
			default:
				return 'Off. ' . $off;
		}
	}

	/** @param array{ok:bool,errors:array<int,array{code:string,message:string}>}|null $refusal */
	private static function reason( ?array $refusal ): string {
		return (string) ( $refusal['errors'][0]['message'] ?? 'Not available.' );
	}

	private static function row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}
}
