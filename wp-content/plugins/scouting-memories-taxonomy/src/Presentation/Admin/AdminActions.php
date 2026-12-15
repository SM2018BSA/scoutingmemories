<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Presentation\Plural;
use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The buttons of the plugin's dashboard pages.
 *
 * One job: take one pressed button, check it came from the page (nonce), hand it to the
 * service that does the work, and send the person back to the page with what happened in
 * one plain sentence. The services check the person's right; this class decides nothing.
 */
final class AdminActions {

	public const ACTION = 'smt_do';
	private const NOTE  = 'smt_note_';

	public function __construct( private Services $services ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/** The start of a button's form. Close it with </form>. */
	public static function form( string $what, array $hidden = array(), string $class = '', string $id = '' ): string {
		$html  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '>';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		$html .= '<input type="hidden" name="what" value="' . esc_attr( $what ) . '">';
		$html .= wp_nonce_field( self::ACTION, '_wpnonce', true, false );
		foreach ( $hidden as $name => $value ) {
			$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		return $html;
	}

	/** Print what the last pressed button did, once. */
	public static function print_note(): void {
		$key  = self::NOTE . get_current_user_id();
		$note = get_transient( $key );
		if ( ! is_array( $note ) ) {
			return;
		}
		delete_transient( $key );
		// The plugin's own block, not WordPress's "notice": on this website another plugin gathers
		// every dashboard notice into a panel of its own, where a person would not look for it.
		printf(
			'<div class="smt-note smt-note-%1$s" role="%2$s"><p>%3$s</p></div>',
			empty( $note['ok'] ) ? 'error' : 'ok',
			empty( $note['ok'] ) ? 'alert' : 'status',
			esc_html( (string) ( $note['message'] ?? '' ) )
		);
	}

	public function handle(): void {
		check_admin_referer( self::ACTION );
		$what = sanitize_key( (string) ( $_POST['what'] ?? '' ) );
		$key  = sanitize_title( (string) wp_unslash( $_POST['entry_key'] ?? '' ) );
		$s    = $this->services;

		switch ( $what ) {
			case 'propose_entry':
				$answer = $s->dictionary()->propose( self::entry_from_form() );
				$done   = 'The entry was added as a candidate. It is not in use until a historian approves it.';
				break;
			case 'approve_entry':
				$answer = $s->dictionary()->approve( $key );
				$done   = 'The entry is approved. It is now a subject that memories can be filed under.';
				break;
			case 'approve_entries':
				$answer = $s->dictionary()->approve_many( array_map( 'sanitize_title', (array) wp_unslash( $_POST['entry_keys'] ?? array() ) ) );
				$done   = '';
				if ( $answer['ok'] ) {
					$done = Plural::of( count( $answer['approved'] ), '%d entry was approved. It is now a subject.', '%d entries were approved. They are now subjects.' );
					if ( $answer['refused'] ) {
						$done .= sprintf( ' Not approved: %d. ', count( $answer['refused'] ) ) . implode( ' ', array_map( static fn( $key, $why ): string => $key . ': ' . $why, array_keys( $answer['refused'] ), $answer['refused'] ) );
					}
				}
				break;
			case 'candidate_entry':
				$answer = $s->dictionary()->return_to_candidate( $key );
				$done   = 'The entry is a candidate again. Its subject term was removed.';
				break;
			case 'remove_candidate':
				$answer = $s->dictionary()->remove_candidate( $key );
				$done   = $answer['ok'] ? sprintf( 'The candidate "%s" was removed from the dictionary. Its names and its key are free again. No memory was changed.', $answer['name'] ) : '';
				break;
			case 'deprecate_entry':
				$answer = $s->dictionary()->deprecate( $key );
				$done   = 'The entry is deprecated. It is no longer suggested. Memories already filed under it stay filed.';
				break;
			case 'verify_entry':
				$answer = $s->dictionary()->correct( $key, array( 'verification_status' => Entry::VERIFIED ) );
				$done   = 'The entry is marked as verified.';
				break;
			case 'add_word':
				$answer = $s->dictionary()->add_word( $key, sanitize_key( (string) ( $_POST['kind'] ?? '' ) ), sanitize_text_field( (string) wp_unslash( $_POST['value'] ?? '' ) ) );
				$done   = 'The word was added.';
				break;
			case 'remove_word':
				$word   = explode( '|', (string) wp_unslash( $_POST['word'] ?? '' ), 2 );
				$value  = sanitize_text_field( (string) ( $word[1] ?? '' ) );
				$answer = $s->dictionary()->remove_word( $key, sanitize_key( $word[0] ), $value );
				$done   = sprintf( '"%s" was taken off the entry. What was already found stays as it is; the next run no longer looks for it.', $value );
				break;
			case 'merge_entry':
				$answer = $s->dictionary()->merge( $key, sanitize_title( (string) wp_unslash( $_POST['into_key'] ?? '' ) ) );
				$done   = 'The duplicate was merged. Its names are now other names of the entry that stays.'
					. ( empty( $answer['duplicate_removed'] )
						? ' The duplicate was an approved entry, so it stays in the dictionary as deprecated, and its rules are retired.'
						: ' The duplicate was a candidate, so it was removed from the dictionary, and its rules were removed with it (' . Plural::of( (int) ( $answer['rule_versions_removed'] ?? 0 ), '%d rule version', '%d rule versions' ) . ').' );
				break;
			case 'rename_entry':
				$answer = $s->dictionary()->rename( $key, sanitize_text_field( (string) wp_unslash( $_POST['canonical_name'] ?? '' ) ), ! empty( $_POST['keep_old'] ) );
				$done   = '';
				if ( $answer['ok'] ) {
					$done = sprintf( 'The entry is now named "%1$s". Its key is still %2$s, and what is filed under it stays filed.', $answer['name'], $key )
						. ( $answer['kept'] ? sprintf( ' "%s" is kept as another name.', $answer['old_name'] ) : sprintf( ' "%s" was not kept as another name.', $answer['old_name'] ) );
				}
				break;
			case 'move_entry':
				$under  = sanitize_title( (string) wp_unslash( $_POST['parent_entry_key'] ?? '' ) );
				$answer = $s->dictionary()->correct( $key, array( 'parent_entry_key' => $under ) );
				$done   = '' === $under ? 'The entry now sits under no other entry.' : sprintf( 'The entry now sits under %s.', $under );
				break;
			case 'usual_rules':
				$answer = $s->rule_service()->make_usual( $key );
				$done   = '';
				if ( $answer['ok'] ) {
					$done = sprintf(
						$answer['near_spelling']
							? 'Two draft rules were made for "%s": one for a memory that names it, and one for a near spelling.'
							: 'One draft rule was made for "%s", for a memory that names it. None was made for a near spelling, because its names are too short for that to be safe.',
						$answer['name']
					) . ' A dry run already uses them. A run that files uses them once the entry is approved and the rules are validated: open Classification Rules, look at them, tick them and press "Validate the ticked".';
				}
				break;
			case 'usual_rules_many':
				$answer = $s->rule_service()->make_usual_many( array_map( 'sanitize_title', (array) wp_unslash( $_POST['entry_keys'] ?? array() ) ) );
				$done   = '';
				if ( $answer['ok'] ) {
					$done = 'Draft rules were made for ' . Plural::of( count( $answer['made'] ), '%d entry', '%d entries' ) . ' (' . Plural::of( (int) array_sum( array_map( 'count', $answer['made'] ) ), '%d rule', '%d rules' ) . '). A dry run already uses them. A run that files uses them once the entries are approved and the rules are validated: open Classification Rules, tick them and press "Validate the ticked".';
					if ( $answer['refused'] ) {
						$done .= sprintf( ' Not made: %d. ', count( $answer['refused'] ) ) . implode( ' ', array_map( static fn( $key, $why ): string => $key . ': ' . $why, array_keys( $answer['refused'] ), $answer['refused'] ) );
					}
				}
				break;
			case 'example_jamborees':
				$answer = $s->examples()->enter_national_jamborees();
				$done   = $answer['ok']
					? 'Added ' . Plural::of( (int) $answer['entries_added'], '%d candidate entry', '%d candidate entries' ) . ' and ' . Plural::of( (int) $answer['rules_added'], '%d draft rule', '%d draft rules' ) . '. ' . Plural::of( (int) $answer['already_there'], '%d was already there.', '%d were already there.' )
						. ( $answer['problems'] ? ' Not added: ' . implode( ' ', array_map( static fn( $k, $v ) => $k . ': ' . $v, array_keys( $answer['problems'] ), $answer['problems'] ) ) : '' )
					: '';
				break;
			case 'file_approved':
				$answer = $s->filing()->file_approved();
				$done   = $answer['ok']
					? 'Filed ' . Plural::of( (int) $answer['filed'], '%d approved result', '%d approved results' ) . ': ' . Plural::of( (int) $answer['links_added'], '%d new link', '%d new links' ) . ', ' . Plural::of( (int) $answer['already_there'], '%d was already there', '%d were already there' ) . '. ' . Plural::of( (int) $answer['remaining'], '%d more waits.', '%d more wait.' )
					: '';
				break;
			case 'rollback':
				$answer = $s->rollback()->undo( sanitize_text_field( (string) wp_unslash( $_POST['batch_id'] ?? '' ) ) );
				$done   = $answer['ok']
					? 'The batch was undone: ' . Plural::of( (int) $answer['links_removed'], '%d link removed', '%d links removed' ) . ', ' . Plural::of( (int) $answer['left_alone'], '%d left alone because it was there before the batch.', '%d left alone because they were there before the batch.' )
					: '';
				break;
			case 'save_settings':
				if ( current_user_can( 'smt_run_queue' ) ) {
					$s->settings()->save(
						array(
							'batch_size'    => (int) ( $_POST['batch_size'] ?? 0 ),
							'batch_seconds' => (int) ( $_POST['batch_seconds'] ?? 0 ),
						)
					);
					$answer = Answer::ok();
				} else {
					$answer = Answer::error( Answer::NOT_ALLOWED, 'You may not change the queue\'s settings.' );
				}
				$done = 'The queue settings were saved.';
				break;
			default:
				$answer = Answer::error( Answer::INVALID, 'That button is not known.' );
				$done   = '';
		}

		set_transient(
			self::NOTE . get_current_user_id(),
			array(
				'ok'      => ! empty( $answer['ok'] ),
				'message' => empty( $answer['ok'] ) ? implode( ' ', array_column( (array) $answer['errors'], 'message' ) ) : $done,
			),
			300
		);
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . AdminMenu::PARENT ) );
		exit;
	}

	/** @return array<string,mixed> The "Add a candidate entry" form as an entry in the contract's shape. */
	private static function entry_from_form(): array {
		$lines = static fn( string $name ): array => array_values(
			array_filter( array_map( 'sanitize_text_field', preg_split( '/\R/u', (string) wp_unslash( $_POST[ $name ] ?? '' ) ) ?: array() ) )
		);
		return array(
			'canonical_name'   => sanitize_text_field( (string) wp_unslash( $_POST['canonical_name'] ?? '' ) ),
			'domain'           => sanitize_key( (string) ( $_POST['domain'] ?? '' ) ),
			'parent_entry_key' => sanitize_title( (string) wp_unslash( $_POST['parent_entry_key'] ?? '' ) ),
			'date_start'       => sanitize_text_field( (string) wp_unslash( $_POST['date_start'] ?? '' ) ),
			'date_end'         => sanitize_text_field( (string) wp_unslash( $_POST['date_end'] ?? '' ) ),
			'aliases'          => $lines( 'aliases' ),
			'source_refs'      => $lines( 'source_refs' ),
		);
	}
}
