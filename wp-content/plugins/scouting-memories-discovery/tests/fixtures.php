<?php
/**
 * Test collections for the tests in this folder: made before a test run, removed after it.
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/fixtures.php make
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/fixtures.php remove
 *
 * It writes this plugin's own data only: collections (posts of the type sm_collection) with
 * their settings, each marked with the meta key _smd_test_fixture so "remove" finds exactly
 * these and nothing else. It never creates, changes or files a term, and never touches a
 * memory. For a test site only.
 *
 * "make" prints one line of JSON that tells the tests what was made and what to expect:
 *
 *   term_list ... a published "list of terms" collection. It lists historical subjects
 *                 (sm_subject) when at least one subject already has a public memory filed
 *                 under it; otherwise it lists the site's categories, which are terms too and
 *                 walk the very same code path.
 *   group ....... a published group of cards with one published and one draft collection in it.
 *   subject_list  only when at least one historical subject exists: a published list of the
 *                 subjects at the top level, shown whether or not they have memories yet,
 *                 with what a visitor should see for each (its name, its public memories, the
 *                 subjects under it). Null when there is no subject at all.
 *   flat_list ... a published list of lodges with both of its settings switched off: one
 *                 long list of every lodge, as the lists were before they opened by state.
 *   lists ....... for the three starter lists (councils, lodges, camps), found by their
 *                 starter keys: the address, and the numbers its pages must show, counted
 *                 here straight from the index (tests/index-facts.php).
 *   council ..... a council that has a lodge and a camp with memories, and one that has none.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TransientCountStore;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Plugin;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

const SMD_TEST_MARK = '_smd_test_fixture';

require_once __DIR__ . '/index-facts.php';

/** Removes every test collection (and its revisions and remembered counts). */
function smd_test_remove(): int {
	$ids = get_posts(
		array(
			'post_type'        => CollectionPostType::NAME,
			'post_status'      => 'any,trash,auto-draft',
			'meta_key'         => SMD_TEST_MARK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'fields'           => 'ids',
			'numberposts'      => 200,
			'suppress_filters' => true,
		)
	);
	// Children first, so no collection is ever left pointing at a parent that is gone.
	rsort( $ids );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
		delete_transient( TransientCountStore::PREFIX . (int) $id );
	}
	return count( $ids );
}

/**
 * Makes one test collection.
 *
 * @param array<string,mixed> $meta
 */
function smd_test_collection( string $title, string $slug, string $status, int $parent, int $order, array $meta ): int {
	$id = wp_insert_post(
		array(
			'post_type'    => CollectionPostType::NAME,
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_excerpt' => 'Made by the tests. Safe to delete.',
			'post_status'  => $status,
			'post_parent'  => $parent,
			'menu_order'   => $order,
		)
	);
	if ( ! $id || is_wp_error( $id ) ) {
		WP_CLI::error( 'Could not make the test collection ' . $title );
	}
	update_post_meta( $id, SMD_TEST_MARK, '1' );
	foreach ( $meta as $key => $value ) {
		update_post_meta( $id, $key, $value );
	}
	return (int) $id;
}

/**
 * Where the list of terms looks: a subject that has subjects with public memories under it,
 * else the top of the subjects when any subject has a public memory, else the categories.
 *
 * @return array{taxonomy:string,term_id:int}
 */
function smd_test_term_source(): array {
	$subjects = Config::subject_taxonomy();
	if ( taxonomy_exists( $subjects ) ) {
		$filed = get_terms(
			array(
				'taxonomy'   => $subjects,
				'hide_empty' => true,
				'number'     => 200,
			)
		);
		$filed = is_array( $filed ) ? $filed : array();
		foreach ( $filed as $term ) {
			if ( $term->parent > 0 ) {
				return array(
					'taxonomy' => $subjects,
					'term_id'  => (int) $term->parent,
				);
			}
		}
		if ( $filed ) {
			return array(
				'taxonomy' => $subjects,
				'term_id'  => 0,
			);
		}
	}
	return array(
		'taxonomy' => 'category',
		'term_id'  => 0,
	);
}

$smd_command = (string) ( $args[0] ?? '' );

if ( 'remove' === $smd_command ) {
	echo wp_json_encode( array( 'removed' => smd_test_remove() ) );
	return;
}
if ( 'make' !== $smd_command ) {
	WP_CLI::error( 'Say "make" or "remove".' );
}

smd_test_remove();

$smd_source  = smd_test_term_source();
$smd_history = get_term_by( 'slug', 'history', 'category' );

$smd_list = smd_test_collection(
	'SMD Test Term List',
	'smd-test-term-list',
	'publish',
	0,
	900,
	array(
		CollectionMeta::TYPE        => CollectionType::TERM_DIRECTORY,
		CollectionMeta::PARENT_TERM => $smd_source['taxonomy'] . ':' . $smd_source['term_id'],
		CollectionMeta::HOME_GROUP  => CollectionDefinition::HOME_PRIMARY,
	)
);

$smd_group = smd_test_collection( 'SMD Test Group', 'smd-test-group', 'publish', 0, 901, array( CollectionMeta::TYPE => CollectionType::NAVIGATION ) );

$smd_inside = smd_test_collection(
	'SMD Test History',
	'smd-test-history',
	'publish',
	$smd_group,
	0,
	array(
		CollectionMeta::TYPE         => CollectionType::TAXONOMY,
		CollectionMeta::SOURCE_TERMS => $smd_history instanceof WP_Term ? array( 'category:' . $smd_history->term_id ) : array(),
		CollectionMeta::HOME_GROUP   => CollectionDefinition::HOME_SECONDARY,
	)
);

// A second published card in the group: a group with ONE card is passed over (its visitor is
// sent straight on to that card), and this group must stay a page of its own.
$smd_photos   = get_term_by( 'slug', 'photographs', 'category' );
$smd_inside_2 = smd_test_collection(
	'SMD Test Photographs',
	'smd-test-photographs',
	'publish',
	$smd_group,
	2,
	array(
		CollectionMeta::TYPE         => CollectionType::TAXONOMY,
		CollectionMeta::SOURCE_TERMS => $smd_photos instanceof WP_Term ? array( 'category:' . $smd_photos->term_id ) : array(),
	)
);

$smd_draft = smd_test_collection( 'SMD Test Draft', 'smd-test-draft', 'draft', $smd_group, 1, array( CollectionMeta::TYPE => CollectionType::NAVIGATION ) );

// The real subjects, when there are any: listed even while none has a public memory.
$smd_subject_list = null;
$smd_subjects     = Config::subject_taxonomy();
$smd_top          = taxonomy_exists( $smd_subjects ) ? get_terms(
	array(
		'taxonomy'   => $smd_subjects,
		'hide_empty' => false,
		'parent'     => 0,
		'number'     => 50,
	)
) : array();
if ( is_array( $smd_top ) && $smd_top ) {
	$smd_subject_list_id = smd_test_collection(
		'SMD Test Subject List',
		'smd-test-subject-list',
		'publish',
		0,
		902,
		array(
			CollectionMeta::TYPE             => CollectionType::TERM_DIRECTORY,
			CollectionMeta::PARENT_TERM      => $smd_subjects . ':0',
			CollectionMeta::HIDE_EMPTY_TERMS => '0',
		)
	);
	$smd_shown           = array();
	foreach ( $smd_top as $smd_term ) {
		// Counted here on its own, straight from WordPress: published memories under the subject or under a subject inside it.
		$smd_public = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => $smd_subjects,
						'terms'    => array( (int) $smd_term->term_id ),
					),
				),
			)
		);
		$smd_under  = get_terms(
			array(
				'taxonomy'   => $smd_subjects,
				'hide_empty' => false,
				'parent'     => (int) $smd_term->term_id,
				'fields'     => 'names',
				'number'     => 50,
			)
		);
		$smd_shown[] = array(
			'name'   => $smd_term->name,
			'slug'   => $smd_term->slug,
			'public' => (int) $smd_public->found_posts,
			'under'  => is_array( $smd_under ) ? array_values( $smd_under ) : array(),
		);
	}
	$smd_subject_list = array(
		'id'       => $smd_subject_list_id,
		'subjects' => $smd_shown,
	);
}

// A group of cards that holds the test lists of names.
$smd_lists_parent = smd_test_collection( 'SMD Test Lists', 'smd-test-lists', 'publish', 0, 903, array( CollectionMeta::TYPE => CollectionType::NAVIGATION ) );

// One long A to Z list of every lodge, placed under that group: "open by state" and "leave out the ones with no memories" both off.
$smd_flat = smd_test_collection(
	'SMD Test Lodges',
	'smd-test-lodges',
	'publish',
	// Under a parent: a card on the Explore page can never be an A to Z list.
	$smd_lists_parent,
	1,
	array(
		CollectionMeta::TYPE                  => CollectionType::ENTITY_DIRECTORY,
		CollectionMeta::ENTITY_TYPE           => 'lodge',
		CollectionMeta::LIST_BY_STATE         => '0',
		CollectionMeta::HIDE_WITHOUT_MEMORIES => '0',
	)
);

// One collection for each of the other ways of showing (contract 5.8), under the same group.
$smd_modes = array(
	// Camps in groups by decade.
	'grouped_period' => smd_test_collection(
		'SMD Test Camps by Decade',
		'smd-test-camps-by-decade',
		'publish',
		$smd_lists_parent,
		2,
		array(
			CollectionMeta::PRESENTATION => Presentation::GROUPED_DIRECTORY,
			CollectionMeta::SOURCE => 'camp',
			CollectionMeta::GROUP_BY => CollectionDefinition::GROUP_PERIOD,
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	// Councils in two groups: active today, no longer active.
	'grouped_active' => smd_test_collection(
		'SMD Test Councils Active or Not',
		'smd-test-councils-active',
		'publish',
		$smd_lists_parent,
		3,
		array(
			CollectionMeta::PRESENTATION => Presentation::GROUPED_DIRECTORY,
			CollectionMeta::SOURCE => 'council',
			CollectionMeta::GROUP_BY => CollectionDefinition::GROUP_ACTIVE,
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	// The states, A to Z.
	'alphabetical' => smd_test_collection(
		'SMD Test States',
		'smd-test-states',
		'publish',
		$smd_lists_parent,
		4,
		array(
			CollectionMeta::PRESENTATION => Presentation::ALPHABETICAL_DIRECTORY,
			CollectionMeta::SOURCE => 'state',
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	// One subject's own page (the category History stands in for a subject).
	'historical_entity' => smd_test_collection(
		'SMD Test One Subject',
		'smd-test-one-subject',
		'publish',
		$smd_lists_parent,
		5,
		array(
			CollectionMeta::PRESENTATION => Presentation::HISTORICAL_ENTITY,
			CollectionMeta::SOURCE_TERMS => $smd_history instanceof WP_Term ? array( 'category:' . $smd_history->term_id ) : array(),
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	// Cards and memories together, with a search box and the link to the complete list.
	'mixed' => smd_test_collection(
		'SMD Test Mixed',
		'smd-test-mixed',
		'publish',
		$smd_lists_parent,
		6,
		array(
			CollectionMeta::PRESENTATION => Presentation::MIXED_COLLECTION,
			CollectionMeta::SOURCE => 'council',
			CollectionMeta::SOURCE_TERMS => $smd_photos instanceof WP_Term ? array( 'category:' . $smd_photos->term_id ) : array(),
			CollectionMeta::WHEN_EMPTY => 'hide',
			CollectionMeta::SEARCH_BOX => '1',
			CollectionMeta::DIRECTORY_LINK => '1',
		)
	),
	// A card with ONE card under it and nothing else: the step is passed over.
	'only' => smd_test_collection(
		'SMD Test Single Step',
		'smd-test-single-step',
		'publish',
		$smd_lists_parent,
		7,
		array(
			CollectionMeta::PRESENTATION => Presentation::NAVIGATION_GRID,
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	// A card with nothing in it: hidden; and the same, set to show while it is empty.
	'empty_hidden' => smd_test_collection(
		'SMD Test Empty Hidden',
		'smd-test-empty-hidden',
		'publish',
		$smd_lists_parent,
		8,
		array(
			CollectionMeta::PRESENTATION => Presentation::NAVIGATION_GRID,
			CollectionMeta::WHEN_EMPTY => 'hide',
		)
	),
	'empty_shown' => smd_test_collection(
		'SMD Test Empty Shown',
		'smd-test-empty-shown',
		'publish',
		$smd_lists_parent,
		9,
		array(
			CollectionMeta::PRESENTATION => Presentation::NAVIGATION_GRID,
			CollectionMeta::WHEN_EMPTY => 'show',
		)
	),
);
$smd_modes['mixed_child'] = smd_test_collection(
	'SMD Test Mixed Child',
	'smd-test-mixed-child',
	'publish',
	$smd_modes['mixed'],
	1,
	array(
		CollectionMeta::PRESENTATION => Presentation::CONTENT_LISTING,
		CollectionMeta::SOURCE_TERMS => $smd_history instanceof WP_Term ? array( 'category:' . $smd_history->term_id ) : array(),
		CollectionMeta::WHEN_EMPTY   => 'hide',
	)
);
$smd_modes['only_child'] = smd_test_collection(
	'SMD Test Single Step Child',
	'smd-test-single-step-child',
	'publish',
	$smd_modes['only'],
	1,
	array(
		CollectionMeta::PRESENTATION => Presentation::CONTENT_LISTING,
		CollectionMeta::SOURCE_TERMS => $smd_history instanceof WP_Term ? array( 'category:' . $smd_history->term_id ) : array(),
		CollectionMeta::WHEN_EMPTY   => 'hide',
	)
);

// A tree that is not published yet: a draft with two drafts under it, to be previewed.
$smd_tree_top = smd_test_collection(
	'SMD Test Draft Tree',
	'smd-test-draft-tree',
	'draft',
	0,
	904,
	array(
		CollectionMeta::PRESENTATION => Presentation::NAVIGATION_GRID,
		CollectionMeta::WHEN_EMPTY   => 'hide',
	)
);
$smd_tree = array(
	'top'     => $smd_tree_top,
	'listing' => smd_test_collection(
		'SMD Test Draft Memories',
		'smd-test-draft-memories',
		'draft',
		$smd_tree_top,
		1,
		array(
			CollectionMeta::PRESENTATION => Presentation::CONTENT_LISTING,
			CollectionMeta::SOURCE_TERMS => $smd_history instanceof WP_Term ? array( 'category:' . $smd_history->term_id ) : array(),
			CollectionMeta::WHEN_EMPTY   => 'hide',
		)
	),
	'names'   => smd_test_collection(
		'SMD Test Draft Lodges',
		'smd-test-draft-lodges',
		'draft',
		$smd_tree_top,
		2,
		array(
			CollectionMeta::PRESENTATION => Presentation::GROUPED_DIRECTORY,
			CollectionMeta::SOURCE       => 'lodge',
			CollectionMeta::GROUP_BY     => CollectionDefinition::GROUP_STATE,
			CollectionMeta::WHEN_EMPTY   => 'hide',
		)
	),
);

// The three starter lists, with what their pages must show.
$smd_lists = array();
foreach ( array_keys( SMD_TEST_STARTER_KEYS ) as $smd_type ) {
	$smd_starter = smd_test_starter_list( $smd_type );
	if ( ! $smd_starter || 'publish' !== $smd_starter->post_status ) {
		continue;
	}
	$smd_facts              = smd_test_index_facts( $smd_type );
	$smd_big                = $smd_facts['biggest'];
	// One record of the biggest state that has memories, and one record (anywhere) that has none.
	$smd_sample = null;
	$smd_bare   = null;
	foreach ( smd_test_index_rows( $smd_type ) as $smd_row ) {
		$smd_pick = array(
			'id'   => $smd_row['id'],
			'name' => $smd_row['name'],
		);
		if ( ! $smd_sample && $smd_row['memories'] > 0 && $smd_row['state'] === $smd_big ) {
			$smd_sample = $smd_pick;
		}
		if ( ! $smd_bare && 0 === $smd_row['memories'] ) {
			$smd_bare = $smd_pick;
		}
	}
	$smd_lists[ $smd_type ] = array(
		'id'      => $smd_starter->ID,
		'url'     => get_permalink( $smd_starter ),
		'title'   => $smd_starter->post_title,
		// The trail a visitor reads down to this list, and whether it shows a search box.
		'trail'   => implode( ' › ', array_merge( array( 'Explore' ), array_map( 'get_the_title', array_reverse( get_post_ancestors( $smd_starter ) ) ), array( $smd_starter->post_title ) ) ),
		'search'  => '0' !== (string) get_post_meta( $smd_starter->ID, CollectionMeta::SEARCH_BOX, true ),
		'one'     => Config::entity_types()[ $smd_type ]['one'],
		'many'    => Config::entity_types()[ $smd_type ]['many'],
		'total'   => $smd_facts['total'],
		'with'    => $smd_facts['with'],
		'memories' => $smd_facts['memories'],
		'states'  => $smd_facts['states'],
		'none'    => $smd_facts['none'],
		'sample'  => $smd_sample,
		'bare'    => $smd_bare,
		'biggest' => '' === $smd_big ? null : array(
			'name'  => $smd_big,
			'slug'  => sanitize_title( $smd_big ),
			'with'  => $smd_facts['by_state'][ $smd_big ]['with'],
			'total' => $smd_facts['by_state'][ $smd_big ]['total'],
		),
	);
}

$smd_urls = Plugin::instance()->urls;
if ( $smd_subject_list ) {
	$smd_subject_list['url'] = $smd_urls->collection( $smd_subject_list['id'] );
}

echo wp_json_encode(
	array(
		'term_list' => array(
			'id'       => $smd_list,
			'url'      => $smd_urls->collection( $smd_list ),
			'taxonomy' => $smd_source['taxonomy'],
			'term_id'  => $smd_source['term_id'],
			'subjects' => Config::subject_taxonomy() === $smd_source['taxonomy'],
		),
		'group'     => array(
			'id'     => $smd_group,
			'url'    => $smd_urls->collection( $smd_group ),
			'inside' => $smd_inside,
			'draft'  => $smd_draft,
		),
		'subject_list' => $smd_subject_list,
		'flat_list'    => array(
			'id'         => $smd_flat,
			'url'        => $smd_urls->collection( $smd_flat ),
			'parent_id'  => $smd_lists_parent,
			'parent_url' => $smd_urls->collection( $smd_lists_parent ),
		),
		'modes'        => array_map(
			static fn( int $id ): array => array(
				'id'    => $id,
				'url'   => get_permalink( $id ),
				'title' => get_the_title( $id ),
			),
			$smd_modes
		),
		'draft_tree'   => array_map(
			static fn( int $id ): array => array(
				'id'      => $id,
				'title'   => get_the_title( $id ),
				'preview' => html_entity_decode( (string) get_preview_post_link( $id ) ),
			),
			$smd_tree
		),
		'lists'        => $smd_lists,
		'council'      => smd_test_council_parts(),
	)
);
