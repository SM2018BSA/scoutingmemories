<?php
/**
 * What the click-through test (tests/clicks.test.mjs) needs from inside WordPress.
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/clicks.php <command>
 *
 *   sweep ........ removes, for good, every collection the click-through made: the ones whose
 *                  title begins with "SMD Click", and the empty "auto-draft" records WordPress
 *                  makes for a test user (smtest_...) each time "Add Collection" is opened.
 *   facts ........ what the test should expect to see (it only reads): two public memories to
 *                  pick by hand, the category History and how many public memories it has,
 *                  and the numbers a list of lodges must show (tests/index-facts.php).
 *   draft ........ asks this plugin's API, as the test user smtest_admin, for a draft
 *                  collection of the kind "list of subjects" (the category History stands in
 *                  for the subject), as the Analysis plugin would.
 *   late ......... adds one draft collection, as somebody else would while a tree is open.
 *   state <id> ... one collection as it is saved (it only reads).
 *
 * It writes this plugin's own data only: collections (posts of the type sm_collection) and
 * their settings. It never creates, changes or files a term and never touches a memory.
 * Each command prints one line of JSON. For a test site only.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TransientCountStore;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

const SMD_CLICK_TITLE = 'SMD Click';

require_once __DIR__ . '/index-facts.php';

$smd_command = (string) ( $args[0] ?? '' );

if ( 'sweep' === $smd_command ) {
	global $wpdb;
	$smd_testers = get_users(
		array(
			'search'         => 'smtest_*',
			'search_columns' => array( 'user_login' ),
			'fields'         => 'ID',
		)
	);
	$smd_ids     = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_title LIKE %s",
			CollectionPostType::NAME,
			$wpdb->esc_like( SMD_CLICK_TITLE ) . '%'
		)
	);
	if ( $smd_testers ) {
		$smd_ids = array_merge(
			$smd_ids,
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'auto-draft' AND post_author IN (" . implode( ',', array_map( 'intval', $smd_testers ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
					CollectionPostType::NAME
				)
			)
		);
	}
	$smd_ids = array_unique( array_map( 'intval', $smd_ids ) );
	// Children first, so no collection is ever left pointing at a parent that is gone.
	rsort( $smd_ids );
	foreach ( $smd_ids as $smd_id ) {
		wp_delete_post( $smd_id, true );
		delete_transient( TransientCountStore::PREFIX . $smd_id );
	}
	echo wp_json_encode( array( 'removed' => count( $smd_ids ) ) );
	return;
}

if ( 'facts' === $smd_command ) {
	$smd_history = get_term_by( 'slug', 'history', 'category' );
	$smd_api     = apply_filters( 'sm_discovery_api', null );
	$smd_source  = array(
		'terms' => array(
			array(
				'taxonomy' => 'category',
				'slug'     => 'history',
			),
		),
	);
	// Two memories everyone may see, with titles of their own in plain letters (easy to type
	// into a search box), for "Memories picked by hand".
	$smd_picks = array();
	foreach ( get_posts(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'has_password' => false,
			'numberposts'  => 80,
			'orderby'      => 'ID',
			'order'        => 'ASC',
		)
	) as $smd_post ) {
		$smd_title = trim( (string) $smd_post->post_title );
		if ( preg_match( '/^[A-Za-z0-9 ]{13,}$/', $smd_title ) && ! metadata_exists( 'post', $smd_post->ID, '_members_access_role' ) && ! in_array( $smd_title, array_column( $smd_picks, 'title' ), true ) ) {
			$smd_picks[] = array(
				'id'    => (int) $smd_post->ID,
				'title' => $smd_title,
			);
		}
		if ( 2 === count( $smd_picks ) ) {
			break;
		}
	}
	// The first titles of History from A to Z, as "By title, A to Z" must list them.
	$smd_first = get_posts(
		array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'has_password' => false,
			'category'     => $smd_history ? (int) $smd_history->term_id : 0,
			'numberposts'  => 6,
			'orderby'      => 'title',
			'order'        => 'ASC',
		)
	);
	// The categories at the top level, and which of them have a memory everyone may see.
	$smd_tops = array();
	foreach ( get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'parent'     => 0,
		)
	) as $smd_term ) {
		$smd_tops[ $smd_term->name ] = is_object( $smd_api ) ? (int) $smd_api->public_count(
			array(
				'terms' => array(
					array(
						'taxonomy' => 'category',
						'slug'     => $smd_term->slug,
					),
				),
			)
		) : 0;
	}
	$smd_lodges = smd_test_index_facts( 'lodge' );
	echo wp_json_encode(
		array(
			'lodges'         => array(
				'total'  => $smd_lodges['total'],
				'with'   => $smd_lodges['with'],
				'states' => $smd_lodges['states'],
				'memories' => $smd_lodges['memories'],
			),
			'top_categories' => $smd_tops,
			'history'       => $smd_history ? (int) $smd_history->term_id : 0,
			'history_count' => is_object( $smd_api ) ? (int) $smd_api->public_count( $smd_source ) : 0,
			'categories'    => (int) wp_count_terms(
				array(
					'taxonomy'   => 'category',
					'hide_empty' => false,
					'parent'     => 0,
				)
			),
			'picks'         => $smd_picks,
			'first_titles'  => array_map( static fn( $post ) => trim( (string) $post->post_title ), $smd_first ),
		)
	);
	return;
}

if ( 'draft' === $smd_command ) {
	$smd_admin = get_user_by( 'login', 'smtest_admin' );
	if ( ! $smd_admin ) {
		WP_CLI::error( 'There is no user smtest_admin on this site.' );
	}
	wp_set_current_user( $smd_admin->ID );
	$smd_api = apply_filters( 'sm_discovery_api', null );
	echo wp_json_encode(
		$smd_api->create_draft_collection(
			array(
				'schema'                   => 'sm-hds/collection-recommendation/1',
				'title'                    => SMD_CLICK_TITLE . ' Recommended',
				// With entities, as a program might send it: the screen must show the characters.
				'description'              => 'Made by the click-through test: &quot;safe&quot; to delete &amp; nothing else.',
				'placement'                => 'nested',
				'parent_collection_id'     => 0,
				'parent_recommendation_id' => 0,
				'collection_type'          => CollectionType::TERM_DIRECTORY,
				'source'                   => array(
					'terms'       => array(
						array(
							'taxonomy' => 'category',
							'slug'     => 'history',
						),
					),
					'match'       => 'any',
					'entity_type' => '',
				),
				'show_categories'          => true,
				'expected_public_count'    => 0,
			)
		)
	);
	return;
}

if ( 'late' === $smd_command ) {
	$smd_id = wp_insert_post(
		array(
			'post_type'   => CollectionPostType::NAME,
			'post_title'  => SMD_CLICK_TITLE . ' Late',
			'post_status' => 'draft',
			'menu_order'  => 9990,
		)
	);
	echo wp_json_encode( array( 'id' => (int) $smd_id ) );
	return;
}

if ( 'state' === $smd_command ) {
	$smd_post = get_post( (int) ( $args[1] ?? 0 ) );
	if ( ! $smd_post instanceof WP_Post || CollectionPostType::NAME !== $smd_post->post_type ) {
		echo wp_json_encode( array( 'found' => false ) );
		return;
	}
	$smd_meta = array();
	foreach ( get_post_meta( $smd_post->ID ) as $smd_key => $smd_values ) {
		if ( 0 === strpos( $smd_key, 'smd_' ) ) {
			$smd_meta[ $smd_key ] = maybe_unserialize( $smd_values[0] );
		}
	}
	echo wp_json_encode(
		array(
			'found'   => true,
			'id'      => (int) $smd_post->ID,
			'status'  => $smd_post->post_status,
			'title'   => $smd_post->post_title,
			'slug'    => $smd_post->post_name,
			'excerpt' => $smd_post->post_excerpt,
			'content' => $smd_post->post_content,
			'parent'  => (int) $smd_post->post_parent,
			'order'   => (int) $smd_post->menu_order,
			'meta'    => $smd_meta,
		)
	);
	return;
}

WP_CLI::error( 'Say sweep, facts, draft, late or state <number>.' );
