<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Presentation\Plural;
use ScoutingMemories\Taxonomy\Application\Dictionary\DictionaryService;
use ScoutingMemories\Taxonomy\Application\Rules\RuleService;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Dictionary\EntryValidator;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page "Historical Dictionaries".
 *
 * One job: show the dictionary's entries with their facts, sources and state, and offer
 * the buttons a historian needs: add a candidate, approve one or the ticked ones, mark as
 * verified, add another name, deprecate, return to candidate, merge a duplicate.
 */
final class DictionaryPage {

	private const WORD_LABELS = array(
		'alias'       => 'Another name',
		'ocr_variant' => 'A misspelling seen in PDF text',
		'supporting'  => 'A supporting word (raises the score)',
		'exclusion'   => 'A ruling-out word (a match near it does not count)',
	);

	public function __construct( private Services $services ) {}

	public function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only narrow what is shown.
		$status = sanitize_key( (string) ( $_GET['status'] ?? '' ) );
		$domain = sanitize_key( (string) ( $_GET['domain'] ?? '' ) );
		$search = sanitize_text_field( (string) wp_unslash( $_GET['s'] ?? '' ) );
		// phpcs:enable

		$domains = Config::domains();
		$counts  = $this->services->entries()->counts();
		$entries = $this->services->entries()->find_all(
			array_filter(
				array(
					'status' => $status,
					'domain' => $domain,
					'search' => $search,
					'limit'  => 500,
				)
			)
		);

		echo '<div class="wrap smt-page"><h1>Historical Dictionaries</h1>';
		AdminActions::print_note();
		echo '<p>The dictionary lists the subjects a memory can be filed under. A new entry starts as a <strong>candidate</strong>: nothing is filed under it and it is not a subject yet. When a historian has checked it against its sources and presses <strong>Approve</strong>, it becomes a subject.</p>';
		printf(
			'<p><strong>%d</strong> approved · %s · <strong>%d</strong> deprecated</p>',
			(int) ( $counts[ Entry::APPROVED ] ?? 0 ),
			wp_kses( Plural::of( (int) ( $counts[ Entry::CANDIDATE ] ?? 0 ), '<strong>%d</strong> candidate', '<strong>%d</strong> candidates' ), array( 'strong' => array() ) ),
			(int) ( $counts[ Entry::DEPRECATED ] ?? 0 )
		);

		$this->filter_form( $status, $domain, $search, $domains );
		$this->entries_table( $entries, $domains, $this->services->rule_service()->in_use_by_entry() );
		$this->add_form( $domains );

		echo '<h2>Worked example: the National Jamborees</h2>';
		echo '<p>This adds the National Jamborees and one entry for each jamboree as <strong>candidates, not verified</strong>, each with the source its facts came from, and a draft rule for each. Nothing is approved. Entries that are already there are left as they are.</p>';
		if ( current_user_can( 'smt_manage_rules' ) ) {
			echo AdminActions::form( 'example_jamborees' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in AdminActions::form.
			echo '<button class="button">Add the National Jamborees example</button></form>';
		} else {
			echo '<p><em>The example comes with rules, so it is added by a person who may also change classification rules: an administrator or a manager.</em></p>';
		}
		echo '</div>';
	}

	/** @param array<string,string> $domains */
	private function filter_form( string $status, string $domain, string $search, array $domains ): void {
		echo '<form method="get" class="smt-filter"><input type="hidden" name="page" value="smt-dictionaries">';
		echo '<label>State <select name="status"><option value="">All</option>';
		foreach ( array( Entry::CANDIDATE => 'Candidate', Entry::APPROVED => 'Approved', Entry::DEPRECATED => 'Deprecated' ) as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $status, $value, false ), esc_html( $label ) );
		}
		echo '</select></label> <label>Kind <select name="domain"><option value="">All</option>';
		foreach ( $domains as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $domain, $value, false ), esc_html( $label ) );
		}
		printf( '</select></label> <label>Name or key <input type="search" name="s" value="%s"></label> <button class="button">Show</button></form>', esc_attr( $search ) );
	}

	/**
	 * @param Entry[]              $entries
	 * @param array<string,string> $domains
	 * @param array<string,bool>   $rules   Entry key => whether one of its rules is validated; an entry with no rule is not in it.
	 */
	private function entries_table( array $entries, array $domains, array $rules ): void {
		if ( ! $entries ) {
			echo '<p><em>No entries to show.</em></p>';
			return;
		}
		$without = array_values( array_filter( $entries, static fn( Entry $entry ): bool => Entry::DEPRECATED !== $entry->status && ! isset( $rules[ $entry->entry_key ] ) ) );
		if ( count( $without ) > 1 && current_user_can( 'smt_manage_rules' ) ) {
			// One press for many: every entry in this list that has no rule yet.
			$now = array_slice( $without, 0, RuleService::MOST_AT_ONCE );
			echo AdminActions::form( 'usual_rules_many', array(), 'smt-bulk' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in AdminActions::form.
			foreach ( $now as $entry ) {
				printf( '<input type="hidden" name="entry_keys[]" value="%s">', esc_attr( $entry->entry_key ) );
			}
			printf(
				'<button class="button">Make the usual rules for the %1$d entries in this list that have none</button> <span class="description">%2$sFor each: one draft rule for a memory that names it, and one for a near spelling. Nothing is validated.</span></form>',
				count( $now ),
				count( $without ) > count( $now ) ? esc_html( sprintf( '%d entries have none; at most %d at a time. ', count( $without ), RuleService::MOST_AT_ONCE ) ) : ''
			);
		}
		$candidates = count( array_filter( $entries, static fn( Entry $entry ): bool => Entry::CANDIDATE === $entry->status ) );
		if ( $candidates > 1 ) {
			// One press for many: the tick boxes in the list belong to this form.
			echo AdminActions::form( 'approve_entries', array(), 'smt-bulk', 'smt-approve-ticked' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in AdminActions::form.
			printf(
				'<label><input type="checkbox" data-smt-tick-all="entry"> Tick every candidate in this list (%1$d)</label> <button class="button button-primary">Approve the ticked</button> <span class="description">Check each entry against its sources first. A wider entry is approved before the entries under it. At most %2$d at a time.</span></form>',
				(int) $candidates,
				(int) DictionaryService::MOST_AT_ONCE
			);
		}
		echo '<table class="widefat striped smt-table smt-entries"><thead><tr><th class="smt-col-tick"><span class="screen-reader-text">Tick</span></th><th class="smt-col-entry">Entry</th><th class="smt-col-words">Names and words</th><th class="smt-col-sources">Sources</th><th class="smt-col-state">State</th><th class="smt-col-buttons">Buttons</th></tr></thead><tbody>';
		foreach ( $entries as $entry ) {
			echo '<tr><td class="smt-col-tick">';
			if ( Entry::CANDIDATE === $entry->status && $candidates > 1 ) {
				printf( '<input type="checkbox" form="smt-approve-ticked" name="entry_keys[]" value="%1$s" data-smt-tick="entry" aria-label="%2$s">', esc_attr( $entry->entry_key ), esc_attr( 'Tick ' . $entry->canonical_name ) );
			}
			echo '</td><td>';
			printf( '<strong>%s</strong><br><code>%s</code>', esc_html( $entry->canonical_name ), esc_html( $entry->entry_key ) );
			if ( '' !== $entry->parent_entry_key ) {
				printf( '<br>under <code>%s</code>', esc_html( $entry->parent_entry_key ) );
			}
			printf( '<br>%s', esc_html( $domains[ $entry->domain ] ?? $entry->domain ) );
			$dates = trim( $entry->date_start . ( '' !== $entry->date_end && $entry->date_end !== $entry->date_start ? ' to ' . $entry->date_end : '' ) );
			if ( '' !== $dates ) {
				printf( '<br>%s', esc_html( $dates ) );
			}
			echo '</td><td>';
			foreach ( array(
				'Other names'       => $entry->aliases,
				'PDF misspellings'  => $entry->ocr_variants,
				'Supporting words'  => $entry->supporting_terms,
				'Ruling-out words'  => $entry->exclusion_terms,
			) as $label => $words ) {
				if ( $words ) {
					printf( '<div><em>%s:</em> %s</div>', esc_html( $label ), esc_html( implode( '; ', $words ) ) );
				}
			}
			// Said in the wide column, so the sentence is not broken into single words.
			$has_rule = isset( $rules[ $entry->entry_key ] );
			if ( Entry::DEPRECATED !== $entry->status && ! $has_rule ) {
				printf(
					'<p class="smt-no-rule" data-smt="no-rule"><strong>No rule yet:</strong> no memory can be found for this subject. %s</p>',
					current_user_can( 'smt_manage_rules' )
						? 'Press <strong>Make the usual rules</strong> in this row, or write one on Classification Rules.'
						: 'An administrator or a manager makes its rules: there is nothing for you to do about that here.'
				);
			} elseif ( Entry::APPROVED === $entry->status && ! $rules[ $entry->entry_key ] ) {
				printf(
					'<p class="smt-no-rule" data-smt="draft-rules"><strong>Its rules are still drafts,</strong> so a run that files finds nothing for it yet. %s</p>',
					current_user_can( 'smt_manage_rules' )
						? sprintf( 'Look at them and validate them on <a href="%s">Classification Rules</a>.', esc_url( admin_url( 'admin.php?page=smt-rules' ) ) )
						: 'An administrator or a manager validates them.'
				);
			}
			echo '</td><td>';
			foreach ( $entry->source_refs as $source ) {
				echo '<div>' . ( wp_http_validate_url( $source ) ? sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>', esc_url( $source ) ) : esc_html( $source ) ) . '</div>';
			}
			printf(
				'</td><td><span class="smt-state smt-state-%1$s">%2$s</span><br>%3$s',
				esc_attr( $entry->status ),
				esc_html( ucfirst( $entry->status ) ),
				Entry::VERIFIED === $entry->verification_status ? 'Verified' : 'Not verified'
			);
			echo '</td><td class="smt-buttons">';
			$this->buttons( $entry, $has_rule );
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function buttons( Entry $entry, bool $has_rule ): void {
		$key = array( 'entry_key' => $entry->entry_key );
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- AdminActions::form escapes what it builds.
		if ( ! $has_rule && Entry::DEPRECATED !== $entry->status && current_user_can( 'smt_manage_rules' ) ) {
			echo AdminActions::form( 'usual_rules', $key ) . '<button class="button">Make the usual rules</button></form>';
		}
		if ( Entry::CANDIDATE === $entry->status ) {
			echo AdminActions::form( 'approve_entry', $key ) . '<button class="button button-primary">Approve</button></form>';
		}
		if ( Entry::VERIFIED !== $entry->verification_status && Entry::DEPRECATED !== $entry->status ) {
			echo AdminActions::form( 'verify_entry', $key ) . '<button class="button">Mark as verified</button></form>';
		}
		if ( Entry::APPROVED === $entry->status ) {
			echo AdminActions::form( 'candidate_entry', $key ) . '<button class="button">Return to candidate</button></form>';
			echo AdminActions::form( 'deprecate_entry', $key ) . '<button class="button">Deprecate</button></form>';
		}
		if ( Entry::DEPRECATED === $entry->status ) {
			// The way back from Deprecate: a candidate can be approved again.
			echo AdminActions::form( 'candidate_entry', $key ) . '<button class="button">Return to candidate</button></form>';
		}
		if ( Entry::DEPRECATED !== $entry->status ) {
			// Each box has a label of its own, tied to it by an id that holds the entry's key.
			$id = 'smt-entry-' . sanitize_html_class( $entry->entry_key );
			echo '<details><summary>Rename</summary>' . AdminActions::form( 'rename_entry', $key );
			printf(
				'<label for="%1$s-name">The name of this entry</label><input type="text" name="canonical_name" id="%1$s-name" value="%2$s" maxlength="%3$d" required><label><input type="checkbox" name="keep_old" value="1" checked> Keep the old name as another name</label> <button class="button">Save</button></form></details>',
				esc_attr( $id ),
				esc_attr( $entry->canonical_name ),
				(int) EntryValidator::WORD_LENGTH
			);
			echo '<details><summary>Add a name or word</summary>' . AdminActions::form( 'add_word', $key );
			printf( '<label for="%1$s-kind">What it is</label><select name="kind" id="%1$s-kind">', esc_attr( $id ) );
			foreach ( self::WORD_LABELS as $kind => $label ) {
				printf( '<option value="%s">%s</option>', esc_attr( $kind ), esc_html( $label ) );
			}
			printf( '</select><label for="%1$s-word">The name or word</label><input type="text" name="value" id="%1$s-word" required> <button class="button">Add</button></form></details>', esc_attr( $id ) );
			$words = array(
				'alias'       => $entry->aliases,
				'ocr_variant' => $entry->ocr_variants,
				'supporting'  => $entry->supporting_terms,
				'exclusion'   => $entry->exclusion_terms,
			);
			if ( array_filter( $words ) ) {
				echo '<details><summary>Take a name or word away</summary>' . AdminActions::form( 'remove_word', $key );
				printf( '<label for="%1$s-away">The name or word to take away</label><select name="word" id="%1$s-away">', esc_attr( $id ) );
				foreach ( $words as $kind => $values ) {
					foreach ( $values as $value ) {
						printf( '<option value="%s">%s</option>', esc_attr( $kind . '|' . $value ), esc_html( $value ) );
					}
				}
				echo '</select> <button class="button">Take it away</button></form></details>';
			}
			echo '<details><summary>Merge into another entry</summary>' . AdminActions::form( 'merge_entry', $key );
			printf( '<label for="%1$s-into">Key of the entry that stays</label><input type="text" name="into_key" id="%1$s-into" required> <button class="button">Merge</button></form></details>', esc_attr( $id ) );
			echo '<details><summary>Sit under another entry</summary>' . AdminActions::form( 'move_entry', $key );
			printf( '<label for="%1$s-under">Key of the entry it sits under (empty: under none)</label><input type="text" name="parent_entry_key" id="%1$s-under" value="%2$s"> <button class="button">Move</button></form></details>', esc_attr( $id ), esc_attr( $entry->parent_entry_key ) );
		}
		if ( Entry::CANDIDATE === $entry->status && ! $has_rule ) {
			// Two clicks on purpose: opening the line, then the button.
			echo '<details><summary>Remove this candidate</summary>' . AdminActions::form( 'remove_candidate', $key )
				. '<p>For an entry proposed by mistake. Its names and its key are free again. No memory is changed.</p><button class="button">Remove it</button></form></details>';
		}
		// phpcs:enable
	}

	/** @param array<string,string> $domains */
	private function add_form( array $domains ): void {
		echo '<h2>Add a candidate entry</h2>';
		echo AdminActions::form( 'propose_entry', array(), 'smt-form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><label>Name<br><input type="text" name="canonical_name" class="regular-text" required></label></p>';
		echo '<p><label>Kind<br><select name="domain" required>';
		foreach ( $domains as $value => $label ) {
			printf( '<option value="%s">%s</option>', esc_attr( $value ), esc_html( $label ) );
		}
		echo '</select></label></p>';
		echo '<p><label>Sits under (the key of another entry, or empty)<br><input type="text" name="parent_entry_key" class="regular-text"></label></p>';
		echo '<p><label>Start (a year like 1937, or a day like 1937-06-30; may be empty)<br><input type="text" name="date_start"></label></p>';
		echo '<p><label>End (same form; may be empty)<br><input type="text" name="date_end"></label></p>';
		echo '<p><label>Other names, one on each line<br><textarea name="aliases" rows="3" class="large-text"></textarea></label></p>';
		echo '<p><label>Sources, one on each line (a web address, or a book and page)<br><textarea name="source_refs" rows="3" class="large-text"></textarea></label></p>';
		echo '<p><button class="button button-primary">Add as a candidate</button></p></form>';
	}
}
