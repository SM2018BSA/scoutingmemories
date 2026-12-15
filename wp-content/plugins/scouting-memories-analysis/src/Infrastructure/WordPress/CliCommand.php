<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scans the archive and shows the reports from the command line.
 *
 * One job: the "wp sm-analysis" commands. They use the same scan service and the same
 * reports as the dashboard screen; nothing here does work of its own.
 */
final class CliCommand {

	public function __construct( private Services $services ) {}

	/**
	 * Scans the archive in bounded steps (25 memories or 20 seconds each).
	 *
	 * Starts a new scan, or goes on with a scan that was stopped part-way.
	 *
	 * ## OPTIONS
	 *
	 * [--mode=<mode>]
	 * : "full" reads the PDF text as well; "metadata" reads only what people typed.
	 * ---
	 * default: full
	 * options:
	 *   - full
	 *   - metadata
	 * ---
	 *
	 * [--new]
	 * : Start a new scan even when one is waiting part-way (the waiting scan is cancelled).
	 *
	 * [--max-steps=<number>]
	 * : Stop after this many steps. Run the command again to go on.
	 *
	 * ## EXAMPLES
	 *
	 *     wp sm-analysis scan
	 *     wp sm-analysis scan --mode=metadata
	 *     wp sm-analysis scan --max-steps=10
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function scan( $args, $assoc ): void {
		$scans   = $this->services->scans();
		$mode    = (string) ( $assoc['mode'] ?? ScanStage::MODE_FULL );
		$max     = isset( $assoc['max-steps'] ) ? max( 1, (int) $assoc['max-steps'] ) : PHP_INT_MAX;
		$waiting = $this->services->runs()->latest_with_status( RunRepository::RUNNING );

		if ( $waiting && empty( $assoc['new'] ) ) {
			\WP_CLI::log( sprintf( 'Going on with scan %d (%s).', $waiting['id'], ScanStage::mode_labels()[ $waiting['mode'] ] ?? $waiting['mode'] ) );
		} else {
			$answer = $scans->start( $mode, get_current_user_id() );
			if ( ! $answer['ok'] ) {
				\WP_CLI::error( $answer['errors'][0]['message'] );
			}
			\WP_CLI::log( sprintf( 'Scan %d started (%s).', $answer['run']['run_id'], $answer['run']['mode_label'] ) );
		}

		$steps = 0;
		$last  = '';
		do {
			$answer = $scans->step();
			if ( ! $answer['ok'] ) {
				\WP_CLI::error( $answer['errors'][0]['message'] );
			}
			++$steps;
			$run  = $answer['run'];
			$line = $run['stage_total'] > 0
				? sprintf( '%s: %d of %d', $run['stage_label'], $run['stage_done'], $run['stage_total'] )
				: $run['stage_label'];
			if ( $line !== $last && ( 0 === $steps % 10 || $run['stage_label'] !== strtok( $last, ':' ) ) ) {
				\WP_CLI::log( sprintf( '  %3d%%  %s', $run['percent'], $line ) );
				$last = $line;
			}
		} while ( RunRepository::RUNNING === $run['status'] && $steps < $max );

		if ( RunRepository::COMPLETED === $run['status'] ) {
			\WP_CLI::success( sprintf( 'Scan %d finished in %d steps: %d memories read, %d of them public.', $run['run_id'], $steps, $run['documents'], $run['public_documents'] ) );
			return;
		}
		\WP_CLI::log( sprintf( 'Stopped after %d steps at %d%%. Run "wp sm-analysis scan" again to go on.', $steps, $run['percent'] ) );
	}

	/**
	 * Says how far the newest scan is.
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function status( $args, $assoc ): void {
		$run = $this->services->scans()->progress();
		if ( ! $run ) {
			\WP_CLI::log( 'There has never been a scan.' );
			return;
		}
		foreach ( $run as $name => $value ) {
			\WP_CLI::log( sprintf( '%-17s %s', $name, $value ) );
		}
	}

	/**
	 * Cancels the scan that is waiting part-way.
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function cancel( $args, $assoc ): void {
		$answer = $this->services->scans()->cancel();
		if ( ! $answer['ok'] ) {
			\WP_CLI::error( $answer['errors'][0]['message'] );
		}
		\WP_CLI::success( sprintf( 'Scan %d cancelled.', $answer['run']['run_id'] ) );
	}

	/**
	 * Shows one report of the newest finished scan.
	 *
	 * ## OPTIONS
	 *
	 * [<report>]
	 * : The report's short name. Leave it out to list the reports.
	 *
	 * [--search=<text>]
	 * : Only rows with this text.
	 *
	 * [--show=<choice>]
	 * : The report's own choice (the same as the drop-down list on the screen).
	 *
	 * [--limit=<number>]
	 * : How many rows.
	 * ---
	 * default: 30
	 * ---
	 *
	 * [--offset=<number>]
	 * : Skip this many rows first.
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function report( $args, $assoc ): void {
		$catalog = $this->services->reports();
		if ( empty( $args[0] ) ) {
			foreach ( $catalog->all() as $report ) {
				\WP_CLI::log( sprintf( '%-16s %s', $report->key(), $report->title() ) );
			}
			return;
		}
		$report = $catalog->get( (string) $args[0] );
		if ( ! $report ) {
			\WP_CLI::error( 'There is no report with that name. Run "wp sm-analysis report" to list them.' );
		}
		$run = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			\WP_CLI::error( 'No scan has finished yet. Run "wp sm-analysis scan" first.' );
		}
		$page = $report->page(
			$run,
			array(
				'search' => (string) ( $assoc['search'] ?? '' ),
				'show'   => (string) ( $assoc['show'] ?? '' ),
				'limit'  => max( 1, (int) $assoc['limit'] ),
				'offset' => max( 0, (int) $assoc['offset'] ),
			)
		);
		$columns = $report->columns();
		$rows    = array();
		foreach ( $page['rows'] as $row ) {
			$line = array();
			foreach ( $columns as $key => $heading ) {
				$cell             = $row[ $key ] ?? '';
				$line[ $heading ] = is_array( $cell ) ? (string) ( $cell['text'] ?? '' ) : (string) $cell;
			}
			$rows[] = $line;
		}
		if ( 'table' === $assoc['format'] ) {
			\WP_CLI::log( sprintf( '%s: %d rows in all, scan %d.', $report->title(), $page['total'], $run['id'] ) );
		}
		\WP_CLI\Utils\format_items( $assoc['format'], $rows, array_values( $columns ) );
	}

	/**
	 * Shows what the newest finished scan knows about one phrase.
	 *
	 * ## OPTIONS
	 *
	 * <phrase>...
	 * : The phrase, for example: national jamboree
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function phrase( $args, $assoc ): void {
		$run = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			\WP_CLI::error( 'No scan has finished yet. Run "wp sm-analysis scan" first.' );
		}
		$detail = $this->services->reports()->phrase_detail()->by_phrase( $run, implode( ' ', $args ) );
		if ( ! $detail ) {
			\WP_CLI::error( 'The scan did not keep that phrase (it is in fewer than two memories, or it is a stop word).' );
		}
		\WP_CLI::log( wp_json_encode( $detail, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Lists the recommendations of the newest finished scan, as the API hands them out.
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : subject, taxonomy_term, classification_rule or discovery_card.
	 *
	 * [--search=<text>]
	 * : Only recommendations with this text in their title.
	 *
	 * [--limit=<number>]
	 * : How many.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : table or json. "json" prints each recommendation whole, in the shape of the shared contract.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param string[]             $args
	 * @param array<string,string> $assoc
	 */
	public function recommendations( $args, $assoc ): void {
		$run = $this->services->runs()->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			\WP_CLI::error( 'No scan has finished yet. Run "wp sm-analysis scan" first.' );
		}
		$page = $this->services->recommendations()->page(
			(int) $run['id'],
			array(
				'type'   => (string) ( $assoc['type'] ?? '' ),
				'search' => (string) ( $assoc['search'] ?? '' ),
				'limit'  => max( 1, (int) $assoc['limit'] ),
			)
		);
		if ( 'json' === $assoc['format'] ) {
			\WP_CLI::log( wp_json_encode( array_map( array( RecommendationRepository::class, 'to_contract' ), $page['rows'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}
		$rows = array();
		foreach ( $page['rows'] as $row ) {
			$rows[] = array(
				'id'              => $row['recommendation_id'],
				'type'            => $row['type'],
				'title'           => $row['title'],
				'score'           => $row['score'],
				'public memories' => $row['signals']['public_documents'] ?? 0,
				'title/Subject'   => $row['signals']['primary_documents'] ?? 0,
				'placement'       => $row['details']['placement'] ?? '',
			);
		}
		\WP_CLI::log( sprintf( '%d recommendations in all, scan %d.', $page['total'], $run['id'] ) );
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'type', 'title', 'score', 'public memories', 'title/Subject', 'placement' ) );
	}
}
