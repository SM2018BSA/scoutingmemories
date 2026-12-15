<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves a report as a CSV file.
 *
 * One job: send every row of one report (with the same choice and search as on the screen)
 * as a file a spreadsheet program opens. It reads 500 rows at a time and stops at 50,000.
 */
final class CsvExport {

	public const ACTION   = 'sma_export_report';
	public const MAX_ROWS = 50000;

	public function __construct( private Services $services ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'send' ) );
	}

	public function send(): void {
		if ( ! current_user_can( Capabilities::VIEW_REPORTS ) ) {
			wp_die( 'You may not see the archive analysis.', 403 );
		}
		check_admin_referer( self::ACTION );

		$report = $this->services->reports()->get( isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '' );
		$run    = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );
		if ( ! $report || ! $run ) {
			wp_die( 'There is no such report yet.', 404 );
		}
		$args = array(
			'show'   => isset( $_GET['show'] ) ? sanitize_text_field( wp_unslash( $_GET['show'] ) ) : '',
			'search' => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'limit'  => 500,
			'offset' => 0,
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( sprintf( 'archive-analysis-%s-scan-%d.csv', $report->key(), $run['id'] ) ) . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		echo "\xEF\xBB\xBF"; // So that a spreadsheet program reads accented letters correctly.
		foreach ( self::lines( $report, $run, $args ) as $line ) {
			fputcsv( $out, $line, ',', '"', '' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- the output stream, not a file.
		exit;
	}

	/**
	 * The heading line and every row, as lists of text.
	 *
	 * @param \ScoutingMemories\Analysis\Application\Report\Report $report
	 * @param array<string,mixed>                                   $run
	 * @param array<string,mixed>                                   $args
	 * @return \Generator<int,string[]>
	 */
	public static function lines( $report, array $run, array $args ): \Generator {
		$columns = $report->columns();
		yield array_values( $columns );
		do {
			$page = $report->page( $run, $args );
			foreach ( $page['rows'] as $row ) {
				$line = array();
				foreach ( array_keys( $columns ) as $key ) {
					$line[] = self::safe( ScreenUrl::text_of_cell( $row[ $key ] ?? '' ) );
				}
				yield $line;
			}
			$args['offset'] += $args['limit'];
		} while ( $page['rows'] && $args['offset'] < min( $page['total'], self::MAX_ROWS ) );
	}

	/** A cell that begins like a formula gets an apostrophe in front, so a spreadsheet shows it as text and never runs it. */
	public static function safe( string $text ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $text ) && ! is_numeric( $text ) ? "'" . $text : $text;
	}
}
