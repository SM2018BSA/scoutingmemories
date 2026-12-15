<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Presentation\Plural;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Locks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Schema;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's section on the shared Diagnostics page (contract section 14).
 *
 * One job: show whether each thing this plugin leans on is there, and how many rows each
 * of its tables holds. It only reads. It is shown to people who may review subjects.
 */
final class DiagnosticsSection {

	public function __construct( private Services $services ) {}

	public function render(): void {
		if ( ! current_user_can( 'smt_review' ) ) {
			return;
		}
		global $wpdb;
		$s = $this->services;

		$versions = (array) apply_filters( 'sm_hds_contract_versions', array() );
		$reader   = $s->pdf_text()->reader();
		$checks   = array(
			'Contract version this plugin speaks'     => SMT_CONTRACT,
			'Plugins that report a contract version'  => $versions ? implode( ', ', array_map( static fn( $k, $v ) => $k . ' ' . $v, array_keys( $versions ), $versions ) ) : 'none',
			'Taxonomy sm_subject'                     => taxonomy_exists( 'sm_subject' ) ? 'registered' : 'MISSING',
			'Background queue (Action Scheduler)'     => $s->scheduler()->is_available() ? 'loaded, version ' . ( class_exists( 'ActionScheduler_Versions' ) ? \ActionScheduler_Versions::instance()->latest_version() : '?' ) : 'NOT LOADED: jobs cannot run',
			'PDF text is read through'                => 'pdf-embedder' === $reader ? 'Scouting PDF Embedder' : ( 'core' === $reader ? 'Scouting Memories Core (Scouting PDF Embedder is switched off)' : 'nothing: PDF text is not read' ),
			'Place records (Scouting Forms)'          => $s->place_index()->is_available() ? 'available' : 'not available: place checks are skipped',
			'Place names in PDF text (PDF Embedder)'  => $s->place_matcher()->is_available() ? 'available' : 'not available: places come from a memory\'s own tags only',
			'Which memories a collection holds'       => has_filter( 'sm_taxonomy_collection_post_ids' ) ? 'answered by another plugin: a job can read one collection' : 'not answered: a job for one collection must be handed the memory numbers',
			'A filing or undo is running right now'   => $s->locks()->is_held( Locks::FILING ) ? 'yes' : 'no',
			'Tables version'                          => (string) get_option( Schema::VERSION_OPTION ),
		);

		echo '<div class="smt-page smt-section"><h2>Historical subjects (Scouting Memories Taxonomy)</h2>';
		echo '<table class="widefat striped smt-table"><tbody>';
		foreach ( $checks as $label => $value ) {
			printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), esc_html( $value ) );
		}
		foreach ( Schema::TABLES as $name ) {
			$table = Schema::table( $name );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
			$rows = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			printf( '<tr><th scope="row">Table <code>%s</code></th><td>%s</td></tr>', esc_html( $table ), null === $rows ? 'MISSING' : esc_html( Plural::of( (int) $rows, '%d row', '%d rows' ) ) );
		}
		echo '</tbody></table></div>';
	}
}
