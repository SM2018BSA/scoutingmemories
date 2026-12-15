<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Brings in Action Scheduler, the open-source background queue this plugin runs on.
 *
 * One job: load the copy in this plugin's vendor folder (put there by Composer), and only
 * when no other copy is already loaded. Action Scheduler keeps its own four tables and its
 * own timetable entry (action_scheduler_run_queue); it shares nothing with the PDF text
 * queue, whose timetable entry (scouting_pdf_ocr_tick) this plugin never reads or changes.
 */
final class ActionSchedulerLoader {

	private const FILE = 'vendor/woocommerce/action-scheduler/action-scheduler.php';

	public static function load(): void {
		if ( class_exists( 'ActionScheduler', false ) || function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		if ( is_readable( SMT_DIR . self::FILE ) ) {
			require_once SMT_DIR . self::FILE;
		}
	}

	/** Whether a queue is there to use (this copy or another plugin's). */
	public static function is_available(): bool {
		return function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_get_scheduled_actions' );
	}
}
