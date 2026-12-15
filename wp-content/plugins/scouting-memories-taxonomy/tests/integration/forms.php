<?php
/**
 * Integration check of the "Suggested subjects" box in the form that adds a memory, and of
 * the one memory queued when its PDF text is complete, on the test website.
 *
 * It runs in parts, because a form is sent in a request of its own:
 *
 *   1. start             makes sure two of the example's entries are approved and three of
 *                        their rules validated (it approves and validates only what is not
 *                        yet, and notes exactly that), then checks the suggestions, the box
 *                        and the route.
 *   2. (send the form)   tests/forms/send-form.php, as often as wanted. It prints the memory's number.
 *   3. sent <memory> <keys|none>
 *                        checks what sending left: the links, the log, the kept choice.
 *   4. pdf <memory>      fires the "PDF text changed" signal for a memory whose pages are all
 *                        read, and checks that it is queued once. Give it a memory that was
 *                        sent with NO subject ticked: then what the job finds waits for
 *                        review. For a memory with subjects ticked in the form it expects
 *                        that those subjects are not suggested a second time, and says so.
 *   5. finish <memory> … undoes every batch filed on those memories, removes this check's
 *                        own rows for them (the log of its undone batches too), and returns
 *                        the entries "start" approved to candidates and the rules "start"
 *                        validated to drafts. It touches nothing else: a subject that was
 *                        approved before "start" stays approved.
 *
 * The parts belong together. "start" notes what it approved and validated (option
 * smt_test_forms_check, removed by "finish"). "pdf" and "finish" run only while that note is
 * there; outside the sequence they print NOT RUN and change nothing.
 *
 * The sequence works beside whatever the test site holds and resets nothing. "start" begins
 * only when no earlier sequence is still open.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/forms.php start
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\MemoryFormAdapter;
use ScoutingMemories\Taxonomy\Plugin;
use ScoutingMemories\Taxonomy\Presentation\Forms\SuggestionsBox;

require __DIR__ . '/state.php';

global $wpdb;
$s      = Plugin::services();
$failed = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
$as     = static function ( string $login ): void {
	wp_set_current_user( $login ? (int) get_user_by( 'login', $login )->ID : 0 );
};
$links  = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'sm_subject'" );
$terms  = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'sm_subject'" );
$form   = 6; // "Add a Post".

const SMT_FORM_ENTRIES = array( 'national-jamborees', 'national-jamboree-1937' );
const SMT_FORM_RULES   = array( 'national-jamborees/mentions', 'national-jamboree-1937/names', 'national-jamboree-1937/name-and-date' );
const SMT_FORM_NOTE    = 'smt_test_forms_check'; // What the part "start" approved and validated, until "finish" has put it back.

$note     = get_option( SMT_FORM_NOTE );
$sequence = is_array( $note ) && isset( $note['entries'], $note['rules'] ) ? $note : null;
$outside  = static function ( string $name ): void {
	echo "NOT RUN  forms.php {$name} was not run: it is a part of a sequence that begins with the part \"start\", and no such sequence is open on this website.\n";
	echo "Nothing was checked and nothing was changed. Begin with: forms.php start\n";
};

$part = (string) ( $args[0] ?? '' );

if ( 'start' === $part ) {
	if ( ! SmtTestState::is_test_site() ) {
		echo 'NOT RUN  forms.php start is for the local test website only (an address ending in .ddev.site). This website is ' . home_url() . ". Nothing was checked and nothing was changed.\n";
		return;
	}
	if ( $sequence ) {
		echo "NOT RUN  forms.php start was not run: a sequence that began {$sequence['started']} is still open on this website. Go on with its next part, or end it with the part \"finish\". Nothing was checked and nothing was changed.\n";
		return;
	}
	$as( 'smtest_admin' );

	// (That the form has no box while no subject is approved is checked by the part "finish",
	// in a request of its own: within one request the rules are read only once.)
	// Only what this part approves or validates itself is noted, and only that is put back by "finish".
	$mine = array(
		'entries' => array(),
		'rules'   => array(),
	);
	foreach ( SMT_FORM_ENTRIES as $key ) {
		$entry = $s->entries()->find_by_key( $key );
		if ( $entry && 'approved' === $entry->status ) {
			$check( "{$key} is approved already; it is left as it is", true );
			continue;
		}
		$approved = ! empty( $s->dictionary()->approve( $key )['ok'] );
		$check( "approve {$key}", $approved );
		if ( $approved ) {
			$mine['entries'][] = $key;
		}
	}
	foreach ( SMT_FORM_RULES as $key ) {
		$rule = $s->rules()->find_current( $key );
		if ( $rule && 'validated' === $rule->status ) {
			$check( "{$key} is validated already; it is left as it is", true );
			continue;
		}
		$validated = ! empty( $s->rule_service()->validate( $key )['ok'] );
		$check( "validate {$key}", $validated );
		if ( $validated ) {
			$mine['rules'][] = $key;
		}
	}
	update_option( SMT_FORM_NOTE, $mine + array( 'started' => gmdate( 'Y-m-d H:i:s' ) ), false );

	// A candidate of this check's own, with draft rules: it must never be suggested. Removed again below.
	$s->dictionary()->propose( array( 'entry_key' => 'smt-test-form-candidate', 'canonical_name' => 'Quillbrook Rally', 'domain' => 'local-events' ) );
	$s->rule_service()->make_usual( 'smt-test-form-candidate' );

	// ---- What is suggested. A fresh service: the one made earlier has read the rules already.
	$fs    = new FormSuggestions( $s->classification(), $s->documents(), $s->results(), $s->filing() );
	$typed = array(
		'title'      => 'Our troop at the 1937 National Jamboree',
		'content'    => '<p>Scouts from the council went to Washington, D.C.</p>',
		'subject'    => '',
		'year_start' => '1937',
		'year_end'   => '1937',
		'places'     => array(),
	);
	$found = $fs->suggest( $typed );
	$by    = array_column( $found, null, 'entry_key' );
	$check( 'there is something to suggest', $fs->has_subjects() );
	$check( 'the 1937 jamboree is suggested, ticked, with what was found and where', isset( $by['national-jamboree-1937'] ) && true === $by['national-jamboree-1937']['ticked'] && '1937 National Jamboree' === $by['national-jamboree-1937']['name'] && '' !== $by['national-jamboree-1937']['found'] && 'title' === $by['national-jamboree-1937']['field'], $found );
	$check( 'only approved subjects are suggested', array() === array_filter( array_keys( $by ), static fn( string $key ): bool => 'approved' !== ( $s->entries()->find_by_key( $key )->status ?? '' ) ), array_keys( $by ) );
	$check( 'a candidate subject is never suggested, though its draft rules would find it', 'candidate' === ( $s->entries()->find_by_key( 'smt-test-form-candidate' )->status ?? '' ) && null !== $s->rules()->find_current( 'smt-test-form-candidate/names' ) && array() === $fs->suggest( array( 'title' => 'The Quillbrook Rally at the lake' ) ), $fs->suggest( array( 'title' => 'The Quillbrook Rally at the lake' ) ) );
	$candidate = $s->entries()->find_by_key( 'smt-test-form-candidate' );
	if ( $candidate ) {
		$s->rules()->delete_for_entry( $candidate->id );
		$s->results()->forget_for_entry( $candidate->id );
		$s->entries()->delete( $candidate->id );
	}
	$check( 'that candidate and its rules are removed again', null === $s->entries()->find_by_key( 'smt-test-form-candidate' ) && null === $s->rules()->find_current( 'smt-test-form-candidate/names' ) );
	$check( 'nothing typed, nothing suggested', array() === $fs->suggest( array() ) && array() === $fs->suggest( array( 'title' => 'A weekend at camp' ) ) );
	$check( 'what is typed may be anything: lists and nonsense do no harm', is_array( $fs->suggest( array( 'title' => array( 'x' ), 'content' => null, 'places' => 'no', 'year_start' => 'abcd' ) ) ) );
	$began = microtime( true );
	$long  = $fs->suggest( array( 'title' => 'A long story', 'content' => str_repeat( 'The troop hiked all day. ', 40000 ) . ' 1937 National Jamboree' ) );
	$check( 'a very long text is cut to 20,000 characters and answered quickly', microtime( true ) - $began < 3 && ! isset( array_column( $long, null, 'entry_key' )['national-jamboree-1937'] ), round( microtime( true ) - $began, 2 ) );
	$check( 'filing with nothing chosen is refused', empty( $fs->file_chosen( 1, array(), 1 )['ok'] ) && empty( $s->filing()->file_chosen( array(), 1 )['ok'] ) );

	// ---- The route the box asks.
	$ask = static function ( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/sm-taxonomy/v1/form-suggestions' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		return rest_do_request( $request );
	};
	$as( 'smtest_subscriber' );
	$code = wp_create_nonce( FormSuggestions::CODE_ACTION );
	$check( 'the route refuses a request without the box\'s code', in_array( $ask( $typed )->get_status(), array( 401, 403 ), true ) );
	$check( 'the route refuses a wrong code', in_array( $ask( $typed + array( 'code' => 'abc123' ) )->get_status(), array( 401, 403 ), true ) );
	$answer = $ask( $typed + array( 'code' => $code ) );
	$check( 'with the code, a person who is no historian gets the suggestions', 200 === $answer->get_status() && ! empty( $answer->get_data()['ok'] ) && 'national-jamboree-1937' === ( $answer->get_data()['subjects'][0]['entry_key'] ?? '' ), $answer->get_data() );
	$check( 'the answer holds names of subjects and nothing else', array( 'entry_key', 'field', 'found', 'name', 'relationship', 'ticked' ) === ( static function ( array $row ): array { $keys = array_keys( $row ); sort( $keys ); return $keys; } )( (array) ( $answer->get_data()['subjects'][0] ?? array() ) ) );
	$as( '' );
	$check( 'a visitor who is not signed in, with a code drawn for a visitor, gets them too', 200 === $ask( $typed + array( 'code' => wp_create_nonce( FormSuggestions::CODE_ACTION ) ) )->get_status() );
	$check( 'a code drawn for someone else is refused', in_array( $ask( $typed + array( 'code' => $code ) )->get_status(), array( 401, 403 ), true ) );

	// ---- The box in the form.
	$as( 'smtest_historian' );
	$html = (string) do_shortcode( '[sm_form id="' . $form . '"]' );
	$box  = preg_match( '/<div data-smt-suggestions hidden [^>]*data-smt-config="([^"]*)"[^>]*>.*?<div data-smt-list[^>]*><\/div><\/div>/s', $html, $m ) ? $m : array();
	$conf = $box ? json_decode( html_entity_decode( $box[1], ENT_QUOTES ), true ) : array();
	$check( 'the form that adds a memory has the box, hidden and empty', (bool) $box && 1 === substr_count( $html, 'data-smt-suggestions' ) );
	$check( 'the box stands above the form\'s button', $box && strpos( $html, 'data-smt-suggestions' ) < strrpos( $html, 'type="submit"' ) && strpos( $html, 'data-smt-suggestions' ) > strpos( $html, 'name="sm_form_id"' ) );
	$check( 'the box carries its code and says which field is which', $box && false !== strpos( $box[0], 'name="smt_form_token"' ) && array( 'title' => 67, 'content' => 79, 'excerpt' => 0, 'subject' => 234, 'year_start' => 76, 'year_end' => 77, 'places' => array( 'state' => 288, 'council' => 71, 'camp' => 75, 'lodge' => 73 ) ) === ( $conf['fields'] ?? null ), $conf['fields'] ?? null );
	$check( 'the box\'s script is queued, and needs no other script', wp_script_is( SuggestionsBox::SCRIPT, 'enqueued' ) && array() === wp_scripts()->registered[ SuggestionsBox::SCRIPT ]->deps );
	$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}frm_forms WHERE status = 'published' AND id <> %d AND ( parent_form_id IS NULL OR parent_form_id = 0 ) ORDER BY id LIMIT 1", $form ) );
	$check( "a form that adds no memory (form {$other}) has no box", $other > 0 && false === strpos( (string) do_shortcode( '[sm_form id="' . $other . '"]' ), 'data-smt-suggestions' ) );
	$check( 'a form whose entry is being edited has no box', '' === apply_filters( MemoryFormAdapter::BOX_FILTER, '', array( 'id' => $form ), array(), array( 'entry_id' => 5 ) ) && '' !== apply_filters( MemoryFormAdapter::BOX_FILTER, '', array( 'id' => $form ), array(), array() ) );
	$check( 'what another plugin added to the form before is kept', 0 === strpos( (string) apply_filters( MemoryFormAdapter::BOX_FILTER, '<p>first</p>', array( 'id' => $form ), array(), array() ), '<p>first</p><div data-smt-suggestions' ) );

	// ---- Every class name is one the theme's stylesheet already has.
	$css     = (string) file_get_contents( get_stylesheet_directory() . '/style.css' );
	$missing = array();
	foreach ( array_unique( preg_split( '/\s+/', implode( ' ', SuggestionsBox::CLASSES ) ) ) as $class ) {
		$escaped = preg_replace( '/[^A-Za-z0-9_-]/', '\\\\$0', $class );
		if ( ! preg_match( '/\.' . preg_quote( $escaped, '/' ) . '(?![A-Za-z0-9_\\\\-])/', $css ) ) {
			$missing[] = $class;
		}
	}
	$check( 'every class name of the box is in the theme\'s stylesheet', strlen( $css ) > 1000 && ! $missing, $missing );
	$js = (string) file_get_contents( SMT_DIR . 'assets/js/form-suggestions.js' );
	$check( 'the script is plain JavaScript: no jQuery, no Vue, no Alpine, and it never stops the form being sent', ! preg_match( '/jQuery|\$\(|Vue|Alpine|preventDefault|stopPropagation|\.disabled\s*=|addEventListener\(\s*[\'"]submit/', $js ) );
}

if ( 'sent' === $part ) {
	$memory   = (int) ( $args[1] ?? 0 );
	$expected = 'none' === ( $args[2] ?? 'none' ) ? array() : explode( ',', (string) $args[2] );
	sort( $expected );
	$post     = get_post( $memory );
	$filed    = (array) wp_get_object_terms( $memory, 'sm_subject', array( 'fields' => 'slugs' ) );
	sort( $filed );
	$rows     = $wpdb->get_results( $wpdb->prepare( "SELECT r.*, e.entry_key FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.post_id = %d ORDER BY r.id", $memory ), ARRAY_A );
	$log      = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}smt_assignment_log WHERE post_id = %d ORDER BY id", $memory ), ARRAY_A );
	$check( "memory {$memory} is a new memory this check may look at (test data)", $post instanceof WP_Post && 'post' === $post->post_type && (bool) get_post_meta( $memory, '_sm_test_data', true ) );
	$check( 'it is filed under exactly the chosen subjects', $expected === $filed, $filed );
	if ( $expected ) {
		$keys = array_column( $rows, 'entry_key' );
		sort( $keys );
		$check( 'each choice is kept as a result of its own, with no job', $expected === $keys && array( '0' ) === array_values( array_unique( array_column( $rows, 'job_id' ) ) ), $rows );
		$check( 'the results say: approved, chosen in the form, by the contributor', array( 'approved' ) === array_values( array_unique( array_column( $rows, 'review_status' ) ) ) && count( $rows ) === count( array_filter( $rows, static fn( $r ) => false !== strpos( $r['reasons'], FormSuggestions::CHOSEN ) && (int) $r['reviewed_by'] === (int) $post->post_author && in_array( $r['relationship'], array( 'primary', 'secondary' ), true ) ) ), $rows );
		$check( 'one batch holds them all', 1 === count( array_unique( array_column( $rows, 'batch_id' ) ) ) && '' !== $rows[0]['batch_id'] && array( $rows[0]['batch_id'] ) === array_values( array_unique( array_column( $log, 'batch_id' ) ) ) );
		$check( 'the log has one row per link: added, not there before, by the contributor, with its result', count( $log ) === count( $expected ) && count( $log ) === count( array_filter( $log, static fn( $l ) => 'added' === $l['action'] && '0' === (string) $l['was_present_before'] && (int) $l['user_id'] === (int) $post->post_author && in_array( $l['result_id'], array_column( $rows, 'id' ), false ) ) ), $log );
		$with = array_filter( $rows, static fn( $r ) => 'national-jamboree-1937' === $r['entry_key'] );
		$check( 'what the rules found in what was sent is kept as evidence', ! $with || false !== strpos( (string) reset( $with )['evidence'], 'snippet' ), $with );
		$as( 'smtest_admin' );
		$seen = array_filter( $s->log()->batches( 20 ), static fn( $b ) => $b['batch_id'] === $rows[0]['batch_id'] );
		$check( 'the Rollback page lists the batch', 1 === count( $seen ) && count( $expected ) === (int) reset( $seen )['links_added'], $seen );
	} else {
		$check( 'nothing was kept and nothing logged for it', ! $rows && ! $log, array( $rows, $log ) );
	}
}

if ( 'pdf' === $part ) {
	if ( ! $sequence || ! SmtTestState::is_test_site() ) {
		$outside( 'pdf' );
		return;
	}
	$memory = (int) ( $args[1] ?? 0 );
	require __DIR__ . '/forms-pdf.php';
}

if ( 'finish' === $part ) {
	if ( ! $sequence || ! SmtTestState::is_test_site() ) {
		$outside( 'finish' );
		return;
	}
	$as( 'smtest_admin' );
	$memories = array_values( array_filter( array_map( 'intval', array_slice( $args, 1 ) ) ) );
	foreach ( $memories as $memory ) {
		if ( ! get_post_meta( $memory, '_sm_test_data', true ) ) {
			$check( "memory {$memory} is test data", false );
			continue;
		}
		$batches = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT batch_id FROM {$wpdb->prefix}smt_assignment_log WHERE post_id = %d ORDER BY id", $memory ) );
		foreach ( $batches as $batch ) {
			$undo = $s->rollback()->undo( (string) $batch );
			$check( "memory {$memory}: Rollback undid batch {$batch}", ! empty( $undo['ok'] ) || 'conflict' === ( $undo['errors'][0]['code'] ?? '' ), $undo );
		}
		$check( "memory {$memory}: no subject is left on it", array() === (array) wp_get_object_terms( $memory, 'sm_subject', array( 'fields' => 'slugs' ) ) );
		$open = $s->review()->queue( array( 'queue' => 'all', 'review_status' => 'pending', 'dry_run' => false, 'post_id' => $memory, 'per_page' => 100 ) );
		$kept = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE post_id = %d AND job_id = 0", $memory ) );
		$check( "memory {$memory}: after Rollback its form choices wait for a historian, where a historian can see them", ! $kept || ( ! empty( $open['ok'] ) && $open['total'] >= $kept ), array( $kept, $open['total'] ?? $open ) );
		// The memory is this check's own and is removed next: its results and the page this plugin remembered go with it.
		$wpdb->delete( $wpdb->prefix . 'smt_results', array( 'post_id' => $memory ) );
		$wpdb->delete( $wpdb->prefix . 'smt_documents', array( 'post_id' => $memory ) );
		$wpdb->delete( $wpdb->prefix . 'smt_pdf_text_jobs', array( 'post_id' => $memory ) );
		$wpdb->delete( $wpdb->prefix . 'smt_assignment_log', array( 'post_id' => $memory ) ); // Its batches are undone and the memory goes: Rollback would list batches of a memory that is not there.
		// The jobs the part "pdf" queued for this one memory: their timer entries and their rows.
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}smt_jobs WHERE mode = 'posts' AND scope = %s", wp_json_encode( array( 'post_ids' => array( $memory ), 'collection_id' => 0 ) ) ) ) as $job_id ) {
			$s->scheduler()->unschedule( (int) $job_id );
			$wpdb->delete( $wpdb->prefix . 'smt_results', array( 'job_id' => (int) $job_id ) );
			$wpdb->delete( $wpdb->prefix . 'smt_jobs', array( 'id' => (int) $job_id ) );
		}
		$check( "memory {$memory}: nothing of it is left in this plugin's tables", 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT ( SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE post_id = %d ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}smt_pdf_text_jobs WHERE post_id = %d ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}smt_documents WHERE post_id = %d ) + ( SELECT COUNT(*) FROM {$wpdb->prefix}smt_assignment_log WHERE post_id = %d )", $memory, $memory, $memory, $memory ) ) );
	}
	// Only what the part "start" approved and validated is put back. Anything else stays as it is.
	$own_entries = array_values( array_intersect( SMT_FORM_ENTRIES, (array) $sequence['entries'] ) );
	$own_rules   = array_values( array_intersect( SMT_FORM_RULES, (array) $sequence['rules'] ) );
	foreach ( array_reverse( $own_entries ) as $key ) {
		$entry = $s->entries()->find_by_key( $key );
		if ( $entry && 'approved' === $entry->status ) {
			$back = $s->dictionary()->return_to_candidate( $key );
			$check( "return {$key} to candidate", ! empty( $back['ok'] ), $back );
		}
	}
	foreach ( Config::national_jamborees()['rules'] as $rule ) {
		$now = $s->rules()->find_current( (string) $rule['rule_key'] );
		if ( in_array( $rule['rule_key'], $own_rules, true ) && $now && 'draft' !== $now->status ) {
			$s->rule_service()->save( $rule );
		}
	}
	$keys = "'" . implode( "','", array_map( 'sanitize_key', $own_entries ) ) . "'";
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- keys from this file's own list.
	$check( 'end: the entries this check approved are unverified candidates again', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_entries WHERE entry_key IN ({$keys}) AND ( verification_status <> 'unverified' OR status <> 'candidate' )" ) );
	$check( 'end: the rules this check validated are drafts again', array() === array_filter( $own_rules, static fn( string $key ): bool => 'draft' !== ( $s->rules()->find_current( $key )->status ?? '' ) ) );
	delete_option( SMT_FORM_NOTE );

	// ---- What follows is about the whole database. It holds only when nobody else left anything in it.
	$others = SmtTestState::problems();
	if ( $others ) {
		echo 'NOTE  The test site holds approved subjects, validated rules or filed memories that this check did not make and did not touch.' . "\n";
		echo "NOTE  So the checks that hold only on a site with no approved subject (no box in the form, nothing queued without a validated rule) were left out.\n";
	} else {
		// With no validated rule, complete PDF text queues nothing and nothing is remembered.
		if ( $memories ) {
			$stand = new class() implements \ScoutingMemories\Taxonomy\Application\Pdf\PdfReading {
				public int $memory = 0;
				public function reading_of_memory_with( string $doc_key ): ?array {
					return array(
						'post_id'   => $this->memory,
						'documents' => array( $doc_key => array( 'total' => 2, 'read' => 2, 'failed' => 0, 'retry' => 0 ) ),
					);
				}
			};
			$stand->memory = $memories[0];
			$store         = new \ScoutingMemories\Taxonomy\Infrastructure\WordPress\PdfTextJobs();
			$count         = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_jobs" );
			$said          = ( new \ScoutingMemories\Taxonomy\Application\Pdf\CompletedPdfText( $stand, $store, $s->queue() ) )->on_text_changed( str_repeat( 'd', 32 ) );
			$check( 'with no validated rule, complete PDF text queues nothing, and nothing is remembered that would hold a later job back', 0 === strpos( $said, 'not queued: There are no validated rules yet' ) && null === $store->get( $memories[0] ) && $count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_jobs" ), $said );
		}
		$check( 'end: the test database is in its resting state: no subject term, no link, no validated rule, nothing waiting to be filed', 0 === $terms() && 0 === $links() );
		$check( 'end: no batch is left filed', 0 === count( array_filter( $s->log()->batches( 100 ), static fn( $b ) => '' === $b['undone_at'] ) ) );
		$check( 'end: no result without a job is left', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}smt_results WHERE job_id = 0" ) );
		$as( 'smtest_historian' );
		$check( 'end: with no approved subject, the form has no box again', false === strpos( (string) do_shortcode( '[sm_form id="' . $form . '"]' ), 'data-smt-suggestions' ) );
	}
}

if ( ! in_array( $part, array( 'start', 'sent', 'pdf', 'finish' ), true ) ) {
	echo "Say which part: start, sent <memory> <keys|none>, pdf <memory>, finish <memory> ...\n";
	return;
}
echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
