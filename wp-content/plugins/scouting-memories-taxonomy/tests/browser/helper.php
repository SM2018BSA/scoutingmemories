<?php
/**
 * What the click-through test (click-through.mjs) asks the test website outside the browser:
 * where the database stands, and the removal of the test data the clicks made. The clicks
 * themselves are all done in the browser.
 *
 * Commands (the first argument), each answers with one line of JSON:
 *   state            what stands in the way of the checks (an empty list: nothing), and counts
 *   mark             the highest numbers in use, taken before the form is sent
 *   sent E T M       what a form send made since the mark (its entry, term and mail numbers)
 *   collection       the number of one discovery collection that holds memories, or 0
 *   memories N       makes N draft memories named after the test's entry "under" (title and
 *                    Subject field), and one more whose words fit two subjects
 *   own              the test's memories, its filing batches, and approved results of others
 *                    that wait to be filed
 *   begin            notes the last job number and a fingerprint of everything on the site
 *                    that is not the test's own (kept when a run with --keep left its things)
 *   forget J         removes one dry run the test started (a job after the noted number)
 *   clean [M]        removes what the test made: its entries (keys beginning "smt-test-") with
 *                    their rules, results and subjects, its memories with their links and
 *                    batches, every job after the noted number, and what the plugin noted
 *                    about memory M (the one the form made, already removed). It says
 *                    whether the fingerprint is the one noted at "begin".
 *
 * The test works beside whatever the site holds and leaves that as it was.
 *
 * It refuses to run anywhere but on an address ending in .ddev.site.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/browser/helper.php state
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;

require dirname( __DIR__ ) . '/integration/state.php';
require dirname( __DIR__ ) . '/integration/fixture.php';

global $wpdb;
$p = $wpdb->prefix;
$s = Plugin::services();

if ( ! SmtTestState::is_test_site() ) {
	echo wp_json_encode( array( 'error' => 'This is for the local test website only.' ) ) . "\n";
	return;
}

$command = (string) ( $args[0] ?? '' );
$fixture = new SmtTestFixture();
$own     = static fn(): array => array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_smt_test_memory' ORDER BY post_id" ) );
const SMT_CLICK_UNDER = 'SMT test click child, please ignore';
const SMT_CLICK_NOTE  = 'smt_test_click_through';
$noted   = (array) get_option( SMT_CLICK_NOTE, array() );
$print   = static fn(): string => md5( (string) wp_json_encode( SmtTestFixture::picture() ) );
$highest = static fn(): array => array(
	'entry' => (int) $wpdb->get_var( "SELECT COALESCE( MAX(id), 0 ) FROM {$p}frm_items" ),
	'post'  => (int) $wpdb->get_var( "SELECT COALESCE( MAX(ID), 0 ) FROM {$wpdb->posts}" ),
	'term'  => (int) $wpdb->get_var( "SELECT COALESCE( MAX(term_taxonomy_id), 0 ) FROM {$wpdb->term_taxonomy}" ),
	'mail'  => count( (array) get_option( 'sm_forms_test_mail_log', array() ) ),
);

switch ( $command ) {
	case 'state':
		echo wp_json_encode(
			array(
				'problems' => SmtTestState::problems(),
				'entries'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries" ),
				'click'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries WHERE entry_key LIKE 'smt-test-click%'" ),
				'rules'    => count( $s->rules()->current() ),
				'jobs'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_jobs" ),
				'results'  => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results" ),
				'subjects' => (int) wp_count_terms( array( 'taxonomy' => 'sm_subject', 'hide_empty' => false ) ),
				'links'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'sm_subject'" ),
				'approved' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries WHERE status = 'approved'" ),
				'candidates' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries WHERE status = 'candidate'" ),
				'own_posts' => count( $own() ),
				'picture'  => $print(),
				'pdf_rows' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}scouting_pdf_ocr" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}scouting_pdf_ocr_docs" ),
			)
		) . "\n";
		break;

	case 'mark':
		echo wp_json_encode( $highest() ) . "\n";
		break;

	case 'sent':
		$mark  = array(
			'entry' => (int) ( $args[1] ?? PHP_INT_MAX ),
			'term'  => (int) ( $args[2] ?? PHP_INT_MAX ),
			'mail'  => (int) ( $args[3] ?? 0 ),
		);
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, item_key, post_id FROM {$p}frm_items WHERE id > %d ORDER BY id DESC LIMIT 1", (int) ( $mark['entry'] ?? PHP_INT_MAX ) ), ARRAY_A );
		$post  = $entry ? get_post( (int) $entry['post_id'] ) : null;
		echo wp_json_encode(
			array(
				'entry'    => (int) ( $entry['id'] ?? 0 ),
				'test'     => $entry && 0 === strpos( (string) $entry['item_key'], 'smtest-' ),
				'memory'   => (int) ( $entry['post_id'] ?? 0 ),
				'title'    => $post ? $post->post_title : '',
				'text'     => $post ? $post->post_content : '',
				'status'   => $post ? $post->post_status : '',
				'subjects' => $post ? array_values( (array) wp_get_object_terms( $post->ID, 'sm_subject', array( 'fields' => 'slugs' ) ) ) : array(),
				'terms'    => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id > %d AND taxonomy <> 'sm_subject'", (int) ( $mark['term'] ?? PHP_INT_MAX ) ) ) ),
				'mails'    => $highest()['mail'] - (int) ( $mark['mail'] ?? 0 ),
			)
		) . "\n";
		break;

	case 'collection':
		$found = 0;
		foreach ( get_posts( array( 'post_type' => 'sm_collection', 'post_status' => 'any', 'posts_per_page' => 40, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) ) as $collection_id ) {
			$held = apply_filters( 'sm_taxonomy_collection_post_ids', null, (int) $collection_id );
			if ( is_array( $held ) && $held ) {
				$found = (int) $collection_id;
				break;
			}
		}
		echo wp_json_encode( array( 'collection' => $found, 'answered' => has_filter( 'sm_taxonomy_collection_post_ids' ) ) ) . "\n";
		break;

	case 'memories':
		$made = array();
		for ( $number = 1; $number <= max( 1, min( 400, (int) ( $args[1] ?? 0 ) ) ); $number++ ) {
			$made[] = $fixture->memory( SMT_CLICK_UNDER . ' No ' . $number, array(), array( 'subject' => SMT_CLICK_UNDER ) );
		}
		$unclear = $fixture->memory( SMT_CLICK_UNDER . ' unclear', array(), array( 'subject' => SMT_CLICK_UNDER . ' unclear' ) );
		echo wp_json_encode( array( 'clear' => $made, 'unclear' => $unclear ) ) . "\n";
		break;

	case 'own':
		$posts = $own();
		$list  = $posts ? implode( ',', $posts ) : '0';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whole numbers read from the database just above.
		echo wp_json_encode(
			array(
				'posts'          => $posts,
				'batches'        => $wpdb->get_col( "SELECT batch_id FROM {$p}smt_assignment_log WHERE post_id IN ({$list}) GROUP BY batch_id ORDER BY MAX(id) DESC" ),
				'links'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'sm_subject' AND tr.object_id IN ({$list})" ),
				'others_to_file' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results r JOIN {$p}smt_jobs j ON j.id = r.job_id WHERE j.dry_run = 0 AND r.review_status = 'approved' AND r.batch_id = '' AND r.post_id NOT IN ({$list})" ),
			)
		) . "\n";
		// phpcs:enable
		break;

	case 'begin':
		if ( ! isset( $noted['since'] ) ) {
			$noted = array(
				'since'   => (int) $wpdb->get_var( "SELECT COALESCE( MAX(id), 0 ) FROM {$p}smt_jobs" ),
				'picture' => $print(),
			);
			update_option( SMT_CLICK_NOTE, $noted, false );
		}
		echo wp_json_encode( $noted ) . "\n";
		break;

	case 'forget':
		$job_id = (int) ( $args[1] ?? 0 );
		$since  = (int) ( $noted['since'] ?? PHP_INT_MAX );
		$job    = $job_id > $since ? $wpdb->get_row( $wpdb->prepare( "SELECT id, dry_run FROM {$p}smt_jobs WHERE id = %d", $job_id ), ARRAY_A ) : null;
		if ( $job && (int) $job['dry_run'] ) {
			$fixture->forget_job( $fixture->own_job( $job_id ) );
		}
		echo wp_json_encode( array( 'forgotten' => $job && (int) $job['dry_run'] ? $job_id : 0 ) ) . "\n";
		break;

	case 'clean':
		$since = (int) ( $noted['since'] ?? PHP_INT_MAX );
		$sent  = (int) ( $args[1] ?? 0 );
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$p}smt_jobs WHERE id > %d", $since ) ) as $job_id ) {
			$fixture->own_job( (int) $job_id );
		}
		$fixture->remove();
		// The memory the form made was removed by tests/forms/remove-sent.php; what this plugin
		// noted about it goes too. Never for a memory that is still there.
		if ( $sent > 0 && ! get_post( $sent ) ) {
			foreach ( array( 'smt_results', 'smt_documents', 'smt_assignment_log' ) as $table ) {
				$wpdb->delete( $p . $table, array( 'post_id' => $sent ) );
			}
		}
		delete_option( SMT_CLICK_NOTE );
		echo wp_json_encode(
			array(
				'as_found' => isset( $noted['picture'] ) && $print() === $noted['picture'],
				'left' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_entries WHERE entry_key LIKE 'smt-test-%'" ) + (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_rules WHERE rule_key LIKE 'smt-test-%'" ) + count( $own() ) + (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}smt_jobs WHERE id > %d", $since ) ),
			)
		) . "\n";
		break;

	default:
		echo wp_json_encode( array( 'error' => 'Say one of: state, mark, sent, collection, begin, memories, own, forget, clean.' ) ) . "\n";
}
