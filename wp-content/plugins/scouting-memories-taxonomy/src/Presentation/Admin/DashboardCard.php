<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Presentation\Plural;
use ScoutingMemories\Taxonomy\Domain\Job\JobStatus;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's card on the shared Dashboard page.
 *
 * One job: show, in a few numbers, where the subjects stand: how many are in the
 * dictionary, what waits for a historian, and whether a job is running.
 */
final class DashboardCard {

	public function __construct( private Services $services ) {}

	public function render(): void {
		if ( ! current_user_can( 'smt_review' ) ) {
			return;
		}
		$entries = $this->services->entries()->counts();
		$waiting = $this->services->results()->queue_counts();
		$working = count( $this->services->jobs()->find_all( JobStatus::WORKING, 50 ) );
		$open    = array_sum( $waiting ) - $waiting['approved_unfiled'];

		echo '<div class="smt-card"><h2>Historical subjects</h2><ul>';
		echo '<li>' . wp_kses( Plural::of( (int) ( $entries['approved'] ?? 0 ), '<strong>%d</strong> approved subject', '<strong>%d</strong> approved subjects' ) . ', ' . Plural::of( (int) ( $entries['candidate'] ?? 0 ), '<strong>%d</strong> candidate waiting for a historian', '<strong>%d</strong> candidates waiting for a historian' ), array( 'strong' => array() ) ) . '</li>';
		echo '<li>' . wp_kses( Plural::of( (int) $open, '<strong>%d</strong> suggestion waiting for review', '<strong>%d</strong> suggestions waiting for review' ), array( 'strong' => array() ) ) . '</li>';
		echo '<li>' . wp_kses( Plural::of( (int) $waiting['approved_unfiled'], '<strong>%d</strong> approved suggestion not filed yet', '<strong>%d</strong> approved suggestions not filed yet' ), array( 'strong' => array() ) ) . '</li>';
		echo '<li>' . wp_kses( Plural::of( (int) $working, '<strong>%d</strong> job working', '<strong>%d</strong> jobs working' ), array( 'strong' => array() ) ) . '</li>';
		echo '</ul><p>';
		foreach ( array(
			'smt-review'       => array( 'Historian Review', 'smt_review' ),
			'smt-dictionaries' => array( 'Historical Dictionaries', 'smt_manage_vocabulary' ),
			'smt-queue'        => array( 'Processing Queue', 'smt_run_queue' ),
		) as $slug => list( $label, $right ) ) {
			if ( current_user_can( $right ) ) {
				printf( '<a class="button" href="%s">%s</a> ', esc_url( admin_url( 'admin.php?page=' . $slug ) ), esc_html( $label ) );
			}
		}
		echo '</p></div>';
	}
}
