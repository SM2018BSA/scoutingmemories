<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RestController;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page Scouting Memories > Archive Analysis.
 *
 * One job: draw the page's frame (heading, tabs) and hand the middle to the right view:
 * the scan panel, one report, one phrase, one candidate, or the settings and checks.
 */
final class ArchiveAnalysisScreen {

	public const PAGE     = 'sma-archive-analysis';
	public const PER_PAGE = 50;

	public function __construct( private Services $services ) {}

	public function enqueue(): void {
		Message::enqueue_style();
		// The file's own time is in the address, so a browser never runs an older copy of it.
		wp_enqueue_script( 'sma-scan', plugins_url( 'assets/admin/scan.js', SMA_FILE ), array(), SMA_VERSION . '-' . (string) filemtime( SMA_DIR . 'assets/admin/scan.js' ), true );
		wp_add_inline_script(
			'sma-scan',
			'window.smaScan = ' . wp_json_encode(
				array(
					'root'   => esc_url_raw( rest_url( RestController::NAMESPACE . '/scan' ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'mayRun' => current_user_can( Capabilities::RUN_SCANS ),
				)
			) . ';',
			'before'
		);
	}

	public function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( 'You may not see the archive analysis.', 403 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading which tab, page and filter to show changes nothing.
		$report_key = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
		$view       = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$id         = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$args       = array(
			'show'   => isset( $_GET['show'] ) ? sanitize_text_field( wp_unslash( $_GET['show'] ) ) : '',
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable

		$catalog  = $this->services->reports();
		$report   = $catalog->get( $report_key );
		$finished = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );

		echo '<div class="wrap sma">';
		echo '<h1>Archive Analysis</h1>';
		echo '<p class="description">This page reads the archive and counts what it finds. It changes no memory, no term and no setting, and it shows nothing to the public.</p>';

		$current = 'settings' === $report_key ? 'settings' : ( $report ? $report->key() : ( '' !== $view ? '' : 'overview' ) );
		echo '<nav class="nav-tab-wrapper">';
		self::tab( 'Scan', ScreenUrl::to(), 'overview' === $current );
		foreach ( $catalog->all() as $one ) {
			self::tab( $one->title(), ScreenUrl::to( array( 'report' => $one->key() ) ), $one->key() === $current );
		}
		self::tab( 'Settings and checks', ScreenUrl::to( array( 'report' => 'settings' ) ), 'settings' === $current );
		echo '</nav>';

		$waiting = $this->services->runs()->latest_with_status( RunRepository::RUNNING );
		if ( $waiting && 'overview' !== $current ) {
			Message::show(
				Message::WARNING,
				sprintf(
					'Scan %1$d has not finished yet, so these pages still show the scan that finished before it. %2$s',
					(int) $waiting['id'],
					current_user_can( Capabilities::RUN_SCANS )
						? 'If nobody has the <a href="' . esc_url( ScreenUrl::to() ) . '">Scan</a> tab open, the scan is waiting: open that tab and press "Go on with this scan".'
						: 'An Administrator or a Manager lets it go on from the Scan tab.'
				)
			);
		}

		if ( 'settings' === $report_key ) {
			( new SettingsView( $this->services ) )->render();
		} elseif ( '' !== $view || $report ) {
			if ( ! $finished ) {
				Message::show( Message::INFO, 'No scan has finished yet. Open the <a href="' . esc_url( ScreenUrl::to() ) . '">Scan</a> tab and start one; the reports fill in when it finishes.' );
			} elseif ( 'phrase' === $view ) {
				$detail = $catalog->phrase_detail()->by_id( $finished, $id, self::PER_PAGE, ( $args['paged'] - 1 ) * self::PER_PAGE );
				if ( $detail && ! $detail['memory_rows'] && $args['paged'] > 1 ) {
					// A page number past the end shows the last page.
					$args['paged'] = max( 1, (int) ceil( (int) $detail['listed_memories'] / self::PER_PAGE ) );
					$detail        = $catalog->phrase_detail()->by_id( $finished, $id, self::PER_PAGE, ( $args['paged'] - 1 ) * self::PER_PAGE );
				}
				( new DetailView() )->phrase( $detail, $args['paged'] );
			} elseif ( 'candidate' === $view ) {
				( new DetailView() )->candidate( $catalog->candidate_detail()->by_id( $finished, $id ) );
			} elseif ( $report ) {
				( new ReportView() )->render( $report, $finished, $args );
			}
		} else {
			( new OverviewView( $this->services ) )->render();
		}
		echo '</div>';
	}

	private static function tab( string $label, string $url, bool $current ): void {
		printf(
			'<a class="nav-tab%s" href="%s"%s>%s</a>',
			$current ? ' nav-tab-active' : '',
			esc_url( $url ),
			$current ? ' aria-current="page"' : '',
			esc_html( $label )
		);
	}
}
