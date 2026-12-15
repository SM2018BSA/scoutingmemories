<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page "Rollback".
 *
 * One job: list the filing batches and offer one button for each: undo it. Above the
 * list, one button files the approved results that wait.
 */
final class RollbackPage {

	public function __construct( private Services $services ) {}

	public function render(): void {
		$batches = $this->services->log()->batches( 100 );
		$waiting = $this->services->results()->queue_counts()['approved_unfiled'];

		echo '<div class="wrap smt-page"><h1>Rollback</h1>';
		AdminActions::print_note();
		echo '<p>Each time approved results are filed, the links that were added are written down as one <strong>batch</strong>. Undoing a batch removes exactly the links that batch added. A link that was already there before the batch is left alone. Nothing else about a memory is ever changed.</p>';

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminActions::form escapes what it builds.
		printf( '<h2>Approved results waiting to be filed: %d</h2>', (int) $waiting );
		if ( $waiting > 0 ) {
			echo AdminActions::form( 'file_approved' ) . '<button class="button button-primary">File the approved results</button></form>';
		}

		echo '<h2>Batches</h2>';
		if ( ! $batches ) {
			echo '<p><em>Nothing has been filed yet.</em></p></div>';
			return;
		}
		echo '<table class="widefat striped smt-table"><thead><tr><th>Batch</th><th>Filed</th><th>By</th><th>Memories</th><th>Links added</th><th>Already there</th><th>State</th><th>Button</th></tr></thead><tbody>';
		foreach ( $batches as $batch ) {
			$user = $batch['user_id'] ? get_userdata( $batch['user_id'] ) : null;
			printf(
				'<tr><td><code>%s</code></td><td>%s</td><td>%s</td><td>%d</td><td>%d</td><td>%d</td><td>%s</td><td>',
				esc_html( $batch['batch_id'] ),
				esc_html( $batch['filed_at'] ),
				esc_html( $user ? $user->display_name : 'A rule that files by itself' ),
				(int) $batch['memories'],
				(int) $batch['links_added'],
				(int) $batch['already_there'],
				'' !== $batch['undone_at'] ? esc_html( sprintf( 1 === (int) $batch['links_removed'] ? 'Undone %1$s (%2$d link removed)' : 'Undone %1$s (%2$d links removed)', $batch['undone_at'], $batch['links_removed'] ) ) : 'Filed'
			);
			if ( '' === $batch['undone_at'] ) {
				echo AdminActions::form( 'rollback', array( 'batch_id' => $batch['batch_id'] ) ) . '<button class="button">Undo this batch</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table><p>Times are in UTC.</p></div>';
		// phpcs:enable
	}
}
