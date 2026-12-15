<?php
namespace ScoutingMemories\Taxonomy\Presentation\Forms;

use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\MemoryFormAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The subjects a contributor ticked, when their form is sent.
 *
 * One job: when the form that adds a memory has just made the new memory, hand the ticked
 * subjects to FormSuggestions to be filed on that memory, and on no other. It listens to
 * WordPress's own signal that a post was saved, so Scouting Forms needs no second change.
 * It acts once per request, only for a memory that did not exist before, only in a request
 * that is a memory form being sent, and only when the box's own code came back with it.
 * Whatever goes wrong here is kept away from the form: the memory is saved all the same.
 */
final class ChosenSubjects {

	private bool $done = false;

	public function __construct(
		private FormSuggestions $suggestions,
		private MemoryFormAdapter $forms
	) {}

	public function register(): void {
		add_action( 'wp_after_insert_post', array( $this, 'file_for_new_memory' ), 10, 3 );
	}

	/**
	 * @param mixed $post_id
	 * @param mixed $post
	 * @param mixed $update Whether the post was there before.
	 */
	public function file_for_new_memory( $post_id, $post = null, $update = false ): void {
		if ( $this->done || $update || ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the code is checked a few lines down, before anything is done.
		if ( empty( $_POST[ FormSuggestions::SENT_SUBJECTS ] ) || ! is_array( $_POST[ FormSuggestions::SENT_SUBJECTS ] ) || ! is_scalar( $_POST[ FormSuggestions::SENT_CODE ] ?? null ) ) {
			return;
		}
		try {
			$form_id = $this->forms->sent_memory_form();
			if ( ! $form_id || false === wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ FormSuggestions::SENT_CODE ] ) ), FormSuggestions::CODE_ACTION ) ) {
				return;
			}
			$this->done = true;

			$keys = array();
			foreach ( (array) wp_unslash( $_POST[ FormSuggestions::SENT_SUBJECTS ] ) as $key ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each one must fit the pattern.
				if ( is_string( $key ) && preg_match( '/^[a-z0-9-]{1,100}$/', $key ) ) {
					$keys[] = $key;
				}
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( $keys ) {
				$this->suggestions->file_chosen( (int) $post_id, $keys, get_current_user_id(), $this->forms->sent_values( $form_id ) );
			}
		} catch ( \Throwable $problem ) {
			// The memory is saved; the subjects are not filed. A historian can still file it later.
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Scouting Memories Taxonomy: the subjects chosen in a form could not be filed: ' . $problem->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}
