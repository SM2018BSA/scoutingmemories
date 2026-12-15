<?php
namespace ScoutingMemories\Analysis\Application\Scan;

use ScoutingMemories\Analysis\Application\Scan\Stage\Stage;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Settings;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Sql;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a scan, one bounded step at a time.
 *
 * One job: start a scan, move it forward by one step, cancel it, and say how far it is.
 * A step reads at most 25 memories or runs at most 20 seconds, whichever comes first, and
 * is one database transaction: it is written whole or not at all. So a scan can be stopped
 * between any two steps (or die in the middle of one) and go on later to exactly the same
 * totals. There is no scheduler: the dashboard screen or the command line asks for the
 * next step. Only one step of a scan runs at a time.
 *
 * Every answer has the shape of the shared contract, section 5.7:
 * ok (true or false), errors (code and message), and the scan's progress.
 */
final class ScanService {

	/** Every source a scan can read (the filter "sm_analysis_sources" can take some away). */
	public const SOURCES = array( 'title', 'content', 'excerpt', 'subject', 'terms', 'places', 'ocr' );

	/** How much of the whole each stage is, for the progress bar. */
	private const SHARE = array(
		ScanStage::MODE_FULL     => array(
			ScanStage::TYPED_FIELDS => 15,
			ScanStage::VOCABULARY   => 1,
			ScanStage::PDF_TEXT     => 60,
			ScanStage::COUNT        => 8,
			ScanStage::PRUNE        => 4,
			ScanStage::TOGETHER     => 3,
			ScanStage::COVERAGE     => 3,
			ScanStage::RECOMMEND    => 3,
			ScanStage::HIERARCHY    => 2,
			ScanStage::CLEANUP      => 1,
		),
		ScanStage::MODE_METADATA => array(
			ScanStage::TYPED_FIELDS => 55,
			ScanStage::VOCABULARY   => 2,
			ScanStage::COUNT        => 13,
			ScanStage::PRUNE        => 7,
			ScanStage::TOGETHER     => 5,
			ScanStage::COVERAGE     => 6,
			ScanStage::RECOMMEND    => 6,
			ScanStage::HIERARCHY    => 4,
			ScanStage::CLEANUP      => 2,
		),
	);

	/** @param array<string,Stage> $stages Stage name => the class that does it. */
	public function __construct(
		private RunRepository $runs,
		private Settings $settings,
		private MemoryReader $reader,
		private array $stages
	) {}

	/**
	 * Starts a new scan. A scan that was waiting part-way is cancelled first.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,run:?array}
	 */
	public function start( string $mode, int $user_id ): array {
		if ( ! ScanStage::is_mode( $mode ) ) {
			return self::answer( false, 'invalid', 'A scan is either "full" or "metadata".' );
		}
		$waiting = $this->runs->latest_with_status( RunRepository::RUNNING );
		if ( $waiting ) {
			if ( ! $this->runs->take( (int) $waiting['id'], 5 ) ) {
				return self::answer( false, 'busy', 'A step of the scan is running right now. Try again in a moment.', $this->progress( $waiting ) );
			}
			$this->runs->update(
				(int) $waiting['id'],
				array(
					'status'      => RunRepository::CANCELLED,
					'lock_until'  => null,
					'finished_at' => current_time( 'mysql', true ),
				)
			);
		}

		$sources = (array) apply_filters( 'sm_analysis_sources', self::SOURCES );
		$sources = array_values( array_intersect( self::SOURCES, array_map( 'strval', $sources ) ) );
		if ( ScanStage::MODE_FULL !== $mode ) {
			$sources = array_values( array_diff( $sources, array( 'ocr' ) ) );
		}

		$run_id = $this->runs->create( $mode, ScanStage::first(), $sources, $this->settings->for_a_scan(), $user_id );
		return self::answer( true, '', '', $this->progress( $this->runs->find( $run_id ) ) );
	}

	/**
	 * Moves the waiting scan forward by one step.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,run:?array}
	 */
	public function step(): array {
		$run = $this->runs->latest_with_status( RunRepository::RUNNING );
		if ( ! $run ) {
			return self::answer( false, 'not_found', 'No scan is waiting to go on.', $this->progress() );
		}
		$run_id   = (int) $run['id'];
		$settings = (array) $run['settings'];
		$seconds  = max( 1, (int) ( $settings['time_limit'] ?? $this->settings->time_limit() ) );

		if ( ! $this->runs->take( $run_id, $seconds + 60 ) ) {
			return self::answer( false, 'busy', 'A step of this scan is already running.', $this->progress( $run ) );
		}

		$stage = (string) $run['stage'];
		if ( ! isset( $this->stages[ $stage ] ) ) {
			$this->runs->release( $run_id );
			return self::answer( false, 'invalid', sprintf( 'The scan is at a stage this version does not know: %s.', $stage ), $this->progress( $run ) );
		}

		wp_raise_memory_limit( 'admin' );
		$budget    = new StepBudget( max( 1, (int) ( $settings['batch_size'] ?? $this->settings->batch_size() ) ), (float) $seconds );
		$completed = false;

		Sql::begin();
		try {
			$result = $this->stages[ $stage ]->run( $run, $budget );
			$fields = $result->fields;
			if ( $result->finished ) {
				$next                     = ScanStage::after( $stage, (string) $run['mode'] );
				$fields['stage']          = $next;
				$fields['cursor_post_id'] = 0;
				$fields['stage_cursor']   = 0;
				if ( ScanStage::DONE === $next ) {
					$fields['status']      = RunRepository::COMPLETED;
					$fields['finished_at'] = current_time( 'mysql', true );
					$completed             = true;
				}
			}
			$fields['lock_until'] = null;
			$this->runs->update( $run_id, $fields );
			Sql::commit();
		} catch ( \Throwable $error ) {
			Sql::roll_back();
			$this->runs->release( $run_id );
			return self::answer( false, 'invalid', 'The step could not be finished and nothing of it was kept: ' . $error->getMessage(), $this->progress( $this->runs->find( $run_id ) ) );
		}

		if ( $completed ) {
			/** Shared contract, section 7: a scan has finished. */
			do_action( 'sm_analysis_run_completed', $run_id );
		}
		return self::answer( true, '', '', $this->progress( $this->runs->find( $run_id ) ) );
	}

	/**
	 * Cancels the waiting scan. What it had counted stays in this plugin's own tables until
	 * the next scan clears it out.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,run:?array}
	 */
	public function cancel(): array {
		$run = $this->runs->latest_with_status( RunRepository::RUNNING );
		if ( ! $run ) {
			return self::answer( false, 'not_found', 'No scan is waiting.', $this->progress() );
		}
		if ( ! $this->runs->take( (int) $run['id'], 5 ) ) {
			return self::answer( false, 'busy', 'A step of this scan is running right now. Try again in a moment.', $this->progress( $run ) );
		}
		$this->runs->update(
			(int) $run['id'],
			array(
				'status'      => RunRepository::CANCELLED,
				'lock_until'  => null,
				'finished_at' => current_time( 'mysql', true ),
			)
		);
		return self::answer( true, '', '', $this->progress( $this->runs->find( (int) $run['id'] ) ) );
	}

	/**
	 * How far a scan is; the newest scan when none is given.
	 *
	 * @param array<string,mixed>|null $run
	 * @return array<string,mixed>|null Null when there has never been a scan.
	 */
	public function progress( ?array $run = null ): ?array {
		$run = $run ?? $this->runs->latest();
		if ( ! $run ) {
			return null;
		}
		$mode  = (string) $run['mode'];
		$stage = (string) $run['stage'];
		$done  = 0;
		$total = 0;
		if ( ScanStage::TYPED_FIELDS === $stage ) {
			$done  = (int) $run['documents'];
			$total = $this->reader->total();
		} elseif ( ScanStage::PDF_TEXT === $stage ) {
			$done  = (int) $run['stage_cursor'];
			$total = $this->reader->total( true );
		}

		$percent = 0;
		foreach ( self::SHARE[ $mode ] ?? self::SHARE[ ScanStage::MODE_FULL ] as $name => $share ) {
			if ( $name === $stage ) {
				$percent += $total > 0 ? (int) floor( $share * min( 1, $done / $total ) ) : 0;
				break;
			}
			$percent += $share;
		}
		if ( RunRepository::COMPLETED === $run['status'] ) {
			$percent = 100;
		}

		return array(
			'run_id'           => (int) $run['id'],
			'mode'             => $mode,
			'mode_label'       => ScanStage::mode_labels()[ $mode ] ?? $mode,
			'status'           => (string) $run['status'],
			'stage'            => $stage,
			'stage_label'      => ScanStage::label( $stage ),
			'stage_done'       => $done,
			'stage_total'      => $total,
			'percent'          => min( 100, $percent ),
			'documents'        => (int) $run['documents'],
			'public_documents' => (int) $run['public_documents'],
			'created_at'       => (string) $run['created_at'],
			'finished_at'      => (string) ( $run['finished_at'] ?? '' ),
		);
	}

	/**
	 * @param array<string,mixed>|null $run
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,run:?array}
	 */
	private static function answer( bool $ok, string $code = '', string $message = '', ?array $run = null ): array {
		return array(
			'ok'     => $ok,
			'errors' => $ok ? array() : array(
				array(
					'code'    => $code,
					'message' => $message,
				),
			),
			'run'    => $run,
		);
	}
}
