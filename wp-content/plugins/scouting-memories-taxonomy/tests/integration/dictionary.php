<?php
/**
 * Integration check of the dictionary's rules on the test website:
 *
 *   1. a name is held by one entry only (contract 1.2.0, section 6.1, propose_entry);
 *   2. when a candidate duplicate is merged away, its rules and its results go with it, and an
 *      approved duplicate stays as a deprecated entry with its rules retired;
 *   3. several entries are approved, and several rules validated, with one call ("Approve the
 *      ticked", "Validate the ticked"): same rights, same actions fired, the wider entry first.
 *
 * It stands on its own data: entries whose keys begin "smt-test-", which it removes again. Of
 * the example it only reads the entry national-jamborees and its other name "National
 * Jamboree". It works beside whatever the test site holds, resets nothing, and proves at
 * its end that everything else is as it was.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/dictionary.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'dictionary.php' ) ) {
	return;
}

global $wpdb;
$p       = $wpdb->prefix;
$fixture = new SmtTestFixture();
wp_set_current_user( (int) get_user_by( 'login', 'smtest_admin' )->ID );
$fixture->sweep();
$before  = SmtTestFixture::picture();
$s       = Plugin::services();
$api    = apply_filters( 'sm_taxonomy_api', null );
$failed = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
$as     = static function ( string $login ): void {
	wp_set_current_user( (int) get_user_by( 'login', $login )->ID );
};
$code    = static fn( array $answer ): string => (string) ( $answer['errors'][0]['code'] ?? '' );
$entries = static fn(): int => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries" );
$rules   = static fn( string $like ): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}smt_rules WHERE rule_key LIKE %s", $like ) );
$orphans = static fn(): int => (int) $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM {$p}smt_rules r LEFT JOIN {$p}smt_entries e ON e.id = r.entry_id WHERE e.id IS NULL ) + ( SELECT COUNT(*) FROM {$p}smt_results r LEFT JOIN {$p}smt_entries e ON e.id = r.entry_id WHERE e.id IS NULL ) + ( SELECT COUNT(*) FROM {$p}smt_entry_terms t LEFT JOIN {$p}smt_entries e ON e.id = t.entry_id WHERE e.id IS NULL )" );
$own     = static fn(): int => (int) $wpdb->get_var( "SELECT ( SELECT COUNT(*) FROM {$p}smt_entries WHERE entry_key LIKE 'smt-test-%' ) + ( SELECT COUNT(*) FROM {$p}smt_rules WHERE rule_key LIKE 'smt-test-%' )" );
$rule    = static fn( string $entry_key, string $words ): array => array(
	'rule_key'   => $entry_key . '/title',
	'entry_key'  => $entry_key,
	'conditions' => array( 'any' => array( array( 'type' => 'phrase', 'field' => 'title', 'value' => array( $words ) ) ) ),
);

$as( 'smtest_admin' );
$count_start   = $entries();
$orphans_start = $orphans();
$check( 'start: none of this check\'s own entries or rules is there', 0 === $own(), $own() );
$check( 'start: no rule, result or word points at an entry that is gone', 0 === $orphans_start, $orphans_start );
$parent = (array) $api->find_entry( 'national-jamborees' );
$check( 'the example\'s entry national-jamborees has "National Jamboree" as another name', in_array( 'National Jamboree', (array) ( $parent['aliases'] ?? array() ), true ), $parent['aliases'] ?? null );

// ---- 1. A name is held by one entry only.
$answer = $api->propose_entry( array( 'canonical_name' => 'National Jamboree', 'domain' => 'national-jamborees' ) );
$check( 'a name that is another name of an entry is refused: conflict, with the key of the entry that holds it', ! $answer['ok'] && 'conflict' === $code( $answer ) && 'national-jamborees' === ( $answer['entry_key'] ?? '' ), $answer );
$check( 'nothing was added for it', $count_start === $entries() && null === $api->find_entry( 'national-jamboree' ) );
$check( 'the message is plain and names the entry and its key', false !== strpos( (string) $answer['errors'][0]['message'], '"National Jamboree" is already another name of the entry "' . $parent['canonical_name'] . '" (key national-jamborees)' ), $answer['errors'][0]['message'] ?? null );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-shout', 'canonical_name' => '  NATIONAL   JAMBOREES ', 'domain' => 'national-jamborees' ) );
$check( 'capitals and spaces make no difference; an entry\'s own name is held too', 'conflict' === $code( $answer ) && 'national-jamborees' === ( $answer['entry_key'] ?? '' ) && false !== strpos( (string) $answer['errors'][0]['message'], 'already has an entry named' ), $answer );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-gathering', 'canonical_name' => 'SMT test gathering, please ignore', 'aliases' => array( 'SMT test gathering 2', '1937 national jamboree' ), 'domain' => 'national-jamborees' ) );
$check( 'a new name whose other name is held is refused too, with the key of the holder', 'conflict' === $code( $answer ) && 'national-jamboree-1937' === ( $answer['entry_key'] ?? '' ) && null === $api->find_entry( 'smt-test-gathering' ), $answer );
$answer = $api->propose_entry( array( 'entry_key' => 'national-jamborees', 'canonical_name' => 'SMT test with a key that is taken', 'domain' => 'national-jamborees' ) );
$check( 'a key that is already there is refused, and the answer carries that key', 'conflict' === $code( $answer ) && 'national-jamborees' === ( $answer['entry_key'] ?? '' ), $answer );
$check( 'none of the refusals added anything', $count_start === $entries() && 0 === $own() );

$as( 'smtest_historian' ); // The person who adds an entry on the Historical Dictionaries page: the same guard, the same message.
$answer = $s->dictionary()->propose( array( 'canonical_name' => 'National Scout Jamboree', 'domain' => 'national-jamborees' ) );
$check( 'a historian adding an entry by hand gets the same refusal', 'conflict' === $code( $answer ) && 'national-jamborees' === ( $answer['entry_key'] ?? '' ) && $count_start === $entries(), $answer );
$as( 'smtest_subscriber' );
$check( 'a person without the right is told so, not which entry holds the name', 'not_allowed' === $code( $api->propose_entry( array( 'canonical_name' => 'National Jamboree', 'domain' => 'national-jamborees' ) ) ) );
$as( 'smtest_admin' );

$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-stays', 'canonical_name' => 'SMT test entry that stays, please ignore', 'aliases' => array( 'SMT test stays' ), 'domain' => 'memorabilia' ) );
$check( 'a name nobody holds is added as a candidate', $answer['ok'] && 'smt-test-stays' === $answer['entry_key'] && 'candidate' === $api->find_entry( 'smt-test-stays' )['status'], $answer );
$answer = $api->propose_entry( array( 'canonical_name' => 'smt test stays', 'domain' => 'memorabilia' ) );
$check( 'proposing one of its names again answers with its key', 'conflict' === $code( $answer ) && 'smt-test-stays' === ( $answer['entry_key'] ?? '' ), $answer );

// ---- 2. A candidate duplicate is merged away: its rules and results go with it.
$check( 'a duplicate under another name is added', $api->propose_entry( array( 'entry_key' => 'smt-test-duplicate', 'canonical_name' => 'SMT test duplicate, please ignore', 'aliases' => array( 'SMT test double' ), 'domain' => 'memorabilia' ) )['ok'] );
$check( 'the duplicate gets a rule, which is then retired: two versions', $api->propose_rule( $rule( 'smt-test-duplicate', 'Valley Forge' ) )['ok'] && 1 === $rules( 'smt-test-duplicate/%' ) );
$job = (int) ( $fixture->job( array( 'mode' => 'posts', 'post_ids' => array( 3599 ) ) )['job_id'] ?? 0 );
$duplicate_id = (int) $s->entries()->find_by_key( 'smt-test-duplicate' )->id;
$found        = static fn( int $entry_id ): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}smt_results WHERE entry_id = %d", $entry_id ) );
$check( 'a dry run found the duplicate in a memory (a result for it is kept)', $found( $duplicate_id ) > 0, $found( $duplicate_id ) );
$check( 'retire the rule', $s->rule_service()->retire( 'smt-test-duplicate/title' )['ok'] && 2 === $rules( 'smt-test-duplicate/%' ), $rules( 'smt-test-duplicate/%' ) );

$as( 'smtest_subscriber' );
$check( 'a person without the right may not merge (not_allowed)', 'not_allowed' === $code( $s->dictionary()->merge( 'smt-test-duplicate', 'smt-test-stays' ) ) );
$as( 'smtest_admin' );
$merged = $s->dictionary()->merge( 'smt-test-duplicate', 'smt-test-stays' );
$stays  = (array) $api->find_entry( 'smt-test-stays' );
$check( 'the merge says: the duplicate was removed, with two rule versions', $merged['ok'] && 'smt-test-stays' === $merged['entry_key'] && true === $merged['duplicate_removed'] && 2 === $merged['rule_versions_removed'], $merged );
$check( 'the duplicate is gone from the dictionary', null === $api->find_entry( 'smt-test-duplicate' ) );
$check( 'its names are now other names of the entry that stays', in_array( 'SMT test duplicate, please ignore', $stays['aliases'], true ) && in_array( 'SMT test double', $stays['aliases'], true ), $stays['aliases'] ?? null );
$check( 'every version of its rules went with it', 0 === $rules( 'smt-test-duplicate/%' ) && null === $s->rules()->find_current( 'smt-test-duplicate/title' ) );
$check( 'the results for it went with it', 0 === $found( $duplicate_id ) );
$check( 'no rule, result or word points at an entry that is gone', $orphans_start === $orphans(), $orphans() );
$answer = $api->propose_entry( array( 'canonical_name' => 'SMT test duplicate, please ignore', 'domain' => 'memorabilia' ) );
$check( 'proposing the merged name again adds nothing and answers with the key of the entry that stays', 'conflict' === $code( $answer ) && 'smt-test-stays' === ( $answer['entry_key'] ?? '' ) && null === $api->find_entry( 'smt-test-duplicate-please-ignore' ), $answer );

// ---- An approved duplicate stays, deprecated; its rules are retired and kept.
$check( 'a second duplicate is added, approved, and gets a rule', $api->propose_entry( array( 'entry_key' => 'smt-test-approved', 'canonical_name' => 'SMT test approved duplicate, please ignore', 'domain' => 'memorabilia' ) )['ok'] && $s->dictionary()->approve( 'smt-test-approved' )['ok'] && $api->propose_rule( $rule( 'smt-test-approved', 'Valley Forge' ) )['ok'] );
$approved_id = (int) $s->entries()->find_by_key( 'smt-test-approved' )->id;
$merged      = $s->dictionary()->merge( 'smt-test-approved', 'smt-test-stays' );
$after       = (array) $api->find_entry( 'smt-test-approved' );
$now         = $s->rules()->find_current( 'smt-test-approved/title' );
$check( 'the merge says: the duplicate was not removed', $merged['ok'] && false === $merged['duplicate_removed'] && 0 === $merged['rule_versions_removed'], $merged );
$check( 'the approved duplicate stays in the dictionary as deprecated, without a subject term', 'deprecated' === ( $after['status'] ?? '' ) && '' === ( $after['term_slug'] ?? 'x' ) && false === get_term_by( 'slug', 'smt-test-approved', 'sm_subject' ), $after );
$check( 'its rule is kept and its newest version is retired', 2 === $rules( 'smt-test-approved/%' ) && $now && 'retired' === $now->status, $now ? $now->status : null );
$check( 'still nothing points at an entry that is gone', $orphans_start === $orphans(), $orphans() );
$answer = $api->propose_entry( array( 'canonical_name' => 'SMT test approved duplicate, please ignore', 'domain' => 'memorabilia' ) );
$check( 'its name now belongs to the entry that stays: proposing it answers with that key, not with the deprecated one', 'conflict' === $code( $answer ) && 'smt-test-stays' === ( $answer['entry_key'] ?? '' ), $answer );

// ---- A deprecated entry holds no name.
$check( 'an entry is added, approved and deprecated', $api->propose_entry( array( 'entry_key' => 'smt-test-old', 'canonical_name' => 'SMT test old name, please ignore', 'domain' => 'memorabilia' ) )['ok'] && $s->dictionary()->approve( 'smt-test-old' )['ok'] && $s->dictionary()->deprecate( 'smt-test-old' )['ok'] );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-new', 'canonical_name' => 'SMT test old name, please ignore', 'domain' => 'memorabilia' ) );
$check( 'the name of a deprecated entry is free: it can be proposed again', $answer['ok'] && 'smt-test-new' === $answer['entry_key'], $answer );

// ---- "Other subjects": a subject that fits none of the other kinds (master decision AD-24).
$kinds = \ScoutingMemories\Taxonomy\Config::domains();
$check( 'the list of kinds ends with general, shown as "Other subjects"', 'general' === array_key_last( $kinds ) && 'Other subjects' === $kinds['general'] && 18 === count( $kinds ), $kinds );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-other', 'canonical_name' => 'SMT test everyday subject, please ignore', 'domain' => 'general' ) );
$found  = $api->find_entry( 'smt-test-other' );
$check( 'propose_entry with the kind general is taken: a candidate, unverified, kind general', $answer['ok'] && 'smt-test-other' === $answer['entry_key'] && $found && 'general' === $found['domain'] && 'candidate' === $found['status'] && 'unverified' === $found['verification_status'], array( $answer, $found ) );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-no-kind', 'canonical_name' => 'SMT test subject with no kind, please ignore', 'domain' => '' ) );
$check( 'propose_entry with no kind is refused (invalid), in words that name the field "Kind", and nothing is added', ! $answer['ok'] && 'invalid' === $code( $answer ) && false !== strpos( (string) $answer['errors'][0]['message'], 'from the list under "Kind"' ) && null === $api->find_entry( 'smt-test-no-kind' ), $answer );
$answer = $api->propose_entry( array( 'entry_key' => 'smt-test-no-kind', 'canonical_name' => 'SMT test subject with no kind, please ignore', 'domain' => 'not-a-kind' ) );
$check( 'a kind that is not in the list is refused the same way', ! $answer['ok'] && 'invalid' === $code( $answer ) && null === $api->find_entry( 'smt-test-no-kind' ), $answer );
$html = ( static function () use ( $s ): string {
	ob_start();
	( new \ScoutingMemories\Taxonomy\Presentation\Admin\DictionaryPage( $s ) )->render();
	return (string) ob_get_clean();
} )();
$check( 'Historical Dictionaries offers "Other subjects" under Kind, in the filter and in the form that adds an entry', 2 === substr_count( $html, '<option value="general">Other subjects</option>' ), substr_count( $html, 'Other subjects' ) );

// ---- Every box under "Add a name or word" and "Merge into another entry" has a label of its own.
preg_match_all( '/<label for="([^"]+)">([^<]+)<\/label>/', $html, $labels, PREG_SET_ORDER );
$ids    = array();
$broken = array();
foreach ( $labels as $label ) {
	$ids[] = $label[1];
	if ( 1 !== preg_match_all( '/<(?:select|input)\b[^>]*\bid="' . preg_quote( $label[1], '/' ) . '"/', $html ) ) {
		$broken[] = $label[1];
	}
}
$texts = array_count_values( array_column( $labels, 2 ) );
$rows  = substr_count( $html, '<summary>Add a name or word</summary>' );
$check( 'each row\'s "What it is", "The name or word" and "Key of the entry that stays" is a label tied to one box only', $rows > 0 && array() === $broken && count( $ids ) === count( array_unique( $ids ) ) && $rows === ( $texts['What it is'] ?? 0 ) && $rows === ( $texts['The name or word'] ?? 0 ) && $rows === ( $texts['Key of the entry that stays'] ?? 0 ) && false === strpos( $html, 'Array' ), array( $rows, $texts, array_slice( $broken, 0, 3 ) ) );

// ---- Several at once: "Approve the ticked" and "Validate the ticked".
$fired = array( 'approved' => array(), 'validated' => array() );
$on_approved  = static function ( $entry ) use ( &$fired ): void {
	$fired['approved'][] = (string) ( $entry['entry_key'] ?? '' );
};
$on_validated = static function ( $rule ) use ( &$fired ): void {
	$fired['validated'][] = (string) ( $rule['rule_key'] ?? '' );
};
add_action( 'sm_taxonomy_entry_approved', $on_approved );
add_action( 'sm_taxonomy_rule_validated', $on_validated );
$check( 'a wider entry, an entry under it, and a draft rule for each are added', $api->propose_entry( array( 'entry_key' => 'smt-test-wide', 'canonical_name' => 'SMT test wide, please ignore', 'domain' => 'memorabilia' ) )['ok'] && $api->propose_entry( array( 'entry_key' => 'smt-test-narrow', 'canonical_name' => 'SMT test narrow, please ignore', 'domain' => 'memorabilia', 'parent_entry_key' => 'smt-test-wide' ) )['ok'] && $api->propose_rule( $rule( 'smt-test-wide', 'SMT test wide words' ) )['ok'] && $api->propose_rule( $rule( 'smt-test-narrow', 'SMT test narrow words' ) )['ok'] );
$as( 'smtest_subscriber' );
$check( 'a person without the right is refused both', 'not_allowed' === $code( $s->dictionary()->approve_many( array( 'smt-test-wide' ) ) ) && 'not_allowed' === $code( $s->rule_service()->validate_many( array( 'smt-test-wide/title' ) ) ) && 'candidate' === $api->find_entry( 'smt-test-wide' )['status'] );
$as( 'smtest_historian' );
$check( 'a historian may approve several, and may not validate rules', 'not_allowed' === $code( $s->rule_service()->validate_many( array( 'smt-test-wide/title' ) ) ) );
$answer = $s->dictionary()->approve_many( array() );
$check( 'an empty list is refused in plain words', 'invalid' === $code( $answer ) && 'Tick at least one entry first.' === $answer['errors'][0]['message'], $answer );
$as( 'smtest_admin' );
$answer = $s->rule_service()->validate_many( array( 'smt-test-wide/title', 'smt-test-narrow/title' ) );
$check( 'rules of candidates are not validated, and each says why', $answer['ok'] && array() === $answer['validated'] && 2 === count( $answer['refused'] ) && array() === $fired['validated'], $answer );
$as( 'smtest_historian' );
$answer = $s->dictionary()->approve_many( array( 'SMT-TEST-NARROW', 'smt-test-wide', 'smt-test-wide', 'smt-test-not-there' ) );
$check( 'several entries are approved with one call, the wider one first, and what could not be approved says why', $answer['ok'] && array( 'smt-test-wide', 'smt-test-narrow' ) === $answer['approved'] && array( 'smt-test-not-there' ) === array_keys( $answer['refused'] ) && '' !== $answer['refused']['smt-test-not-there'], $answer );
$check( 'each approval fired the same action as a single Approve, in that order', array( 'smt-test-wide', 'smt-test-narrow' ) === $fired['approved'] && 'approved' === $api->find_entry( 'smt-test-narrow' )['status'] && false !== get_term_by( 'slug', 'smt-test-narrow', 'sm_subject' ), $fired );
$check( 'at most 100 at a time', 100 === \ScoutingMemories\Taxonomy\Application\Dictionary\DictionaryService::MOST_AT_ONCE && 100 === \ScoutingMemories\Taxonomy\Application\Rules\RuleService::MOST_AT_ONCE );
$as( 'smtest_admin' );
$answer = $s->rule_service()->validate_many( array( 'smt-test-wide/title', 'smt-test-narrow/title', 'smt-test-wide/not-there' ) );
$check( 'several rules are validated with one call, and what could not be validated says why', $answer['ok'] && array( 'smt-test-wide/title', 'smt-test-narrow/title' ) === $answer['validated'] && array( 'smt-test-wide/not-there' ) === array_keys( $answer['refused'] ), $answer );
$check( 'each validation fired the same action as a single Validate', array( 'smt-test-wide/title', 'smt-test-narrow/title' ) === $fired['validated'] && 'validated' === $s->rules()->find_current( 'smt-test-narrow/title' )->status, $fired );
$check( 'an empty list of rules is refused in plain words', 'Tick at least one rule first.' === ( $s->rule_service()->validate_many( array() )['errors'][0]['message'] ?? '' ) );
remove_action( 'sm_taxonomy_entry_approved', $on_approved );
remove_action( 'sm_taxonomy_rule_validated', $on_validated );

// ---- Put everything back: this check's own entries and their rules are removed.
foreach ( array( 'smt-test-narrow', 'smt-test-wide', 'smt-test-approved', 'smt-test-old' ) as $key ) {
	$s->dictionary()->return_to_candidate( $key );
}
foreach ( array( 'smt-test-narrow', 'smt-test-wide', 'smt-test-approved', 'smt-test-old', 'smt-test-new', 'smt-test-stays', 'smt-test-other', 'smt-test-no-kind' ) as $key ) {
	$entry = $s->entries()->find_by_key( $key );
	if ( $entry ) {
		$s->rules()->delete_for_entry( $entry->id );
		$s->results()->forget_for_entry( $entry->id );
		$s->entries()->delete( $entry->id );
	}
}
$check( 'end: this check\'s own entries and rules are removed', 0 === $own() && $count_start === $entries(), array( $own(), $entries() ) );
$check( 'end: nothing points at an entry that is gone', $orphans_start === $orphans(), $orphans() );
$fixture->remove();
$after = SmtTestFixture::picture();
$check( 'end: the job this check made is removed', null === $s->jobs()->find( $job ) );
$check( 'end: everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
