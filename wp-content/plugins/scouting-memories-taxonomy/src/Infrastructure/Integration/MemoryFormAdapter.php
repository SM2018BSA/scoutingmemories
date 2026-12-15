<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\Integration;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What this plugin knows about a form of Scouting Forms.
 *
 * One job: say whether a form adds a new memory and, when it does, which of its fields hold
 * the title, the text, the Subject field, the years and the places; and say whether the
 * request being handled is such a form being sent. It only reads. When Scouting Forms is
 * switched off it answers "no", and the rest of the plugin goes on without the form.
 */
final class MemoryFormAdapter {

	/** Scouting Forms' filter where a form is drawn, just above its button. */
	public const BOX_FILTER = 'sm_forms_form_extra_html';

	private const ACTIONS = '\\ScoutingMemories\\Forms\\Actions\\ActionRunner';

	/** The name Scouting Forms posts a sent form's number under. */
	private const SENT_FORM = 'sm_form_id';

	/** The memory's custom field that holds the Subject line. */
	private const SUBJECT_FIELD = 'meta_subject';

	/** @var array<int,array<string,mixed>|null> Form number => its fields, read once per request. */
	private array $read = array();

	public function is_available(): bool {
		return is_callable( array( self::ACTIONS, 'actionsFor' ) );
	}

	/**
	 * The fields of a form that adds a memory; null for every other form.
	 *
	 * @return array{title:int,content:int,excerpt:int,subject:int,year_start:int,year_end:int,places:array<string,int>}|null
	 *         Each number is a field of the form (0 when the form has no such field); places is kind => field.
	 */
	public function fields_of( int $form_id ): ?array {
		if ( $form_id < 1 || ! $this->is_available() ) {
			return null;
		}
		if ( array_key_exists( $form_id, $this->read ) ) {
			return $this->read[ $form_id ];
		}
		$this->read[ $form_id ] = null;

		foreach ( (array) call_user_func( array( self::ACTIONS, 'actionsFor' ), $form_id ) as $action ) {
			$settings = (array) ( $action['settings'] ?? array() );
			if ( 'wppost' !== ( $action['type'] ?? '' ) || 'post' !== ( $settings['post_type'] ?? 'post' ) ) {
				continue;
			}
			if ( ! in_array( 'create', (array) ( $settings['event'] ?? array( 'create' ) ), true ) || ! is_numeric( $settings['post_title'] ?? '' ) ) {
				continue;
			}

			// The memory's custom fields, by name: which field of the form fills each.
			$custom = array();
			foreach ( (array) ( $settings['post_custom_fields'] ?? array() ) as $row ) {
				if ( is_array( $row ) && ! empty( $row['meta_name'] ) && is_numeric( $row['field_id'] ?? '' ) ) {
					$custom[ (string) $row['meta_name'] ] = (int) $row['field_id'];
				}
			}
			$years  = Config::year_taxonomies();
			$places = array();
			foreach ( Config::place_taxonomies() as $taxonomy => $kind ) {
				if ( isset( $custom[ $taxonomy ] ) ) {
					$places[ $kind ] = $custom[ $taxonomy ];
				}
			}

			$this->read[ $form_id ] = array(
				'title'      => (int) $settings['post_title'],
				'content'    => is_numeric( $settings['post_content'] ?? '' ) ? (int) $settings['post_content'] : 0,
				'excerpt'    => is_numeric( $settings['post_excerpt'] ?? '' ) ? (int) $settings['post_excerpt'] : 0,
				'subject'    => $custom[ self::SUBJECT_FIELD ] ?? 0,
				'year_start' => $custom[ $years['start'] ?? '' ] ?? 0,
				'year_end'   => $custom[ $years['end'] ?? '' ] ?? 0,
				'places'     => $places,
			);
			break;
		}
		return $this->read[ $form_id ];
	}

	/**
	 * What was typed into a memory form that is being sent in this request, in the shape
	 * DocumentBuilder::build_typed() reads. Scouting Forms posts each field as item_meta[number].
	 *
	 * @return array<string,mixed> Empty when the form is not a memory form.
	 */
	public function sent_values( int $form_id ): array {
		$fields = $this->fields_of( $form_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only, to look for subjects' names; nothing of it is stored as it is.
		$posted = isset( $_POST['item_meta'] ) && is_array( $_POST['item_meta'] ) ? wp_unslash( $_POST['item_meta'] ) : array();
		if ( ! $fields || ! $posted ) {
			return array();
		}
		$one   = static fn( int $field ): string => $field && is_scalar( $posted[ $field ] ?? null ) ? (string) $posted[ $field ] : '';
		$typed = array( 'places' => array() );
		foreach ( array( 'title', 'content', 'excerpt', 'subject', 'year_start', 'year_end' ) as $part ) {
			$typed[ $part ] = $one( (int) $fields[ $part ] );
		}
		foreach ( $fields['places'] as $kind => $field ) {
			// A place field posts a list of picks, or one line of them with commas between.
			$value = $posted[ $field ] ?? array();
			$tags  = is_array( $value ) ? $value : explode( ',', (string) $value );
			$typed['places'][ $kind ] = array_values( array_filter( array_map( static fn( $tag ): string => is_scalar( $tag ) ? trim( (string) $tag ) : '', $tags ), 'strlen' ) );
		}
		return $typed;
	}

	/** The number of the memory form being sent in this request; 0 when this request is not one. */
	public function sent_memory_form(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only read to know which form was sent; the caller checks its own code.
		$form_id = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST[ self::SENT_FORM ] ) ? absint( wp_unslash( $_POST[ self::SENT_FORM ] ) ) : 0;
		return $form_id && $this->fields_of( $form_id ) ? $form_id : 0;
	}
}
