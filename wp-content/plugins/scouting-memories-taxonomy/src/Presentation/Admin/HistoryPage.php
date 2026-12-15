<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Presentation\Plural;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page "Processing History".
 *
 * One job: list every job the queue has run, newest first, with what it read and found.
 * It only shows.
 */
final class HistoryPage {

	/** A job's state in the words the Processing Queue page uses. */
	private const STATES = array(
		JobStatus::PENDING         => 'Waiting to start',
		JobStatus::EXTRACTING      => 'Reading memories',
		JobStatus::NORMALIZING     => 'Reading memories',
		JobStatus::MATCHING        => 'Reading memories',
		JobStatus::VALIDATING      => 'Reading memories',
		JobStatus::APPLYING        => 'Filing',
		JobStatus::AWAITING_REVIEW => 'Waiting for a historian',
		JobStatus::COMPLETED       => 'Finished',
		JobStatus::FAILED          => 'Stopped by a problem',
		JobStatus::CANCELLED       => 'Cancelled',
	);

	/** What a job found, counted by how much each memory is about the subject. */
	private const FOUND = array(
		'primary'    => array( '%d mainly about a subject', '%d mainly about a subject' ),
		'secondary'  => array( '%d partly about a subject', '%d partly about a subject' ),
		'incidental' => array( '%d passing mention', '%d passing mentions' ),
		'ambiguous'  => array( '%d unclear', '%d unclear' ),
	);

	public function __construct( private Services $services ) {}

	public function render(): void {
		$jobs = $this->services->jobs()->find_all( array(), 100 );

		echo '<div class="wrap smt-page"><h1>Processing History</h1>';
		echo '<p>Every job the queue has run, newest first. A <strong>dry run</strong> only reports; it changes nothing. Filing batches are listed on <a href="' . esc_url( admin_url( 'admin.php?page=smt-rollback' ) ) . '">Rollback</a>.</p>';
		if ( ! $jobs ) {
			echo '<p><em>No job has run yet.</em></p></div>';
			return;
		}
		echo '<table class="widefat striped smt-table"><thead><tr><th>Job</th><th>What it read</th><th>Kind</th><th>State</th><th>Memories</th><th>Could not read</th><th>Found</th><th>Started by</th><th>Started</th><th>Finished</th></tr></thead><tbody>';
		foreach ( $jobs as $job ) {
			$found = $this->services->results()->job_summary( $job['job_id'] );
			$user  = get_userdata( $job['created_by'] );
			printf(
				'<tr><td>%d</td><td>%s</td><td>%s</td><td>%s%s</td><td>%d of %d</td><td>%d</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				(int) $job['job_id'],
				esc_html( JobMode::LABELS[ $job['mode'] ] ?? $job['mode'] ),
				$job['dry_run'] ? 'Dry run' : 'Real',
				esc_html( $job['paused'] && JobStatus::is_working( $job['status'] ) ? 'Paused' : ( self::STATES[ $job['status'] ] ?? $job['status'] ) ),
				'',
				(int) $job['done'],
				(int) $job['total'],
				(int) $job['failed'],
				esc_html( $found ? implode( ', ', array_map( static fn( $kind, $n ) => isset( self::FOUND[ $kind ] ) ? Plural::of( (int) $n, self::FOUND[ $kind ][0], self::FOUND[ $kind ][1] ) : $n . ' ' . $kind, array_keys( $found ), $found ) ) : 'nothing' ),
				esc_html( $user ? $user->display_name : '' ),
				esc_html( $job['created_at'] ),
				esc_html( $job['finished_at'] )
			);
		}
		echo '</tbody></table><p>Times are in UTC.</p></div>';
	}
}
