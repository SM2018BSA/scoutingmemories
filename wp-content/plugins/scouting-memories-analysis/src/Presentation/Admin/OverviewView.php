<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Scan tab of the Archive Analysis page.
 *
 * One job: show how far the newest scan is, the buttons that start it, let it go on or
 * cancel it (the script assets/admin/scan.js asks for one step after another), and what
 * the newest finished scan found.
 */
final class OverviewView {

	public function __construct( private Services $services ) {}

	public function render(): void {
		$progress = $this->services->scans()->progress();
		$finished = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );
		$may_run  = current_user_can( Capabilities::RUN_SCANS );
		$waiting  = $progress && RunRepository::RUNNING === $progress['status'];

		echo '<h2>Scan the archive</h2>';
		echo '<p class="sma-intro">A scan reads every memory in small steps: 25 memories, or 20 seconds, at a time. You can stop it at any moment and let it go on later; it carries on where it stopped and ends with the same numbers. The reports on the other tabs show the newest scan that finished.</p>';

		echo '<div class="sma-scan" id="sma-scan" data-status="' . esc_attr( $progress['status'] ?? 'none' ) . '">';
		echo '<p id="sma-scan-status" class="sma-scan-status" role="status" aria-live="polite">' . esc_html( self::status_line( $progress ) ) . '</p>';
		printf(
			'<progress id="sma-scan-bar" max="100" value="%d"%s>%d%%</progress>',
			(int) ( $progress['percent'] ?? 0 ),
			$waiting ? '' : ' hidden',
			(int) ( $progress['percent'] ?? 0 )
		);
		echo '<p id="sma-scan-error" class="sma-scan-error" role="alert" hidden></p>';

		if ( $may_run ) {
			echo '<p class="sma-scan-buttons">';
			echo '<button type="button" class="button button-primary" data-sma-continue' . ( $waiting ? '' : ' hidden' ) . '>Go on with this scan</button> ';
			echo '<button type="button" class="button" data-sma-pause hidden>Stop for now</button> ';
			echo '<button type="button" class="button" data-sma-cancel' . ( $waiting ? '' : ' hidden' ) . '>Cancel this scan</button> ';
			echo '<button type="button" class="button' . ( $waiting ? '' : ' button-primary' ) . '" data-sma-start="full">Start a full scan</button> ';
			echo '<button type="button" class="button" data-sma-start="metadata">Start a quick scan</button>';
			echo '</p>';
			echo '<ul class="sma-notes">';
			echo '<li><strong>Full scan</strong>: titles, descriptions, excerpts, the Subject field, terms, places, years and the text of every PDF. It takes about a minute for 2,000 memories.</li>';
			echo '<li><strong>Quick scan</strong>: the same without the PDF text. It takes about 20 seconds for 2,000 memories.</li>';
			echo '<li>Keep this page open while a scan runs: this page asks for one step after another, and the line above says how far it is. When the scan has finished, the page loads again by itself and shows the new numbers.</li>';
			echo '<li>If you close the page or press "Stop for now", the scan waits part-way. Nothing is lost: come back here and press "Go on with this scan".</li>';
			echo '<li>Every scan reads the whole archive again. There is no scan of only what is new, because the counts need every memory.</li>';
			echo '<li>Starting a new scan cancels a scan that is waiting part-way.</li>';
			echo '</ul>';
		} else {
			echo '<p>You may read the reports. Starting a scan needs the role Administrator or Manager.</p>';
		}
		echo '</div>';

		if ( ! $finished ) {
			return;
		}

		$run_id = (int) $finished['id'];
		$counts = $this->services->recommendations()->counts( $run_id );
		echo '<h2>The newest finished scan</h2>';
		echo '<p class="description">' . esc_html( ReportView::scan_line( $finished ) ) . ' ' . esc_html( 'full' === $finished['mode'] ? 'It read the PDF text too.' : 'It was a quick scan: no PDF text.' ) . '</p>';
		echo '<table class="widefat striped sma-table sma-narrow"><tbody>';
		self::row( 'Memories read', number_format( (int) $finished['documents'] ) );
		self::row( 'Of them, memories the public may see', number_format( (int) $finished['public_documents'] ) );
		self::row( 'Phrases kept (in two memories or more)', number_format( $this->services->term_queries()->total( $run_id ) ) );
		self::row( 'Candidate collections', number_format( $counts['discovery_card'] ?? 0 ) );
		self::row( 'Suggested subjects', number_format( ( $counts['subject'] ?? 0 ) + ( $counts['taxonomy_term'] ?? 0 ) ) );
		self::row( 'Suggested rules', number_format( $counts['classification_rule'] ?? 0 ) );
		echo '</tbody></table>';

		echo '<h2>The reports</h2><ul class="sma-reports">';
		foreach ( $this->services->reports()->all() as $report ) {
			echo '<li><a href="' . esc_url( ScreenUrl::to( array( 'report' => $report->key() ) ) ) . '"><strong>' . esc_html( $report->title() ) . '</strong></a><br>' . esc_html( $report->intro() ) . '</li>';
		}
		echo '</ul>';
	}

	/** @param array<string,mixed>|null $progress */
	public static function status_line( ?array $progress ): string {
		if ( ! $progress ) {
			return 'The archive has not been scanned yet.';
		}
		switch ( $progress['status'] ) {
			case RunRepository::RUNNING:
				$where = $progress['stage_total'] > 0
					? sprintf( '%s: %s of %s', $progress['stage_label'], number_format( $progress['stage_done'] ), number_format( $progress['stage_total'] ) )
					: $progress['stage_label'];
				return sprintf( 'Scan %d is waiting part-way (%d%%). %s.', $progress['run_id'], $progress['percent'], $where );
			case RunRepository::CANCELLED:
				return sprintf( 'Scan %d was cancelled. The reports show the scan that finished before it, if there is one.', $progress['run_id'] );
			default:
				return sprintf( 'Scan %d finished: %s memories read, %s of them public.', $progress['run_id'], number_format( $progress['documents'] ), number_format( $progress['public_documents'] ) );
		}
	}

	private static function row( string $label, string $value ): void {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	}
}
