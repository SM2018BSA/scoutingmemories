<?php
/**
 * One real "Create the draft collections", through the Discovery plugin's API (shared
 * contract 6.2, version 1.3.0): a small throwaway tree, parents first, beside whatever is
 * approved, sent and published on the site.
 *
 * Run (from the site's folder), with Scouting Memories Discovery switched on and following
 * contract 1.3.0:
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/discovery-tree-handoff.php
 *
 * WHAT IT MAKES. Three hand-written lines of its own, each named "SMA test: ...":
 *   under "Lodge Memories":   a list of memories by two conditions, and under THAT a second
 *                             list of memories (so a child follows a parent made in the same press);
 *   under "Council Memories": a list of memories by two conditions.
 * It approves the three and presses "Create the draft collections" (the same code the button
 * calls). Scouting Memories Discovery makes three DRAFT collections. Visitors do not see a
 * draft and nothing is published. No line among them needs a new subject, so nothing is
 * proposed to the historical dictionary.
 *
 * WHAT IT LEAVES ALONE. Every decision, every hand-written line and every collection that was
 * there before: it changes none of them, and the press makes nothing for a line that has its
 * collection already. The test checks that at its end.
 *
 * WHAT IT LEAVES BEHIND: nothing. It removes exactly the drafts it made (each must be a
 * collection, a draft, named "SMA test: ..." and newer than every post that existed when the
 * test began), its three lines and their three decisions. It works only on a test site on
 * this PC (an address ending in ".ddev.site").
 */

use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'SMA_VERSION' ) ) {
	echo "Scouting Memories Analysis is switched off. Switch it on first.\n";
	exit( 1 );
}
if ( '.ddev.site' !== substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), -10 ) ) {
	echo "This test makes and removes draft collections. It runs only on a test site on this PC.\n";
	exit( 1 );
}

$GLOBALS['sma_checks'] = 0;
$GLOBALS['sma_failed'] = array();

function sma_check( string $what, bool $is, string $detail = '' ): void {
	++$GLOBALS['sma_checks'];
	echo ( $is ? '  ok      ' : '  FAILED  ' ) . $what . ( ! $is && '' !== $detail ? "\n          " . $detail : '' ) . "\n";
	if ( ! $is ) {
		$GLOBALS['sma_failed'][] = $what;
	}
}

/** Everything that was there before, in one value: the decisions, the hand-written lines and the collections. */
function sma_tree_handoff_state(): string {
	global $wpdb;
	return md5(
		(string) wp_json_encode(
			array(
				$wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'decisions' ) . ' ORDER BY type, subject_key', ARRAY_A ),
				$wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'manual' ), ARRAY_A ),
				$wpdb->get_results( "SELECT ID, post_status, post_title, post_parent, post_modified FROM {$wpdb->posts} WHERE post_type = 'sm_collection' ORDER BY ID", ARRAY_A ),
			)
		)
	);
}

global $wpdb;
$sma_services = new Services();
$sma_runs     = new RunRepository();
$sma_run      = $sma_runs->latest_with_status( RunRepository::COMPLETED );
$sma_api      = $sma_services->discovery_api();
if ( ! $sma_run || $sma_runs->latest_with_status( RunRepository::RUNNING ) ) {
	echo "A finished scan is needed, and no scan may wait part-way. Run a scan first.\n";
	exit( 1 );
}
if ( $sma_services->draft_tree()->why_unavailable() ) {
	echo 'Not run: ' . $sma_services->draft_tree()->why_unavailable()['errors'][0]['message'] . "\n";
	exit( 1 );
}
$sma_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );

$sma_run_id = (int) $sma_run['id'];
$sma_newest = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
$sma_before = sma_tree_handoff_state();
$sma_view   = $sma_services->hierarchy_view();
$sma_decide = $sma_services->hierarchy_decisions();
$sma_manual = $sma_services->manual_recommendations();
$sma_store  = $sma_services->hierarchy_store();
$sma_own    = array(); // Name in this test => line key.
$sma_made   = array(); // Line key => what the press answered.
$sma_removed = 0;
$sma_extra   = array(); // Numbers of the draft put in the bin and of the one made anew.

// The two lines of the scan the test's lines sit under.
$sma_parents = array(
	'lodge'   => 'lodge-memories',
	'council' => 'council-memories',
);

try {
	echo 'Scouting Memories Discovery follows contract ' . $sma_api->reported_version() . "\n";
	$sma_already = (int) $sma_view->tree()['counts']['to_draft'];
	if ( $sma_already > 0 ) {
		echo "Not run: {$sma_already} approved lines of the site wait for a draft collection, and the press would make those too. Press \"Create the draft collections\" for them first, or take those approvals back.\n";
		exit( 1 );
	}
	$sma_lodge  = $sma_services->coverage()->page( $sma_run_id, 'lodge', '', 1, 0 )['rows'][0];
	$sma_wanted = array(
		'first'  => array(
			'title'        => 'SMA test: lodge photographs',
			'parent_key'   => $sma_parents['lodge'],
			'presentation' => 'content_listing',
			'lists'        => 'terms',
			'inherit'      => false,
			'conditions'   => array(
				array( 'taxonomy' => 'lodge', 'slug' => '*', 'has' => true ),
				array( 'taxonomy' => 'category', 'slug' => 'photographs', 'has' => true ),
			),
		),
		'second' => array(
			'title'        => 'SMA test: photographs of the largest lodge',
			'parent_key'   => '', // Filled in below: the first line of this test.
			'presentation' => 'content_listing',
			'lists'        => 'terms',
			'inherit'      => true,
			'conditions'   => array(
				array( 'taxonomy' => 'lodge', 'slug' => (string) $sma_lodge['slugs'][0], 'has' => true ),
				array( 'taxonomy' => 'category', 'slug' => 'photographs', 'has' => true ),
			),
		),
		'third'  => array(
			'title'        => 'SMA test: council memorabilia',
			'parent_key'   => $sma_parents['council'],
			'presentation' => 'content_listing',
			'lists'        => 'terms',
			'inherit'      => false,
			'conditions'   => array(
				array( 'taxonomy' => 'council', 'slug' => '*', 'has' => true ),
				array( 'taxonomy' => 'category', 'slug' => 'memorabilia', 'has' => true ),
			),
		),
	);
	$sma_ready = true;
	foreach ( $sma_wanted as $sma_name => $sma_input ) {
		if ( 'second' === $sma_name ) {
			$sma_input['parent_key'] = (string) ( $sma_own['first'] ?? '' );
		}
		$sma_added            = $sma_manual->add( $sma_input, get_current_user_id() );
		$sma_own[ $sma_name ] = (string) ( $sma_added['key'] ?? '' );
		$sma_line             = '' !== $sma_own[ $sma_name ] ? $sma_view->detail( $sma_own[ $sma_name ] ) : null;
		$sma_ready            = $sma_ready && $sma_line && 'recommended' === $sma_line['verdict'] && (bool) $sma_decide->decide( $sma_own[ $sma_name ], 'approved', get_current_user_id() )['ok'];
		if ( ! $sma_ready ) {
			echo '          ' . $sma_name . ': ' . wp_json_encode( array( $sma_added['errors'] ?? null, $sma_line['verdict'] ?? null, $sma_line['reasons'] ?? null ) ) . "\n";
			break;
		}
	}
	sma_check( 'Three hand-written lines of this test are recommended and approved', $sma_ready && 3 === count( array_filter( $sma_own ) ) );

	$sma_tree  = array_column( $sma_view->tree()['lines'], null, 'key' );
	$sma_above = array(); // Parent line key => the number of its collection.
	foreach ( $sma_parents as $sma_parent ) {
		$sma_ref                  = (string) ( $sma_store->line( $sma_run_id, $sma_parent )['sent_ref'] ?? '' );
		$sma_above[ $sma_parent ] = str_starts_with( $sma_ref, 'collection:' ) ? (int) substr( $sma_ref, 11 ) : (int) ( $sma_tree[ $sma_parent ]['exists_as']['collection_id'] ?? 0 );
	}
	sma_check( 'Both lines above them have a collection already (' . implode( ', ', $sma_above ) . '), so the drafts have a place', ! in_array( 0, $sma_above, true ) );
	$sma_waiting = (int) $sma_view->tree()['counts']['to_draft'];

	$sma_answer = in_array( 0, $sma_above, true ) || 3 !== $sma_waiting ? array( 'message' => 'Not pressed: the press would not make exactly this test\'s three drafts.' ) : $sma_services->draft_tree()->create();
	foreach ( (array) ( $sma_answer['made'] ?? array() ) as $sma_one ) {
		$sma_made[ $sma_one['key'] ] = $sma_one;
	}
	echo '  said    ' . ( $sma_answer['message'] ?? wp_json_encode( $sma_answer ) ) . "\n";
	$sma_mine = array_values( array_filter( $sma_own ) );
	sma_check( 'The press makes a draft for each of the three, and for nothing else (' . $sma_waiting . ' approved lines waited): none is refused, none waits', true === ( $sma_answer['ok'] ?? false ) && 3 === $sma_waiting && array() === array_diff( array_keys( $sma_made ), $sma_mine ) && 3 === count( $sma_made ) && array() === ( $sma_answer['refused'] ?? null ) && array() === ( $sma_answer['waiting'] ?? null ), wp_json_encode( array( array_keys( $sma_made ), $sma_answer['refused'] ?? null, $sma_answer['waiting'] ?? null ) ) );
	$sma_whole = 3 === count( $sma_made ) && ! array_diff( $sma_mine, array_keys( $sma_made ) );
	$sma_order = array_flip( array_keys( $sma_made ) );
	sma_check( 'Parents first: the second line was sent after the first, with the number of the first line\'s draft', $sma_whole && $sma_order[ $sma_own['first'] ] < $sma_order[ $sma_own['second'] ] && $sma_made[ $sma_own['second'] ]['parent_id'] === $sma_made[ $sma_own['first'] ]['collection_id'] );
	sma_check( 'The two others were sent with the numbers of the collections above them', $sma_whole && $sma_above[ $sma_parents['lodge'] ] === $sma_made[ $sma_own['first'] ]['parent_id'] && $sma_above[ $sma_parents['council'] ] === $sma_made[ $sma_own['third'] ]['parent_id'], wp_json_encode( array( $sma_above, array_column( $sma_made, 'parent_id', 'key' ) ) ) );
	$sma_ok    = $sma_whole;
	$sma_shown = array();
	foreach ( $sma_made as $sma_key => $sma_one ) {
		$sma_post    = get_post( (int) $sma_one['collection_id'] );
		$sma_ok      = $sma_ok && $sma_post instanceof WP_Post && 'sm_collection' === $sma_post->post_type && 'draft' === $sma_post->post_status && $sma_post->ID > $sma_newest && $sma_tree[ $sma_key ]['title'] === $sma_post->post_title && '' === (string) $sma_post->post_excerpt && '' !== $sma_one['edit_url'] && '' === $sma_one['left_out'];
		$sma_shown[] = $sma_post instanceof WP_Post ? $sma_post->ID . ' "' . $sma_post->post_title . '" ' . $sma_post->post_status : 'no post ' . $sma_one['collection_id'];
	}
	sma_check( 'Each answer names a real collection that is a draft with the line\'s title, no card text, an address to edit it, and no term left out: ' . implode( '; ', $sma_shown ), $sma_ok, wp_json_encode( $sma_made ) );
	// What Discovery kept: its own list of collections names each draft under its parent, with its conditions.
	$sma_listed = array();
	foreach ( (array) apply_filters( 'sm_discovery_api', null )->collections( array( 'status' => 'any' ) ) as $sma_collection ) {
		$sma_listed[ (int) $sma_collection['collection_id'] ] = $sma_collection;
	}
	$sma_ok = $sma_whole;
	foreach ( $sma_made as $sma_one ) {
		$sma_kept = $sma_listed[ (int) $sma_one['collection_id'] ] ?? null;
		$sma_ok   = $sma_ok && $sma_kept && (int) $sma_kept['parent_collection_id'] === (int) $sma_one['parent_id'] && 'content_listing' === $sma_kept['presentation'] && 2 === count( (array) ( $sma_kept['source']['conditions'] ?? array() ) );
	}
	sma_check( 'Discovery kept each draft under its parent, as a list of memories with its two conditions', $sma_ok, wp_json_encode( array_intersect_key( $sma_listed, array_flip( array_column( $sma_made, 'collection_id' ) ) ) ) );
	sma_check( 'The three lines are "Sent on" here with the numbers of their drafts', $sma_whole && ! array_filter( $sma_mine, static fn( string $key ): bool => 'sent' !== $sma_store->line( $sma_run_id, $key )['status'] || 'collection:' . $sma_made[ $key ]['collection_id'] !== $sma_store->line( $sma_run_id, $key )['sent_ref'] ) );
	$sma_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sm_collection'" );
	sma_check( 'Pressed again, nothing more is made', $sma_whole && false === $sma_services->draft_tree()->create()['ok'] && $sma_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sm_collection'" ) );

	echo "What each collection is today, asked of Discovery when the tab is shown\n";
	$sma_services->collections()->forget();
	$sma_words = (string) $sma_view->tree()['made_words'];
	sma_check( 'The count line counts the three as drafts beside what is published: ' . $sma_words, $sma_whole && 1 === preg_match( '/^[\d,]+ collections made: (?:[\d,]+ published, )?3 still drafts\.$/', $sma_words ) );
	$sma_third = $sma_whole ? $sma_view->detail( $sma_own['third'] ) : array();
	sma_check( 'A line says "Draft, not published yet", with a link to the draft, and is not offered again', $sma_whole && 'draft' === $sma_third['collection_state'] && 'Draft, not published yet' === $sma_third['collection_label'] && 'Its collection (number ' . $sma_made[ $sma_own['third'] ]['collection_id'] . ') is a draft: visitors do not see it until a person publishes it.' === $sma_third['collection_words'] && '' !== $sma_third['collection_url'] && false === $sma_third['may_make_again'], wp_json_encode( array_intersect_key( $sma_third, array_flip( array( 'collection_state', 'collection_label', 'collection_words', 'may_make_again' ) ) ) ) );
	$sma_refused = $sma_whole ? $sma_decide->make_again( $sma_own['third'], get_current_user_id() ) : array();
	sma_check( 'While its draft is there, "Make its collection again" is refused: ' . ( $sma_refused['errors'][0]['message'] ?? '' ), $sma_whole && false === $sma_refused['ok'] );
	// A person puts the draft in the bin, in Scouting Memories Discovery.
	$sma_binned = $sma_whole ? (int) $sma_made[ $sma_own['third'] ]['collection_id'] : 0;
	if ( $sma_binned > $sma_newest ) {
		wp_trash_post( $sma_binned );
		$sma_extra[] = $sma_binned;
	}
	$sma_services->collections()->forget();
	$sma_third = $sma_whole ? $sma_view->detail( $sma_own['third'] ) : array();
	$sma_words = (string) $sma_view->tree()['made_words'];
	sma_check( 'Its draft is put in the bin: the line says "Its collection was removed", has no link, and can be made again; the count line: ' . $sma_words, $sma_whole && 'gone' === $sma_third['collection_state'] && 'Its collection was removed' === $sma_third['collection_label'] && '' === $sma_third['collection_url'] && true === $sma_third['may_make_again'] && false !== strpos( $sma_words, '2 still drafts, 1 removed since.' ), wp_json_encode( array_intersect_key( $sma_third, array_flip( array( 'collection_state', 'collection_label', 'collection_words', 'may_make_again' ) ) ) ) );
	$sma_again = $sma_whole ? $sma_decide->make_again( $sma_own['third'], get_current_user_id() ) : array();
	$sma_services->collections()->forget();
	sma_check( '"Make its collection again": the line is approved again, has no collection, and one line waits for a draft', $sma_whole && true === $sma_again['ok'] && 'approved' === $sma_store->line( $sma_run_id, $sma_own['third'] )['status'] && '' === $sma_store->line( $sma_run_id, $sma_own['third'] )['sent_ref'] && 1 === (int) $sma_view->tree()['counts']['to_draft'] );
	$sma_second = $sma_whole && 1 === (int) $sma_view->tree()['counts']['to_draft'] ? $sma_services->draft_tree()->create() : array();
	$sma_anew   = (int) ( $sma_second['made'][0]['collection_id'] ?? 0 );
	if ( $sma_anew > $sma_newest ) {
		$sma_extra[] = $sma_anew;
	}
	$sma_services->collections()->forget();
	sma_check( 'The press makes one new draft for it, with a new number (' . $sma_anew . '), and the line says "Draft, not published yet" again', $sma_whole && 1 === count( (array) ( $sma_second['made'] ?? array() ) ) && $sma_anew > $sma_binned && 'draft' === $sma_view->detail( $sma_own['third'] )['collection_state'] && $sma_anew === (int) $sma_view->detail( $sma_own['third'] )['collection_id'] );
} finally {
	// Remove exactly the drafts this run made, children before parents; then its lines and their decisions.
	foreach ( array_merge( array_map( static fn( int $id ): array => array( 'collection_id' => $id ), array_reverse( $sma_extra ) ), array_reverse( $sma_made ) ) as $sma_one ) {
		$sma_post = get_post( (int) $sma_one['collection_id'] );
		if ( $sma_post instanceof WP_Post && 'sm_collection' === $sma_post->post_type && in_array( $sma_post->post_status, array( 'draft', 'trash' ), true ) && $sma_post->ID > $sma_newest && 0 === strpos( $sma_post->post_title, 'SMA test: ' ) && wp_delete_post( $sma_post->ID, true ) ) {
			++$sma_removed;
		}
	}
	foreach ( array_reverse( array_filter( $sma_own ) ) as $sma_key ) {
		$sma_line = $sma_store->line( $sma_run_id, $sma_key );
		if ( $sma_line ) {
			$wpdb->delete(
				Schema::table( 'decisions' ),
				array(
					'type'        => 'hierarchy',
					'subject_key' => (string) $sma_line['subject_key'],
				)
			);
		}
		// Its own line, written by this run: taken out of this plugin's table of hand-written lines.
		// ("Remove my recommendation" refuses a line that was sent on, and this one was.)
		$wpdb->delete( Schema::table( 'manual' ), array( 'tree_key' => $sma_key ) );
	}
	( new Services() )->manual_recommendations()->rebuild();
	wp_set_current_user( 0 );
}

echo "After the test\n";
$sma_all = array_unique( array_merge( array_map( 'intval', array_column( $sma_made, 'collection_id' ) ), $sma_extra ) );
sma_check( 'Every draft this test made is removed again (' . $sma_removed . '), the one in the bin too', count( $sma_all ) === $sma_removed && ! array_filter( $sma_all, static fn( int $id ): bool => null !== get_post( $id ) ) );
sma_check( 'Every decision, every hand-written line and every collection that was there before is as it was', sma_tree_handoff_state() === $sma_before );

echo "\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
