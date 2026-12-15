<?php
/**
 * Topical subjects (a subject with no year), from proposal to filed links and back.
 *
 *   1. the kinds of subject: eighteen, the four new ones among them;
 *   2. an entry with no rule says so on Historical Dictionaries, and "Make the usual rules"
 *      writes two drafts;
 *   3. a circle of parents is refused in plain words;
 *   4. one topical subject: proposed, approved, its rules validated, found in a real job over
 *      this check's own draft memories, looked at by a historian, filed, and undone on Rollback;
 *   5. a name finds its plural and its singular, and the result says so;
 *   6. a subject found only in the text: often and on many PDF pages reaches Historian Review
 *      as "partly about", one mention stays a passing mention, and neither is filed by itself;
 *   7. a ruling-out word works for a topical subject;
 *   8. a parent subject's query lists the memories filed under the subjects below it;
 *   9. the form's Suggested subjects offer a topical subject.
 *
 * It works beside whatever the test site holds: entries (smt-test-…), draft memories and
 * jobs of its own, removed at the end. It resets nothing, and it proves at its end that
 * everything else is as it was.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/topical.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Plugin;
use ScoutingMemories\Taxonomy\Presentation\Admin;

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'topical.php' ) ) {
	return;
}

global $wpdb;
$s       = Plugin::services();
$api     = apply_filters( 'sm_taxonomy_api', null );
$fixture = new SmtTestFixture();
$failed  = 0;
$check   = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
$as      = static function ( string $login ): void {
	wp_set_current_user( $login ? (int) get_user_by( 'login', $login )->ID : 0 );
};
$code    = static fn( array $answer ): string => (string) ( $answer['errors'][0]['code'] ?? '' );
$said    = static fn( array $answer ): string => (string) ( $answer['errors'][0]['message'] ?? '' );
$page    = static function () use ( $s ): string {
	ob_start();
	( new Admin\DictionaryPage( $s ) )->render();
	return (string) ob_get_clean();
};
// The row of one entry on Historical Dictionaries.
$row     = static function ( string $html, string $key ): string {
	foreach ( explode( '<tr>', $html ) as $piece ) {
		if ( false !== strpos( $piece, '<code>' . $key . '</code>' ) ) {
			return $piece;
		}
	}
	return '';
};
$found   = static function ( int $post_id ) use ( $s ): array {
	return array_column( $s->results()->query( array( 'post_id' => $post_id, 'dry_run' => false, 'per_page' => 100 ) )['items'], null, 'entry_key' );
};
$counts  = static function ( array $result ): array {
	foreach ( (array) ( $result['evidence'] ?? array() ) as $item ) {
		if ( 'counts' === ( $item['field'] ?? '' ) ) {
			return $item;
		}
	}
	return array();
};
$sorted  = static function ( array $numbers ): array {
	$numbers = array_map( 'intval', $numbers );
	sort( $numbers );
	return $numbers;
};

$as( 'smtest_admin' );
$swept  = $fixture->sweep();
$before = SmtTestFixture::picture();
echo 'The site as found: ' . wp_json_encode( array_intersect_key( $before, array_flip( array( 'subjects', 'links', 'entries', 'rules' ) ) ) ) . ( $swept ? "  ({$swept} things an earlier check left were taken away first)" : '' ) . "\n";

// ---- 1. The kinds.
$kinds = Config::domains();
$check( 'there are eighteen kinds, "Other subjects" last', 18 === count( $kinds ) && 'general' === array_key_last( $kinds ), array_keys( $kinds ) );
$check(
	'the four new kinds carry their names',
	'Council History' === ( $kinds['council-history'] ?? '' ) && 'Camp Life' === ( $kinds['camp-life'] ?? '' ) && 'Districts, Troops and Units' === ( $kinds['units'] ?? '' ) && 'Camporees and Local Events' === ( $kinds['local-events'] ?? '' ),
	$kinds
);

// ---- 2. A proposal, and an entry with no rule.
// Names nobody uses, so that only this check's own memories are found.
$as( 'smtest_historian' );
$answers = array(
	$api->propose_entry( array( 'entry_key' => 'smt-test-camp-life', 'canonical_name' => 'Quillbrook Camp Life', 'domain' => 'camp-life' ) ),
	$api->propose_entry( array( 'entry_key' => 'smt-test-staff', 'canonical_name' => 'Quillbrook Staff', 'domain' => 'camp-life', 'parent_entry_key' => 'smt-test-camp-life', 'aliases' => array( 'Quillbrook Crew' ), 'exclusion_terms' => array( 'Sergeant' ) ) ),
	$api->propose_entry( array( 'entry_key' => 'smt-test-muster', 'canonical_name' => 'Quillbrook Muster', 'domain' => 'local-events', 'parent_entry_key' => 'smt-test-camp-life' ) ),
	$api->propose_entry( array( 'entry_key' => 'smt-test-troops', 'canonical_name' => 'Quillbrook Troops', 'domain' => 'units' ) ),
);
$check( 'a historian proposes four topical entries, with no dates and no places, in the new kinds', 4 === count( array_filter( array_column( $answers, 'ok' ) ) ), $answers );
$entry = (array) $api->find_entry( 'smt-test-staff' );
$check( 'a topical entry is a candidate with no dates', 'candidate' === ( $entry['status'] ?? '' ) && '' === ( $entry['date_start'] ?? 'x' ) && 'camp-life' === ( $entry['domain'] ?? '' ) && array( 'Sergeant' ) === ( $entry['exclusion_terms'] ?? null ), $entry );

$html = $page();
$mine = $row( $html, 'smt-test-staff' );
$check( 'Historical Dictionaries says in the entry\'s row that it has no rule', false !== strpos( $mine, 'No rule yet:' ) && false !== strpos( $mine, 'no memory can be found for this subject' ), wp_strip_all_tags( $mine ) );
$check( 'a historian is told who makes the rules, and gets no button for it', false !== strpos( $mine, 'An administrator or a manager makes its rules' ) && false === strpos( $html, 'Make the usual rules' ), wp_strip_all_tags( $mine ) );
$check( 'a historian may not make rules', 'not_allowed' === $code( $s->rule_service()->make_usual( 'smt-test-staff' ) ) );

$as( 'smtest_admin' );
$html = $page();
$mine = $row( $html, 'smt-test-staff' );
$check( 'an administrator gets the button "Make the usual rules" in that row', false !== strpos( $mine, 'value="usual_rules"' ) && false !== strpos( $mine, '>Make the usual rules</button>' ), wp_strip_all_tags( $mine ) );
$check( 'and one button for every entry in the list that has none', (bool) preg_match( '/Make the usual rules for the \d+ entries in this list that have none/', $html ) );

$answer = $s->rule_service()->make_usual( 'smt-test-staff' );
$check( '"Make the usual rules" writes two rules', $answer['ok'] && array( 'smt-test-staff/names', 'smt-test-staff/near-spelling' ) === $answer['rules'] && true === $answer['near_spelling'], $answer );
$names = $s->rules()->find_current( 'smt-test-staff/names' );
$near  = $s->rules()->find_current( 'smt-test-staff/near-spelling' );
$check( 'both are drafts that do not file by themselves', $names && $near && 'draft' === $names->status && 'draft' === $near->status && ! $names->auto_apply && ! $near->auto_apply );
$check( 'the first looks for any name of the entry; the second for its names with one wrong letter', $names && $near && 'alias_of_entry' === $names->conditions['any'][0]['type'] && 'fuzzy' === $near->conditions['any'][0]['type'] && array( 'Quillbrook Staff', 'Quillbrook Crew' ) === $near->conditions['any'][0]['value'], $near ? $near->conditions : null );
$again = $s->rule_service()->make_usual( 'smt-test-staff' );
$check( 'pressing it again is refused: the entry has rules', 'conflict' === $code( $again ) && false !== strpos( $said( $again ), 'already has rules' ), $again );
$check( 'an entry that is not there is refused', 'not_found' === $code( $s->rule_service()->make_usual( 'smt-test-nobody' ) ) );
$as( 'smtest_historian' );
$api->propose_entry( array( 'entry_key' => 'smt-test-short', 'canonical_name' => 'Quibro', 'domain' => 'units' ) );
$as( 'smtest_admin' );
$answer = $s->rule_service()->make_usual( 'smt-test-short' );
$check( 'a short one-word name gets the first rule only, and the answer says so', $answer['ok'] && array( 'smt-test-short/names' ) === $answer['rules'] && false === $answer['near_spelling'], $answer );
$answer = $s->rule_service()->make_usual_many( array( 'smt-test-camp-life', 'smt-test-muster', 'smt-test-staff' ) );
$check( 'several entries at once: made for those with none, refused with a reason for the one that has rules', $answer['ok'] && array( 'smt-test-camp-life', 'smt-test-muster' ) === array_keys( $answer['made'] ) && array( 'smt-test-staff' ) === array_keys( $answer['refused'] ), $answer );
$check( 'the row no longer says "No rule yet"', false === strpos( $row( $page(), 'smt-test-staff' ), 'No rule yet:' ) );

// ---- 3. A circle of parents.
$as( 'smtest_historian' );
$answer = $s->dictionary()->correct( 'smt-test-camp-life', array( 'parent_entry_key' => 'smt-test-staff' ) );
$check( 'a circle of two is refused (invalid)', ! $answer['ok'] && 'invalid' === $code( $answer ), $answer );
$check(
	'the message is plain and names both entries',
	'Nothing was changed: "Quillbrook Camp Life" cannot sit under "Quillbrook Staff", because "Quillbrook Staff" already sits under "Quillbrook Camp Life" (directly, or through the entries between them). That would be a circle. Choose another entry for it to sit under, or none.' === $said( $answer ),
	$said( $answer )
);
$check( 'nothing was changed', '' === ( $api->find_entry( 'smt-test-camp-life' )['parent_entry_key'] ?? 'x' ) );
$api->propose_entry( array( 'entry_key' => 'smt-test-waterfront', 'canonical_name' => 'Quillbrook Waterfront', 'domain' => 'camp-life', 'parent_entry_key' => 'smt-test-staff' ) );
$answer = $s->dictionary()->correct( 'smt-test-camp-life', array( 'parent_entry_key' => 'smt-test-waterfront' ) );
$check( 'a circle through an entry between them is refused too', 'invalid' === $code( $answer ) && false !== strpos( $said( $answer ), 'That would be a circle' ), $answer );
$check( 'an entry under itself stays refused', 'invalid' === $code( $s->dictionary()->correct( 'smt-test-staff', array( 'parent_entry_key' => 'smt-test-staff' ) ) ) );
$answer = $s->dictionary()->correct( 'smt-test-troops', array( 'parent_entry_key' => 'smt-test-camp-life' ) );
$check( 'a move that makes no circle is allowed', $answer['ok'] && 'smt-test-camp-life' === $api->find_entry( 'smt-test-troops' )['parent_entry_key'], $answer );
$s->dictionary()->correct( 'smt-test-troops', array( 'parent_entry_key' => '' ) );
$check( 'and an entry can be moved to sit under none', '' === $api->find_entry( 'smt-test-troops' )['parent_entry_key'] );

// ---- 4. Approve, validate.
$answer = $s->dictionary()->approve_many( array( 'smt-test-staff', 'smt-test-muster', 'smt-test-camp-life' ) );
$check( 'a historian approves the three with one call, the wider one first', $answer['ok'] && 'smt-test-camp-life' === ( $answer['approved'][0] ?? '' ) && 3 === count( $answer['approved'] ), $answer );
$parent = get_term_by( 'slug', 'smt-test-camp-life', 'sm_subject' );
$child  = get_term_by( 'slug', 'smt-test-staff', 'sm_subject' );
$check( 'each is now a subject, the narrower ones under the wider one', $parent && $child && (int) $child->parent === (int) $parent->term_id );
$as( 'smtest_admin' );
$mine = $row( $page(), 'smt-test-staff' );
$check( 'an approved entry whose rules are all drafts says so, and where to validate them', false !== strpos( $mine, 'Its rules are still drafts,' ) && false !== strpos( $mine, 'page=smt-rules' ), wp_strip_all_tags( $mine ) );
$answer = $s->rule_service()->validate_many( array( 'smt-test-staff/names', 'smt-test-staff/near-spelling', 'smt-test-muster/names', 'smt-test-muster/near-spelling', 'smt-test-camp-life/names', 'smt-test-camp-life/near-spelling' ) );
$check( 'an administrator validates the six rules with one call', $answer['ok'] && 6 === count( $answer['validated'] ) && array() === $answer['refused'], $answer );
$check( 'the row says nothing more about rules', false === strpos( $row( $page(), 'smt-test-staff' ), 'smt-no-rule' ) );

// ---- This check's own memories. They are drafts; their PDF pages are handed in for the check.
$about = array();
for ( $number = 1; $number <= 12; $number++ ) {
	$about[] = $number % 2 ? 'Every member of the Quillbrook staff reports to the director. The Quillbrook Staff eats first.' : 'Maps of the trails and of the lake shore.';
}
$once    = array_fill( 0, 12, 'The council met in March and heard the budget.' );
$once[4] = 'A word of thanks went to the Quillbrook staff of last summer.';

$m_title   = $fixture->memory( 'Quillbrook Staff handbook 1958' );
$m_about   = $fixture->memory( 'a handbook in a PDF', $about );
$m_once    = $fixture->memory( 'council minutes in a PDF', $once );
$m_ruled   = $fixture->memory( 'Quillbrook Staff Sergeant Miller comes home' );
$m_plural  = $fixture->memory( 'two Quillbrook Musters of the sixties' );
$m_both    = $fixture->memory( 'Quillbrook Camp Life and the Quillbrook Crew' );
$m_wide    = $fixture->memory( 'a summer of Quillbrook Camp Life' );
$m_nothing = $fixture->memory( 'nothing to find here' );
$check( 'eight draft memories of this check\'s own were made', 8 === count( array_filter( $fixture->posts() ) ) && 'draft' === get_post_status( $m_title ), $fixture->posts() );
$document = $s->documents()->build( $m_about, true );
$check( 'a test memory\'s PDF pages reach the classifier through sm_taxonomy_document', 12 === count( (array) ( $document['ocr_pages'] ?? array() ) ) && false === $document['is_public'] );
$title_before = array( get_post( $m_title )->post_title, get_post( $m_title )->post_content, get_post( $m_title )->post_status, get_post( $m_title )->post_modified_gmt, wp_json_encode( get_post_meta( $m_title ) ) );

// ---- A dry run first: a report, nothing for a historian.
$job = $fixture->job( array( 'mode' => 'posts', 'post_ids' => $fixture->posts() ) );
$check( 'a dry run over the eight memories finishes', 'completed' === ( $job['status'] ?? '' ) && true === ( $job['dry_run'] ?? null ), $job );
$check( 'a dry run puts nothing before a historian', 0 === (int) $s->results()->query( array( 'post_id' => $m_title, 'dry_run' => false ) )['total'] );

// ---- The real job, over this check's own memories only.
$refused = $fixture->job( array( 'mode' => 'full', 'dry_run' => false ) );
$check( 'the check itself refuses a job that files over memories it did not make', false === ( $refused['ok'] ?? true ) && ! isset( $refused['job_id'] ), $refused );
$job = $fixture->job( array( 'mode' => 'posts', 'post_ids' => $fixture->posts(), 'dry_run' => false ) );
$check( 'the real job reads the eight memories and waits for a historian', 'awaiting_review' === ( $job['status'] ?? '' ) && 8 === (int) ( $job['done'] ?? 0 ) && 0 === (int) ( $job['failed'] ?? 1 ), $job );

$r_title = $found( $m_title )['smt-test-staff'] ?? array();
$check( 'named in the title: mainly about the subject, found by the names rule', 'primary' === ( $r_title['relationship'] ?? '' ) && 'smt-test-staff/names' === ( $r_title['rule_key'] ?? '' ) && 'pending' === ( $r_title['review_status'] ?? '' ) && array() === $counts( $r_title ), $r_title );

// ---- 6. Found in the text only.
$r_about = $found( $m_about )['smt-test-staff'] ?? array();
$c_about = $counts( $r_about );
$check( 'a PDF plainly about the subject is "partly about" it', 'secondary' === ( $r_about['relationship'] ?? '' ) && 60 === ( $r_about['score'] ?? 0 ), $r_about );
$check( 'its explanation shows the counts', 12 === ( $c_about['occurrences'] ?? 0 ) && 6 === ( $c_about['pages'] ?? 0 ) && 12 === ( $c_about['pages_read'] ?? 0 ) && 'Found 12 times in the text, on 6 of 12 PDF pages, and not in the title or the Subject field.' === ( $c_about['snippet'] ?? '' ), $c_about );
$check( 'it carries the reason "text_only" and needs a historian', in_array( 'text_only', (array) ( $r_about['reasons'] ?? array() ), true ) && true === ( $r_about['needs_review'] ?? null ) && 'pending' === ( $r_about['review_status'] ?? '' ), $r_about['reasons'] ?? null );
$r_once = $found( $m_once )['smt-test-staff'] ?? array();
$c_once = $counts( $r_once );
$check( 'one mention in a PDF stays a passing mention', 'incidental' === ( $r_once['relationship'] ?? '' ) && 40 === ( $r_once['score'] ?? 0 ) && 1 === ( $c_once['occurrences'] ?? 0 ) && 'Found once in the text, on 1 of 12 PDF pages, and not in the title or the Subject field.' === ( $c_once['snippet'] ?? '' ), array( $r_once['relationship'] ?? null, $c_once ) );

$as( 'smtest_historian' );
$queue = $s->review()->queue( array( 'queue' => 'suggested', 'review_status' => 'pending', 'dry_run' => false, 'post_id' => $m_about ) );
$check( 'Historian Review: the PDF about the subject waits under "Suggested"', $queue['ok'] && 1 === (int) $queue['total'] && 'smt-test-staff' === ( $queue['items'][0]['entry_key'] ?? '' ), $queue['total'] ?? null );
$queue = $s->review()->queue( array( 'queue' => 'incidental', 'review_status' => 'pending', 'dry_run' => false, 'post_id' => $m_once ) );
$check( 'Historian Review: the one mention waits under "Passing mentions"', $queue['ok'] && 1 === (int) $queue['total'], $queue['total'] ?? null );
$check( 'a passing mention cannot be approved as it is', 'conflict' === $code( $s->review()->approve( (int) ( $r_once['result_id'] ?? 0 ) ) ) );

// ---- 7. A ruling-out word.
$check( '"Quillbrook Staff Sergeant": the ruling-out word next to the name stops the match', ! isset( $found( $m_ruled )['smt-test-staff'] ), array_keys( $found( $m_ruled ) ) );
$check( 'a memory that names nothing has no result', array() === $found( $m_nothing ) );

// ---- 5. Plural and singular.
$r_plural = $found( $m_plural )['smt-test-muster'] ?? array();
$first    = (array) ( $r_plural['evidence'][0] ?? array() );
$check( '"Quillbrook Musters" is found for the entry "Quillbrook Muster", by the names rule', 'primary' === ( $r_plural['relationship'] ?? '' ) && 'smt-test-muster/names' === ( $r_plural['rule_key'] ?? '' ) && ! in_array( 'fuzzy_match', (array) ( $r_plural['reasons'] ?? array() ), true ), $r_plural );
$check( 'the explanation says it is the plural of the name', 'Quillbrook Musters' === ( $first['matched'] ?? '' ) && 'other_number' === ( $first['form'] ?? '' ), $first );

// ---- Subjects under subjects.
$r_both = $found( $m_both );
$check( 'a memory that names a subject and the wider subject is kept under the narrower one only', array( 'smt-test-staff' ) === array_keys( $r_both ), array_keys( $r_both ) );
$check( 'a memory that names only the wider subject is kept under that', array( 'smt-test-camp-life' ) === array_keys( $found( $m_wide ) ), array_keys( $found( $m_wide ) ) );

// ---- 4. A historian approves; an administrator files.
$ids = array_map(
	'intval',
	array( $r_title['result_id'] ?? 0, $r_about['result_id'] ?? 0, $r_plural['result_id'] ?? 0, $r_both['smt-test-staff']['result_id'] ?? 0, $found( $m_wide )['smt-test-camp-life']['result_id'] ?? 0 )
);
$answer = $s->review()->approve_batch( $ids );
$check( 'ticked together, four are approved; the one found in the text only is refused and still waits', ! empty( $answer['ok'] ) && 4 === (int) ( $answer['approved'] ?? 0 ) && array( (int) ( $r_about['result_id'] ?? 0 ) ) === array_keys( (array) ( $answer['refused'] ?? array() ) ) && 'Found in the text only, not in the title or the Subject field: read it, then press Approve on its own card.' === reset( $answer['refused'] ) && 'pending' === ( $s->results()->find( (int) ( $r_about['result_id'] ?? 0 ) )['review_status'] ?? '' ), $answer );
$check( 'a historian who has read it approves it on its own card', ! empty( $s->review()->approve( (int) ( $r_about['result_id'] ?? 0 ) )['ok'] ) );
$check( 'a historian may not file', 'not_allowed' === $code( $s->filing()->file_approved( $ids ) ) );
$check( 'nothing is filed by approving', ! has_term( 'smt-test-staff', 'sm_subject', $m_title ) && ! has_term( 'smt-test-staff', 'sm_subject', $m_about ) );

$heard    = array();
$listener = static function ( $post_ids, $slugs, $batch_id, $what ) use ( &$heard, $sorted ): void {
	$slugs = array_map( 'strval', (array) $slugs );
	sort( $slugs );
	$heard[] = array( $sorted( (array) $post_ids ), $slugs, (string) $batch_id, (string) $what );
};
add_action( 'sm_taxonomy_assignments_changed', $listener, 10, 4 );

$as( 'smtest_admin' );
$filed = $s->filing()->file_approved( $ids );
$batch = (string) ( $filed['batch_id'] ?? '' );
$fixture->batch( $batch );
$mine  = $sorted( array( $m_title, $m_about, $m_plural, $m_both, $m_wide ) );
$check( 'an administrator files them: five new links in one batch', ! empty( $filed['ok'] ) && 5 === (int) $filed['filed'] && 5 === (int) $filed['links_added'] && '' !== $batch, $filed );
$check( 'the memories are linked to the subject that was found, in sm_subject', has_term( 'smt-test-staff', 'sm_subject', $m_title ) && has_term( 'smt-test-staff', 'sm_subject', $m_about ) && has_term( 'smt-test-muster', 'sm_subject', $m_plural ) && has_term( 'smt-test-staff', 'sm_subject', $m_both ) && has_term( 'smt-test-camp-life', 'sm_subject', $m_wide ) );
$check( 'the passing mention and the ruled-out memory are not linked', array() === wp_get_object_terms( $m_once, 'sm_subject', array( 'fields' => 'ids' ) ) && array() === wp_get_object_terms( $m_ruled, 'sm_subject', array( 'fields' => 'ids' ) ) );
$check( 'filing fired sm_taxonomy_assignments_changed once, with the memories, the subjects, the batch and "applied"', 1 === count( $heard ) && $mine === $heard[0][0] && array( 'smt-test-camp-life', 'smt-test-muster', 'smt-test-staff' ) === $heard[0][1] && $batch === $heard[0][2] && 'applied' === $heard[0][3], $heard );
clean_post_cache( $m_title );
$check( 'filing changed nothing else of the memory: title, text, state, date and meta are the same', array( get_post( $m_title )->post_title, get_post( $m_title )->post_content, get_post( $m_title )->post_status, get_post( $m_title )->post_modified_gmt, wp_json_encode( get_post_meta( $m_title ) ) ) === $title_before );

// ---- 8. A parent's page.
$ids_of = static function ( array $tax_query ) use ( $sorted ): array {
	$query = new WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'tax_query'      => array( $tax_query ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- a check.
		)
	);
	return $sorted( $query->posts );
};
$under  = $ids_of( array( 'taxonomy' => 'sm_subject', 'field' => 'slug', 'terms' => 'smt-test-camp-life' ) );
$check( 'a query for the wider subject lists the memories filed under the subjects below it, each once', $mine === $under, $under );
$check( 'with include_children switched off it lists only what is filed under the wider subject itself', array( $m_wide ) === $ids_of( array( 'taxonomy' => 'sm_subject', 'field' => 'slug', 'terms' => 'smt-test-camp-life', 'include_children' => false ) ) );
$check( 'a query for a narrower subject lists its own memories', $sorted( array( $m_title, $m_about, $m_both ) ) === $ids_of( array( 'taxonomy' => 'sm_subject', 'field' => 'slug', 'terms' => 'smt-test-staff' ) ) );
clean_term_cache( array( (int) $parent->term_id ), 'sm_subject' );
$stored = (int) get_term( (int) $parent->term_id, 'sm_subject' )->count;
$check( 'the wider term\'s own stored count is not the number of that query, so a page counts the query, not the term', $stored < count( $mine ), $stored );

// ---- 4. And back: Rollback.
$as( 'smtest_historian' );
$check( 'a historian may not undo a batch', 'not_allowed' === $code( $s->rollback()->undo( $batch ) ) );
$as( 'smtest_admin' );
$heard  = array();
$undone = $s->rollback()->undo( $batch );
$check( 'Rollback undoes the batch: five links removed', ! empty( $undone['ok'] ) && 5 === (int) $undone['links_removed'] && 0 === (int) $undone['left_alone'], $undone );
$check( 'no memory of the batch is linked any more', array() === $ids_of( array( 'taxonomy' => 'sm_subject', 'field' => 'slug', 'terms' => 'smt-test-camp-life' ) ) );
$check( 'undoing fired the action with "rolled_back"', 1 === count( $heard ) && $batch === $heard[0][2] && 'rolled_back' === $heard[0][3], $heard );
$check( 'the batch cannot be undone twice', 'conflict' === $code( $s->rollback()->undo( $batch ) ) );
$again = $found( $m_title )['smt-test-staff'] ?? array();
$check( 'its results wait for a historian again', 'pending' === ( $again['review_status'] ?? '' ), $again['review_status'] ?? null );
remove_action( 'sm_taxonomy_assignments_changed', $listener, 10 );

// ---- 9. The form.
$suggest = static fn( array $typed ): array => array_column( $s->form_suggestions()->suggest( $typed ), null, 'entry_key' );
$offered = $suggest( array( 'title' => 'Our two Quillbrook Musters', 'content' => 'Photographs from both.' ) );
$check( 'Suggested subjects offers a topical subject for what is typed, ticked, by the same matching (here its plural)', isset( $offered['smt-test-muster'] ) && true === $offered['smt-test-muster']['ticked'] && 'Quillbrook Muster' === $offered['smt-test-muster']['name'] && 'Quillbrook Musters' === $offered['smt-test-muster']['found'], $offered );
$offered = $suggest( array( 'title' => 'A summer by the lake', 'content' => 'The Quillbrook Crew ran the boats.' ) );
$check( 'a subject named once in the text only is offered, not ticked', isset( $offered['smt-test-staff'] ) && false === $offered['smt-test-staff']['ticked'] && 'content' === $offered['smt-test-staff']['field'], $offered );
$offered = $suggest( array( 'title' => 'Quillbrook Staff Sergeant Miller' ) );
$check( 'the ruling-out word holds in the form too', ! isset( $offered['smt-test-staff'] ), array_keys( $offered ) );
$offered = $suggest( array( 'title' => 'Quillbrook Troops on parade' ) );
$check( 'a candidate entry is not offered', ! isset( $offered['smt-test-troops'] ), array_keys( $offered ) );

// ---- Put everything back.
$fixture->remove();
$after = SmtTestFixture::picture();
$check( 'end: this check\'s entries, rules, subjects, memories, jobs and batch are gone', null === $api->find_entry( 'smt-test-staff' ) && null === $s->rules()->find_current( 'smt-test-staff/names' ) && false === get_term_by( 'slug', 'smt-test-staff', 'sm_subject' ) && null === get_post( $m_title ) && array() === $s->log()->batch( $batch ) );
$check( 'end: everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
