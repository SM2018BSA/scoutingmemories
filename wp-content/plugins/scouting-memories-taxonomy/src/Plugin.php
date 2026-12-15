<?php
namespace ScoutingMemories\Taxonomy;

use ScoutingMemories\Taxonomy\Infrastructure\Integration\PdfTextAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\PdfTextJobs;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Rest\RestRoutes;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Schema;
use ScoutingMemories\Taxonomy\Presentation\Admin\AdminActions;
use ScoutingMemories\Taxonomy\Presentation\Admin\AdminMenu;
use ScoutingMemories\Taxonomy\Presentation\Forms\ChosenSubjects;
use ScoutingMemories\Taxonomy\Presentation\Forms\SuggestionsBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switching the plugin on.
 *
 * One job: connect the plugin's parts to WordPress. It holds no rules of its own.
 *
 * Switching the plugin off stops its background work and removes its pages and rights.
 * Its tables, the subjects and every link it filed stay exactly as they are.
 */
final class Plugin {

	public const SLUG = 'scouting-memories-taxonomy';

	private static ?Services $services = null;

	public static function services(): Services {
		return self::$services ??= new Services();
	}

	public static function boot(): void {
		$services = self::services();

		if ( Schema::ensure() ) {
			// Once, as the tables come up to date: what was kept about memories that were
			// deleted before this plugin listened for that.
			$services->results()->forget_gone();
			$services->document_states()->forget_gone();
			$services->log()->forget_gone();
		}
		( new Capabilities() )->register();
		$services->taxonomy()->register();

		// Contract section 1: say which contract version this plugin speaks.
		add_filter(
			'sm_hds_contract_versions',
			static function ( $versions ) {
				$versions               = is_array( $versions ) ? $versions : array();
				$versions[ self::SLUG ] = SMT_CONTRACT;
				return $versions;
			}
		);

		// Contract section 6: the API is ready from "init" priority 20 on.
		add_action(
			'init',
			static function () use ( $services ): void {
				add_filter( 'sm_taxonomy_api', static fn() => $services->api() );
			},
			20
		);

		// The queue: Action Scheduler calls this for each step of a job.
		add_action( Config::queue_hook(), static fn( $job_id ) => $services->runner()->step( (int) $job_id ) );

		// A memory whose PDF text has just become complete is queued once. This listens after the
		// PDF plugin has stored the text (priority 20) and only reads what the PDF queue says.
		add_action( PdfTextAdapter::TEXT_CHANGED, static fn( $doc_key ) => $services->completed_pdf_text()->on_text_changed( $doc_key ), 20 );

		// A memory deleted for good takes what was found in it along: a result whose memory is
		// gone is never shown or counted. Only this plugin's own tables are touched.
		add_action(
			'deleted_post',
			static function ( $post_id ) use ( $services ): void {
				$services->results()->forget_for_post( (int) $post_id );
				$services->document_states()->forget( (int) $post_id );
				$services->log()->forget_for_post( (int) $post_id );
				( new PdfTextJobs() )->forget( (int) $post_id );
			}
		);

		( new RestRoutes( $services ) )->register();

		// The form that adds a memory: the "Suggested subjects" box, and what was ticked in it.
		// Both stand still when Scouting Forms is off or offers no room for a box.
		( new SuggestionsBox( $services->form_suggestions(), $services->memory_form() ) )->register();
		( new ChosenSubjects( $services->form_suggestions(), $services->memory_form() ) )->register();

		if ( is_admin() ) {
			( new AdminMenu( $services ) )->register();
			( new AdminActions( $services ) )->register();
		}
	}

	public static function activate(): void {
		Schema::install();
	}

	public static function deactivate(): void {
		self::services()->queue()->stand_down();
	}
}
