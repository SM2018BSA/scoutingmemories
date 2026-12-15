<?php
/**
 * One real "Create draft discovery collection", through the Discovery plugin's API (shared
 * contract 6.2, roadmap step D7).
 *
 * Run (from the site's folder), with Scouting Memories Discovery switched on:
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/discovery-handoff.php
 *
 * WHAT IT MAKES, in the Discovery plugin's own data (made by that plugin, through its own
 * API, as the shared contract allows):
 *   one DRAFT collection   title "SMA test: Jamboree"
 * It is plainly this plugin's test data. It is a draft: visitors do not see it, and nothing
 * is published. No term is made and no memory is touched.
 *
 * The card text of the draft must be the sentence written for a visitor ("See what has been
 * saved about SMA test: Jamboree."), stored as plain text, and never the finding the
 * Laboratory shows as the reason (contract 5.6, "description").
 *
 * The card's subject is a term the site may not have yet. The Discovery plugin then makes
 * the draft without it and says so (skipped_terms, contract 6.2 of version 1.2.0); the test
 * checks that this plugin hands that on, with the words the Laboratory shows.
 *
 * WHAT IT LEAVES BEHIND: nothing. At its end the test removes the draft again (and one an
 * earlier run may have left), the way WordPress removes any post, and checks that no
 * collection with that title is left. See tests/leftovers.php.
 *
 * Everything else about cards is tried with a stand-in, in tests/laboratory.php.
 */

use ScoutingMemories\Analysis\Domain\Recommendation\LeftOutTerms;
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

const SMA_TEST_TITLE = 'SMA test: Jamboree';

global $wpdb;
$sma_services  = new Services();
$sma_discovery = $sma_services->discovery_api();
if ( ! $sma_discovery->offers( 'create_draft_collection' ) ) {
	echo 'Scouting Memories Discovery does not answer: ' . ( $sma_discovery->why_unavailable( 'create_draft_collection' )['errors'][0]['message'] ?? 'it does not offer create_draft_collection.' ) . " Nothing was tried.\n";
	exit( 1 );
}
$sma_run = $sma_services->runs()->latest_with_status( RunRepository::COMPLETED );
$sma_all = $sma_run ? array_column( $sma_services->recommendations()->of_candidates( (int) $sma_run['id'], array( 'jamboree' ) )['jamboree'] ?? array(), null, 'type' ) : array();
if ( ! isset( $sma_all['discovery_card'] ) ) {
	echo "The newest finished scan has no candidate \"Jamboree\" to model the test on. Run a scan first.\n";
	exit( 1 );
}

/** The drafts with the test's title: their post numbers. */
$sma_drafts = static fn(): array => array_map(
	'intval',
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	(array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'sm_collection' AND post_title = %s AND post_status NOT IN ('trash','auto-draft') ORDER BY ID", SMA_TEST_TITLE ) )
);

// What already existed must be the same afterwards: terms, their links, memories and the
// published collections. (Posts are counted without collections: the draft is a new one.)
$sma_existing = static fn(): array => array(
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy}" ),
	(int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships}" ),
	(string) $wpdb->get_var( "SELECT CONCAT(COUNT(*),'/',MAX(post_modified_gmt)) FROM {$wpdb->posts} WHERE post_type = 'post'" ),
	(string) $wpdb->get_var( "SELECT CONCAT(COUNT(*),'/',SUM(CRC32(CONCAT_WS('|',ID,post_title,post_modified_gmt)))) FROM {$wpdb->posts} WHERE post_type = 'sm_collection' AND post_status = 'publish'" ),
);
$sma_before = $sma_existing();
$sma_mine   = array( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'sma_decisions' ), (string) $wpdb->get_var( 'SELECT CONCAT(COUNT(*),\'/\',SUM(status = \'new\')) FROM ' . $wpdb->prefix . 'sma_recommendations' ) );

// The real "Jamboree" card of the newest scan, renamed so that what is sent is plainly test
// data. It is not a row of this plugin (number 0), so nothing of the real candidate is
// marked as decided or sent.
$sma_card                                         = $sma_all['discovery_card'];
$sma_card['recommendation_id']                    = 0;
$sma_card['subject_key']                          = 'sma-test-jamboree';
$sma_card['title']                                = SMA_TEST_TITLE;
$sma_card['status']                               = 'approved';
$sma_card['sent_ref']                             = '';
$sma_card['proposal']['title']                    = SMA_TEST_TITLE;
// What an older scan kept as the description: the finding. It must not reach the draft.
$sma_card['proposal']['description']              = '9 public memories name "Jamboree" in the title or the Subject field. 75 more repeat it in their description or PDF text.';
$sma_card['proposal']['parent_collection_id']     = 0;
$sma_card['proposal']['parent_recommendation_id'] = 0;

$sma_api     = apply_filters( 'sm_discovery_api', null );
$sma_earlier = $sma_drafts();
$sma_sender  = $sma_services->sender();
echo 'Before: ' . ( $sma_earlier ? 'the test draft is there already (collection ' . implode( ', ', $sma_earlier ) . ', from an earlier run of this test)' : 'no test draft yet' ) . ".\n";

echo "The card that is sent\n";
$sma_proposal = (array) $sma_card['proposal'];
$sma_wanted   = array( 'schema', 'title', 'description', 'placement', 'parent_collection_id', 'parent_recommendation_id', 'collection_type', 'source', 'show_categories', 'expected_public_count' );
$sma_has      = array_keys( $sma_proposal );
sort( $sma_wanted );
sort( $sma_has );
sma_check( 'It has exactly the entries of contract 5.6', $sma_wanted === $sma_has && 'sm-hds/collection-recommendation/1' === $sma_proposal['schema'], wp_json_encode( $sma_has ) );

echo "Signed out\n";
wp_set_current_user( 0 );
if ( ! $sma_earlier ) {
	$sma_answer = $sma_sender->send( $sma_card );
	sma_check( 'The Discovery plugin refuses a person who may not edit collections ("not_allowed"), and nothing is made', false === $sma_answer['ok'] && 'not_allowed' === ( $sma_answer['errors'][0]['code'] ?? '' ) && array() === $sma_drafts(), wp_json_encode( $sma_answer ) );
}

echo "As an administrator\n";
$sma_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );

$sma_not_approved           = $sma_card;
$sma_not_approved['status'] = 'new';
$sma_answer                 = $sma_sender->send( $sma_not_approved );
sma_check( 'A card that is not approved is not sent: "Approve it first"', false === $sma_answer['ok'] && 'conflict' === ( $sma_answer['errors'][0]['code'] ?? '' ) && $sma_earlier === $sma_drafts(), wp_json_encode( $sma_answer ) );

// Asked again: had the signed-out try made a draft after all, no second one is made.
$sma_earlier = $sma_drafts();
if ( ! $sma_earlier ) {
	$sma_answer = $sma_sender->send( $sma_card );
	$sma_made   = (int) substr( (string) ( $sma_answer['reference'] ?? '' ), 11 );
	sma_check( 'Sending the approved card works: the answer names the collection and where to edit it', true === $sma_answer['ok'] && str_starts_with( (string) ( $sma_answer['reference'] ?? '' ), 'collection:' ) && $sma_made > 0 && '' !== ( $sma_answer['edit_url'] ?? '' ), wp_json_encode( $sma_answer ) );
	sma_check( 'Exactly one collection was made', array( $sma_made ) === $sma_drafts(), wp_json_encode( $sma_drafts() ) );
	// The subjects of the card the site does not have: those the draft must be made without.
	$sma_missing = array();
	foreach ( (array) $sma_card['proposal']['source']['terms'] as $sma_term ) {
		if ( ! get_term_by( 'slug', (string) $sma_term['slug'], (string) $sma_term['taxonomy'] ) ) {
			$sma_missing[] = array(
				'taxonomy' => (string) $sma_term['taxonomy'],
				'slug'     => (string) $sma_term['slug'],
			);
		}
	}
	$sma_words = LeftOutTerms::in_words( $sma_missing );
	sma_check( 'The answer names the subjects the draft was made without, exactly those the site does not have (' . ( $sma_missing ? LeftOutTerms::to_note( $sma_missing ) : 'none' ) . ')', $sma_missing === ( $sma_answer['skipped_terms'] ?? null ) && ( array() === $sma_missing ) === ( '' === $sma_words ), wp_json_encode( $sma_answer['skipped_terms'] ?? null ) );
	echo '          the Laboratory would say: ' . ( '' !== $sma_words ? $sma_words : '(nothing still to do)' ) . "\n";
} else {
	$sma_made = $sma_earlier[0];
	sma_check( 'No second draft is made: the one of the earlier run is used', $sma_earlier === $sma_drafts() );
}

$sma_answer = $sma_sender->send( $sma_card );
sma_check( 'Sent a second time, the Discovery plugin says "there already" and this plugin remembers that collection: no second one is made', true === $sma_answer['ok'] && ! empty( $sma_answer['already_there'] ) && 'collection:' . $sma_made === ( $sma_answer['reference'] ?? '' ) && '' !== ( $sma_answer['edit_url'] ?? '' ) && array( $sma_made ) === $sma_drafts(), wp_json_encode( $sma_answer ) . ' drafts ' . wp_json_encode( $sma_drafts() ) );

$sma_post = get_post( $sma_made );
sma_check( 'It is a DRAFT collection with the title that was sent (collection ' . $sma_made . ')', $sma_post instanceof WP_Post && 'sm_collection' === $sma_post->post_type && 'draft' === $sma_post->post_status && SMA_TEST_TITLE === $sma_post->post_title, $sma_post instanceof WP_Post ? $sma_post->post_type . ' / ' . $sma_post->post_status . ' / ' . $sma_post->post_title : 'no such post' );
$sma_card_text = $sma_post instanceof WP_Post ? (string) $sma_post->post_excerpt : '';
sma_check( 'The draft has no card text: a historian writes it', '' === $sma_card_text, $sma_card_text );
sma_check( 'The finding is not in the card text', false === strpos( $sma_card_text, 'public memories' ) && false === strpos( $sma_card_text, 'Subject field' ) && false === strpos( $sma_card_text, 'PDF text' ), $sma_card_text );
$sma_published = array_map( 'intval', array_column( (array) $sma_api->collections( array( 'status' => 'publish' ) ), 'collection_id' ) );
sma_check( 'It is not among the published collections, so visitors do not see it', ! in_array( $sma_made, $sma_published, true ) );
$sma_listed = $sma_api->public_count( (array) $sma_proposal['source'] );
sma_check( 'The Discovery plugin can count what the card would list today (a whole number)', is_int( $sma_listed ) && $sma_listed >= 0, wp_json_encode( $sma_listed ) );
echo '          listed today under the subject: ' . wp_json_encode( $sma_listed ) . '; expected once its memories are filed: ' . (int) $sma_proposal['expected_public_count'] . "\n";

echo "Nothing else changed\n";
wp_set_current_user( 0 );
sma_check( 'No term, no term link, no memory and no published collection was added or changed', $sma_before === $sma_existing(), wp_json_encode( $sma_before ) . ' / ' . wp_json_encode( $sma_existing() ) );
sma_check( 'Nothing of this plugin\'s own decisions or recommendations was marked', $sma_mine === array( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'sma_decisions' ), (string) $wpdb->get_var( 'SELECT CONCAT(COUNT(*),\'/\',SUM(status = \'new\')) FROM ' . $wpdb->prefix . 'sma_recommendations' ) ) );

echo "Tidying up\n";
$sma_removed = sma_remove_leftover_collections();
sma_check( 'The draft collection of this test is removed again (collection ' . implode( ', ', $sma_removed['removed'] ) . '): no collection with the test title is left', in_array( $sma_made, $sma_removed['removed'], true ) && array() === $sma_removed['kept'] && array() === sma_leftover_collections() && null === get_post( $sma_made ), wp_json_encode( $sma_removed ) . ' left ' . wp_json_encode( sma_leftover_collections() ) );
sma_check( 'After tidying up, terms, term links, memories and the published collections are still as before', $sma_before === $sma_existing(), wp_json_encode( $sma_before ) . ' / ' . wp_json_encode( $sma_existing() ) );

echo "\nLeft in the Discovery plugin's own data: " . ( sma_leftover_collections() ? 'collection ' . implode( ', ', array_keys( sma_leftover_collections() ) ) : 'nothing' ) . ".\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
