<?php
/**
 * One real hand-off to the Taxonomy plugin, through its API (shared contract 6.1).
 *
 * Run (from the site's folder), with Scouting Memories Taxonomy switched on:
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/taxonomy-handoff.php
 *
 * WHAT IT MAKES, in the Taxonomy plugin's own data (written by that plugin, through its own
 * API, as the shared contract allows):
 *   one CANDIDATE entry   key  sma-test-jamboree              name "SMA test: Jamboree"
 *   one DRAFT rule        key  sma-test-jamboree/title-or-subject
 * Both are plainly this plugin's test data (the keys begin "sma-test-"). Nothing is approved,
 * verified or filed, no term is made and no memory is touched.
 *
 * It also sends the same name once more under another key (sma-test-jamboree-two), as a
 * narrower subject of a wider one that is not in the dictionary. This plugin asks the
 * dictionary for the name first, so nothing is proposed and the wider subject is not asked
 * for: it goes on with the key of the entry that holds the name. Asked directly, the
 * Taxonomy plugin adds nothing either: it answers "conflict" with that key (contract 6.1
 * of version 1.2.0).
 *
 * WHAT IT LEAVES BEHIND: nothing. The contract has no method to take a proposal back and
 * the Taxonomy plugin has no page for it, so at its end the test removes the entry, its
 * names and words and every version of its rule itself, and checks that the dictionary
 * holds as many entries, words and rule versions as before the test. See
 * tests/leftovers.php: it is the one file of this plugin that names the Taxonomy plugin's
 * tables, and it removes nothing but this test data.
 *
 * Everything else about sending is tried with stand-ins, in tests/laboratory.php.
 */

use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'SMA_VERSION' ) ) {
	echo "Scouting Memories Analysis is switched off. Switch it on first.\n";
	exit( 1 );
}

$GLOBALS['sma_leftovers_functions_only'] = true;
require SMA_DIR . 'tests/leftovers.php';

$GLOBALS['sma_checks'] = 0;
$GLOBALS['sma_failed'] = array();

function sma_check( string $what, bool $is, string $detail = '' ): void {
	++$GLOBALS['sma_checks'];
	echo ( $is ? '  ok      ' : '  FAILED  ' ) . $what . ( ! $is && '' !== $detail ? "\n          " . $detail : '' ) . "\n";
	if ( ! $is ) {
		$GLOBALS['sma_failed'][] = $what;
	}
}

const SMA_TEST_ENTRY = 'sma-test-jamboree';
const SMA_TEST_RULE  = 'sma-test-jamboree/title-or-subject';
const SMA_TEST_TWICE = 'sma-test-jamboree-two';
const SMA_TEST_WIDER = 'sma-test-no-such-wider-subject';

global $wpdb;
$sma_services = new Services();
$sma_taxonomy = $sma_services->taxonomy_api();
if ( ! $sma_taxonomy->offers( 'propose_entry' ) || ! $sma_taxonomy->offers( 'propose_rule' ) ) {
	echo 'Scouting Memories Taxonomy does not answer: ' . ( $sma_taxonomy->why_unavailable( 'propose_entry' )['errors'][0]['message'] ?? 'it does not offer propose_rule.' ) . " Nothing was tried.\n";
	exit( 1 );
}
$sma_run = $sma_services->runs()->latest_with_status( RunRepository::COMPLETED );
$sma_all = $sma_run ? array_column( $sma_services->recommendations()->of_candidates( (int) $sma_run['id'], array( 'jamboree' ) )['jamboree'] ?? array(), null, 'type' ) : array();
if ( ! isset( $sma_all['subject'], $sma_all['classification_rule'], $sma_all['discovery_card'] ) ) {
	echo "The newest finished scan has no candidate \"Jamboree\" to model the test on. Run a scan first.\n";
	exit( 1 );
}

// What already existed must be the same afterwards: memories, terms and their links.
$sma_existing = static fn(): array => array(
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships}" ),
	(string) $wpdb->get_var( "SELECT CONCAT(COUNT(*),'/',MAX(post_modified_gmt)) FROM {$wpdb->posts}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ),
);
$sma_before   = $sma_existing();
$sma_mine     = array( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'sma_decisions' ), (string) $wpdb->get_var( 'SELECT CONCAT(COUNT(*),\'/\',SUM(status = \'new\')) FROM ' . $wpdb->prefix . 'sma_recommendations' ) );

// The real "Jamboree" recommendations of the newest scan, renamed so that what is sent is
// plainly test data. They are not rows of this plugin (number 0), so nothing of the real
// candidate is marked as decided or sent.
$sma_subject                               = $sma_all['subject'];
$sma_subject['recommendation_id']          = 0;
$sma_subject['subject_key']                = SMA_TEST_ENTRY;
$sma_subject['title']                      = 'SMA test: Jamboree';
$sma_subject['status']                     = 'approved';
$sma_subject['sent_ref']                   = '';
$sma_subject['proposal']['entry_key']      = SMA_TEST_ENTRY;
$sma_subject['proposal']['canonical_name'] = 'SMA test: Jamboree';
$sma_subject['proposal']['aliases']        = array();
$sma_subject['proposal']['source_refs']    = array( 'Test data of Scouting Memories Analysis (tests/taxonomy-handoff.php). Safe to remove.' );

$sma_rule                          = $sma_all['classification_rule'];
$sma_rule['recommendation_id']     = 0;
$sma_rule['subject_key']           = SMA_TEST_ENTRY;
$sma_rule['title']                 = 'SMA test: Jamboree';
$sma_rule['status']                = 'approved';
$sma_rule['sent_ref']              = '';
$sma_rule['proposal']['rule_key']  = SMA_TEST_RULE;
$sma_rule['proposal']['entry_key'] = SMA_TEST_ENTRY;

$sma_api    = apply_filters( 'sm_taxonomy_api', null );
$sma_there  = null !== $sma_api->find_entry( SMA_TEST_ENTRY );
$sma_sender = $sma_services->sender();
echo 'Before: the test entry is ' . ( $sma_there ? 'there already (from an earlier run of this test)' : 'not there yet' ) . ".\n";

echo "Signed out\n";
wp_set_current_user( 0 );
if ( ! $sma_there ) {
	$sma_answer = $sma_sender->send( $sma_subject );
	sma_check( 'The Taxonomy plugin refuses a person who may not change the dictionary ("not_allowed"), and nothing is added', false === $sma_answer['ok'] && 'not_allowed' === $sma_answer['errors'][0]['code'] && null === $sma_api->find_entry( SMA_TEST_ENTRY ), wp_json_encode( $sma_answer ) );
}

echo "As an administrator\n";
$sma_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );

if ( ! $sma_there ) {
	$sma_answer = $sma_sender->send( $sma_rule );
	sma_check( 'A rule before its subject is not sent: "Approve the subject first"', false === $sma_answer['ok'] && 'conflict' === $sma_answer['errors'][0]['code'], wp_json_encode( $sma_answer ) );
}

$sma_answer = $sma_sender->send( $sma_subject );
sma_check( 'Sending the subject works' . ( $sma_there ? ' (it was there already, so nothing is added)' : '' ), true === $sma_answer['ok'] && 'entry:' . SMA_TEST_ENTRY === ( $sma_answer['reference'] ?? '' ) && $sma_there === ! empty( $sma_answer['already_there'] ), wp_json_encode( $sma_answer ) );
$sma_entry = (array) $sma_api->find_entry( SMA_TEST_ENTRY );
sma_check( 'The dictionary now holds it as a CANDIDATE entry, unverified, under the key that was sent', SMA_TEST_ENTRY === ( $sma_entry['entry_key'] ?? '' ) && 'candidate' === ( $sma_entry['status'] ?? '' ) && 'unverified' === ( $sma_entry['verification_status'] ?? '' ) && 'SMA test: Jamboree' === ( $sma_entry['canonical_name'] ?? '' ), wp_json_encode( $sma_entry ) );
sma_check( 'It is not among the approved entries', ! in_array( SMA_TEST_ENTRY, array_column( (array) $sma_api->vocabulary( array( 'search' => 'SMA test', 'limit' => 50 ) ), 'entry_key' ), true ) );
$sma_answer = $sma_sender->send( $sma_subject );
$sma_found  = array_keys( array_column( (array) $sma_api->vocabulary( array( 'status' => 'candidate', 'search' => 'SMA test', 'limit' => 50 ) ), 'entry_key' ), SMA_TEST_ENTRY, true );
sma_check( 'Sending it again adds nothing: one such candidate entry, "already there"', true === $sma_answer['ok'] && ! empty( $sma_answer['already_there'] ) && 1 === count( $sma_found ), wp_json_encode( $sma_answer ) . ' found ' . count( $sma_found ) );

// The same name under another key, inside a wider subject the dictionary does not have:
// the dictionary's own key is the one to go on with, and the wider subject is not asked for.
$sma_twice                                 = $sma_subject;
$sma_twice['type']                         = 'taxonomy_term';
$sma_twice['subject_key']                  = SMA_TEST_TWICE;
$sma_twice['proposal']['entry_key']        = SMA_TEST_TWICE;
$sma_twice['proposal']['parent_entry_key'] = SMA_TEST_WIDER;
$sma_answer                                = $sma_sender->send( $sma_twice );
sma_check( 'The same name under another key, inside a wider subject that is not in the dictionary: this plugin finds the entry that holds the name and goes on with its key, without asking for the wider subject', null === $sma_api->find_entry( SMA_TEST_WIDER ) && true === $sma_answer['ok'] && 'entry:' . SMA_TEST_ENTRY === ( $sma_answer['reference'] ?? '' ) && ! empty( $sma_answer['already_there'] ) && SMA_TEST_ENTRY === ( $sma_answer['held_under'] ?? '' ) && null === $sma_api->find_entry( SMA_TEST_TWICE ), wp_json_encode( $sma_answer ) );
$sma_direct                     = (array) $sma_twice['proposal'];
$sma_direct['parent_entry_key'] = '';
$sma_answer                     = (array) $sma_api->propose_entry( $sma_direct );
sma_check( 'Asked directly, the Taxonomy plugin adds nothing and answers "conflict" with the key of the entry that holds the name', false === ( $sma_answer['ok'] ?? null ) && 'conflict' === ( $sma_answer['errors'][0]['code'] ?? '' ) && SMA_TEST_ENTRY === ( $sma_answer['entry_key'] ?? '' ) && null === $sma_api->find_entry( SMA_TEST_TWICE ), wp_json_encode( $sma_answer ) );

$sma_post = (int) ( $sma_all['discovery_card']['evidence']['sample_post_ids'][0] ?? 0 );
$sma_doc  = $sma_post ? $sma_api->build_document( $sma_post, false ) : null;
$sma_with = static function () use ( $sma_api, $sma_doc ): array {
	return array_values( array_filter( (array) $sma_api->classify( (array) $sma_doc, array( 'entry_keys' => array( SMA_TEST_ENTRY ), 'include_drafts' => true ) ), static fn( $one ): bool => is_array( $one ) && SMA_TEST_RULE === ( $one['rule_key'] ?? '' ) ) );
};
$sma_rule_there = is_array( $sma_doc ) && count( $sma_with() ) > 0;

$sma_answer = $sma_sender->send( $sma_rule );
sma_check( 'Sending the rule works' . ( $sma_rule_there ? ' (or says it is there already)' : '' ), true === $sma_answer['ok'] ? 'rule:' . SMA_TEST_RULE === ( $sma_answer['reference'] ?? '' ) : ( $sma_rule_there && 'conflict' === ( $sma_answer['errors'][0]['code'] ?? '' ) ), wp_json_encode( $sma_answer ) );
$sma_results = is_array( $sma_doc ) ? $sma_with() : array();
sma_check( 'The Taxonomy plugin now tries the DRAFT rule on a Jamboree memory when drafts are asked for (memory ' . $sma_post . ')', 1 === count( $sma_results ) && SMA_TEST_ENTRY === $sma_results[0]['entry_key'] && true === $sma_results[0]['needs_review'], wp_json_encode( $sma_results ) );
$sma_plain = is_array( $sma_doc ) ? array_filter( (array) $sma_api->classify( $sma_doc, array( 'entry_keys' => array( SMA_TEST_ENTRY ) ) ), static fn( $one ): bool => is_array( $one ) && SMA_TEST_RULE === ( $one['rule_key'] ?? '' ) ) : array( 'no document' );
sma_check( 'Without asking for drafts the draft rule gives nothing: it files nothing by itself', array() === $sma_plain, wp_json_encode( $sma_plain ) );

echo "Nothing else changed\n";
wp_set_current_user( 0 );
sma_check( 'No term, no term link, no memory and no memory setting was added or changed', $sma_before === $sma_existing(), wp_json_encode( $sma_before ) . ' / ' . wp_json_encode( $sma_existing() ) );
sma_check( 'Nothing of this plugin\'s own decisions or recommendations was marked', $sma_mine === array( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'sma_decisions' ), (string) $wpdb->get_var( 'SELECT CONCAT(COUNT(*),\'/\',SUM(status = \'new\')) FROM ' . $wpdb->prefix . 'sma_recommendations' ) ) );

echo "Tidying up\n";
// Every other entry, word and rule version of the dictionary, counted without this test's own.
$sma_others = static function () use ( $wpdb ): array {
	$p  = $wpdb->prefix . 'smt_';
	$id = sma_leftover_dictionary()['entry_id'];
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return array(
		(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}entries WHERE id <> %d", $id ) ),
		(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}entry_terms WHERE entry_id <> %d", $id ) ),
		(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}rules WHERE entry_id <> %d", $id ) ),
	);
	// phpcs:enable
};
$sma_others_before = $sma_others();
$sma_was           = sma_leftover_dictionary();
$sma_removed       = sma_remove_leftover_dictionary();
$sma_now           = sma_leftover_dictionary();
sma_check( 'The test entry, its names and words and every version of its rule are removed again (' . $sma_removed['entries'] . ' entry, ' . $sma_removed['words'] . ' names and words, ' . $sma_removed['rule_versions'] . ' rule versions)', '' === $sma_removed['kept'] && 1 === $sma_removed['entries'] && $sma_was['words'] === $sma_removed['words'] && $sma_was['rule_versions'] === $sma_removed['rule_versions'] && $sma_removed['rule_versions'] >= 1 && 0 === $sma_now['entry_id'], wp_json_encode( $sma_removed ) . ' was ' . wp_json_encode( $sma_was ) );
sma_check( 'The Taxonomy plugin no longer finds the entry, and no rule with the test key is tried', null === $sma_api->find_entry( SMA_TEST_ENTRY ) && ( ! is_array( $sma_doc ) || array() === $sma_with() ) );
sma_check( 'Every other entry, word and rule version of the dictionary is still there (' . implode( ', ', $sma_others_before ) . ')', $sma_others_before === $sma_others(), wp_json_encode( $sma_others_before ) . ' / ' . wp_json_encode( $sma_others() ) );

echo "\nLeft in the Taxonomy plugin's own data: " . ( 0 === $sma_now['entry_id'] ? 'nothing' : 'the test entry ' . SMA_TEST_ENTRY . ' (' . $sma_removed['kept'] . ')' ) . ".\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
