<?php
/**
 * Checks made from inside WordPress, for roadmap steps D2 to D5: the pickers, the remembered
 * counts, the API of the shared contract, the collection tree, the general index and the
 * card groups.
 *
 * Run it on the test site, after "fixtures.php make" (tests/run-all.mjs does both):
 *
 *   ddev wp eval-file wp-content/plugins/scouting-memories-discovery/tests/inside.test.php
 *
 * What it writes: draft collections of this plugin's own, each marked as a test fixture and
 * deleted again before it ends; the place (parent and position) of the test fixtures; this
 * plugin's own transients. It never creates, changes or files a term, and never touches a
 * memory: where a check is about "a memory changed", the plugin's listener is called
 * directly with made-up numbers, so nothing is stored.
 *
 * Every line printed starts with "ok" or "FAIL". It ends with exit code 1 when any failed.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Collection\CountService;
use ScoutingMemories\Discovery\Application\Collection\TreeArranger;
use ScoutingMemories\Discovery\Application\HistoricalEntity\CouncilPartsService;
use ScoutingMemories\Discovery\Application\Directory\GroupedDirectoryPage;
use ScoutingMemories\Discovery\Application\Directory\GroupingCatalogue;
use ScoutingMemories\Discovery\Application\Directory\MemberCounts;
use ScoutingMemories\Discovery\Application\Directory\NameListWriter;
use ScoutingMemories\Discovery\Domain\Directory\ActiveStatusGrouping;
use ScoutingMemories\Discovery\Domain\Directory\PeriodGrouping;
use ScoutingMemories\Discovery\Infrastructure\ACF\CollectionFieldRules;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressSubjectTermProvider;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityDirectoryPage;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityStateIndex;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\StateReference;
use ScoutingMemories\Discovery\Domain\Collection\TreePlan;
use ScoutingMemories\Discovery\Infrastructure\Integration\ScoutingFormsEntityAdapter;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionTreeStore;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CountInvalidation;
use ScoutingMemories\Discovery\Infrastructure\WordPress\RewriteRegistration;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TaxonomyRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TransientCountStore;
use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\CardPicture;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

// WP-CLI runs this file inside a function, so the tally is kept where every function can reach it.
$GLOBALS['smd_failed'] = 0;

require_once __DIR__ . '/index-facts.php';

/** One check: prints its line and counts a failure. */
function smd_check( string $what, bool $passed, string $detail = '' ): void {
	if ( ! $passed ) {
		++$GLOBALS['smd_failed'];
	}
	echo ( $passed ? 'ok   ' : 'FAIL ' ) . $what . ( ! $passed && '' !== $detail ? '  [' . $detail . ']' : '' ) . "\n";
}

/** The plugin's own listener object of one class, found where WordPress keeps its listeners. */
function smd_listener( string $hook, string $class ): ?object {
	global $wp_filter;
	foreach ( isset( $wp_filter[ $hook ] ) ? $wp_filter[ $hook ]->callbacks : array() as $callbacks ) {
		foreach ( $callbacks as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof $class ) {
				return $callback['function'][0];
			}
		}
	}
	return null;
}

/** The test collections made by fixtures.php, by address name. */
function smd_fixture( string $slug ): ?WP_Post {
	$found = get_posts(
		array(
			'post_type'        => CollectionPostType::NAME,
			'post_status'      => 'any',
			'meta_key'         => '_smd_test_fixture', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'numberposts'      => 200,
			'suppress_filters' => true,
		)
	);
	foreach ( $found as $post ) {
		if ( $slug === $post->post_name ) {
			return $post;
		}
	}
	return null;
}

$smd_list    = smd_fixture( 'smd-test-term-list' );
$smd_group   = smd_fixture( 'smd-test-group' );
$smd_history = smd_fixture( 'smd-test-history' );
$smd_draft   = smd_fixture( 'smd-test-draft' );
if ( ! $smd_list || ! $smd_group || ! $smd_history || ! $smd_draft ) {
	WP_CLI::error( 'The test collections are not there. Run fixtures.php make first.' );
}

$smd_admin = get_user_by( 'login', 'smtest_admin' );
if ( ! $smd_admin ) {
	$smd_admins = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
		)
	);
	$smd_admin  = $smd_admins ? $smd_admins[0] : null;
}
if ( ! $smd_admin ) {
	WP_CLI::error( 'No administrator to test with.' );
}

$smd_api        = apply_filters( 'sm_discovery_api', null );
$smd_taxonomies = new TaxonomyRepository();
$smd_subjects   = Config::subject_taxonomy();
$smd_history_id = (int) get_term_by( 'slug', 'history', 'category' )->term_id;

// ---------------------------------------------------------------------------------------
echo "\nD2  Subjects in the pickers\n";

smd_check( 'the subject taxonomy is offered whenever it is registered', taxonomy_exists( $smd_subjects ) === isset( $smd_taxonomies->approved()[ $smd_subjects ] ) );
smd_check( 'the categories are offered', isset( $smd_taxonomies->approved()['category'] ) );
foreach ( array( 'field_smd_source_terms', 'field_smd_parent_term' ) as $smd_field_key ) {
	$smd_field = function_exists( 'acf_get_field' ) ? acf_get_field( $smd_field_key ) : null;
	smd_check( $smd_field_key . ' is on the edit screen as a picker that searches as you type', is_array( $smd_field ) && 'select' === $smd_field['type'] && ! empty( $smd_field['ui'] ) && ! empty( $smd_field['ajax'] ) );
}
smd_check( 'the indexing taxonomies (lodge, camp, council, state) are not offered', ! array_intersect( array( 'lodge', 'camp', 'council', 'state' ), array_keys( $smd_taxonomies->approved() ) ) );

wp_set_current_user( 0 );
$smd_answer = apply_filters( 'acf/fields/select/query/key=field_smd_source_terms', array(), array( 's' => 'hist' ) );
smd_check( 'a visitor who is not signed in gets no names from the picker', array() === $smd_answer );

wp_set_current_user( $smd_admin->ID );
$smd_answer = apply_filters( 'acf/fields/select/query/key=field_smd_source_terms', array(), array( 's' => 'hist' ) );
$smd_ids    = array_column( array_merge( ...array_column( $smd_answer['results'] ?? array(), 'children' ) ), 'id' );
smd_check( 'typing "hist" finds the History category', in_array( 'category:' . $smd_history_id, $smd_ids, true ) );

$smd_answer = apply_filters( 'acf/fields/select/query/key=field_smd_source_terms', array(), array( 's' => '' ) );
$smd_groups = array_column( $smd_answer['results'] ?? array(), 'text' );
if ( taxonomy_exists( $smd_subjects ) ) {
	smd_check( 'the picker has a "Subjects" group', in_array( (string) get_taxonomy( $smd_subjects )->labels->name, $smd_groups, true ), implode( ', ', $smd_groups ) );
}

$smd_answer  = apply_filters( 'acf/fields/select/query/key=field_smd_parent_term', array(), array( 's' => '' ) );
$smd_parents = array_column( array_merge( ...array_column( $smd_answer['results'] ?? array(), 'children' ) ), 'id' );
smd_check( '"List the subjects under" offers the top level of the categories', in_array( 'category:0', $smd_parents, true ) );
if ( taxonomy_exists( $smd_subjects ) ) {
	smd_check( '"List the subjects under" offers the top level of the subjects', in_array( $smd_subjects . ':0', $smd_parents, true ) );
}

// A taxonomy with more than 300 terms is searched as you type, never listed whole. The
// councils (333 terms) stand in for a large subject list, approved for this check only,
// through the contract's own filter. Nothing is stored.
$smd_large = static fn( $names ) => array_merge( (array) $names, array( 'council' ) );
if ( (int) wp_count_terms( array( 'taxonomy' => 'council', 'hide_empty' => false ) ) > Config::max_terms_in_picker() ) {
	add_filter( 'sm_discovery_approved_taxonomies', $smd_large );
	$smd_rows = array();
	foreach ( $smd_taxonomies->search( '' ) as $smd_one ) {
		if ( get_taxonomy( 'council' )->labels->name === $smd_one['text'] ) {
			$smd_rows = $smd_one['children'];
		}
	}
	smd_check( 'a list of more than 300 names is not printed: one line asks for a few letters', 1 === count( $smd_rows ) && ! empty( $smd_rows[0]['disabled'] ) && '' === $smd_rows[0]['id'], count( $smd_rows ) . ' rows' );

	$smd_rows = array();
	foreach ( $smd_taxonomies->search( 'area' ) as $smd_one ) {
		if ( get_taxonomy( 'council' )->labels->name === $smd_one['text'] ) {
			$smd_rows = $smd_one['children'];
		}
	}
	smd_check( 'typing letters searches that list and shows at most ' . Config::picker_search_limit() . ' names', count( $smd_rows ) > 0 && count( $smd_rows ) <= Config::picker_search_limit() && empty( $smd_rows[0]['disabled'] ), count( $smd_rows ) . ' rows' );
	remove_filter( 'sm_discovery_approved_taxonomies', $smd_large );
} else {
	echo "skip the over-300 check: no taxonomy that large on this site\n";
}

$smd_field          = acf_get_field( 'field_smd_source_terms' );
$smd_field['value'] = array( 'category:' . $smd_history_id, 'bogus:1', 'category:999999999' );
$smd_field          = apply_filters( 'acf/prepare_field/key=field_smd_source_terms', $smd_field );
smd_check( 'an opened collection shows only its real chosen names', array( 'category:' . $smd_history_id ) === array_keys( (array) $smd_field['choices'] ) );
smd_check( 'a made-up choice is thrown away when saved', array( 'category:' . $smd_history_id ) === $smd_taxonomies->clean_choices( array( 'category:' . $smd_history_id, 'lodge:1', 'category:999999999', '<b>' ) ) );

// ---------------------------------------------------------------------------------------
echo "\nD3  Remembered counts\n";

$smd_repository = new CollectionRepository( new CollectionMeta( $smd_taxonomies ) );
$smd_queries    = new CollectionQueryService();
$smd_question   = $smd_queries->for_collection( $smd_repository->from_post( $smd_history ), array() );
$smd_key        = TransientCountStore::PREFIX . $smd_history->ID;
$smd_true       = Plugin::instance()->wordpress->count( $smd_question );

$smd_invalidation = smd_listener( 'sm_taxonomy_assignments_changed', CountInvalidation::class );
smd_check( 'the plugin listens to sm_taxonomy_assignments_changed', $smd_invalidation instanceof CountInvalidation );
smd_check( 'the test collection holds memories (' . $smd_true . ')', $smd_true > 0 );

/** The count as a new page view reads it (a page view keeps what it read; a new one reads again). */
$smd_fresh_label = static function () use ( $smd_question, $smd_history ): string {
	$counts = new CountService( new TransientCountStore(), Plugin::instance()->wordpress );
	return (string) $counts->of( $smd_question, $smd_history->ID );
};

/** Plants a wrong number as the remembered count, so "was it forgotten?" can be seen. */
$smd_plant = static function () use ( $smd_key, $smd_question ): void {
	set_transient( $smd_key, array( $smd_question->fingerprint() => 424242 ), DAY_IN_SECONDS );
};

$smd_plant();
smd_check( 'the count is worked out once and then remembered (a planted number is used)', '424242' === $smd_fresh_label(), $smd_fresh_label() );

$smd_heard = array();
$smd_ear   = static function ( $slugs ) use ( &$smd_heard ): void {
	$smd_heard[] = $slugs;
};
add_action( 'sm_discovery_counts_invalidated', $smd_ear );

// 1. The Taxonomy plugin filed a batch that touches the History category's memories. The
// listener is called directly; the action itself belongs to the Taxonomy plugin.
$smd_invalidation->on_terms_set( 0, array(), array(), 'category' ); // Not a memory: must be ignored.
$smd_invalidation->settle();
smd_check( 'a change to something that is not a memory forgets nothing', '424242' === $smd_fresh_label() );

$smd_a_memory = get_posts(
	array(
		'post_type'   => 'post',
		'post_status' => 'publish',
		'numberposts' => 1,
		'fields'      => 'ids',
	)
);
$smd_tt_id    = (int) get_term_by( 'slug', 'history', 'category' )->term_taxonomy_id;
$smd_heard    = array();
$smd_invalidation->on_terms_set( (int) $smd_a_memory[0], array(), array( $smd_tt_id ), 'category', false, array() );
$smd_invalidation->settle();
smd_check( 'a memory filed under a term: the collections that use the term forget their counts', (string) $smd_true === $smd_fresh_label(), $smd_fresh_label() );
smd_check( 'sm_discovery_counts_invalidated is fired once, with the term\'s slug', 1 === count( $smd_heard ) && array( 'history' ) === $smd_heard[0], wp_json_encode( $smd_heard ) );

$smd_plant();
$smd_heard = array();
$smd_invalidation->on_assignments_changed( array( 1 ), array( 'no-such-subject-slug' ), 'test-batch', 'applied' );
smd_check( 'a Taxonomy batch (sm_taxonomy_assignments_changed) forgets the counts at once', (string) $smd_true === $smd_fresh_label(), $smd_fresh_label() );
smd_check( 'and fires sm_discovery_counts_invalidated', 1 === count( $smd_heard ) );

$smd_plant();
$smd_invalidation->on_status_change( 'publish', 'draft', get_post( (int) $smd_a_memory[0] ) );
$smd_invalidation->settle();
smd_check( 'a memory published or unpublished forgets the counts', (string) $smd_true === $smd_fresh_label(), $smd_fresh_label() );

$smd_plant();
wp_update_post(
	array(
		'ID'         => $smd_history->ID,
		'menu_order' => (int) $smd_history->menu_order,
	)
);
$smd_invalidation->settle();
smd_check( 'saving a collection forgets its counts', (string) $smd_true === $smd_fresh_label(), $smd_fresh_label() );

// A page that was being drawn while something was forgotten must not write its old numbers back.
$smd_slow = new TransientCountStore();
$smd_slow->get( $smd_history->ID, 'anything' );
$smd_slow->set( $smd_history->ID, 'stale', 7 );
( new TransientCountStore() )->forget( $smd_history->ID );
$smd_slow->save();
$smd_after = get_transient( $smd_key );
smd_check( 'a count worked out before a change is never written back after it', ! is_array( $smd_after ) || ! isset( $smd_after['stale'] ) );

remove_action( 'sm_discovery_counts_invalidated', $smd_ear );
delete_transient( $smd_key );

// ---------------------------------------------------------------------------------------
echo "\nD4  The API of the shared contract (6.2)\n";

smd_check( 'SMD_CONTRACT is 1.3.0', defined( 'SMD_CONTRACT' ) && '1.3.0' === SMD_CONTRACT );
$smd_versions = apply_filters( 'sm_hds_contract_versions', array() );
smd_check( 'sm_hds_contract_versions reports this plugin', SMD_CONTRACT === ( $smd_versions['scouting-memories-discovery'] ?? '' ) );
smd_check( 'sm_discovery_api gives an object with the four methods', is_object( $smd_api ) && ! array_diff( array( 'contract_version', 'collections', 'public_count', 'create_draft_collection' ), get_class_methods( $smd_api ) ) );
smd_check( 'contract_version() is 1.3.0', '1.3.0' === $smd_api->contract_version() );

$smd_rows = $smd_api->collections();
$smd_keys = array( 'collection_id', 'title', 'status', 'parent_collection_id', 'collection_type', 'presentation', 'source', 'url' );
smd_check( 'collections() gives the eight named values, nothing else', $smd_rows && $smd_keys === array_keys( $smd_rows[0] ), wp_json_encode( array_keys( $smd_rows[0] ?? array() ) ) );
smd_check( 'collections() gives published collections unless asked otherwise', array( 'publish' ) === array_values( array_unique( array_column( $smd_rows, 'status' ) ) ) );
smd_check( 'collections( status: draft ) gives drafts only', in_array( $smd_draft->ID, array_column( $smd_api->collections( array( 'status' => 'draft' ) ), 'collection_id' ), true ) && array( 'draft' ) === array_values( array_unique( array_column( $smd_api->collections( array( 'status' => 'draft' ) ), 'status' ) ) ) );
smd_check( 'collections( status: any ) gives both', count( $smd_api->collections( array( 'status' => 'any' ) ) ) > count( $smd_rows ) );
smd_check( 'collections( status: trash ) gives nothing', array() === $smd_api->collections( array( 'status' => 'trash' ) ) );
$smd_under = $smd_api->collections( array( 'parent_collection_id' => $smd_group->ID ) );
smd_check( 'collections( parent_collection_id ) gives what sits straight under it', array( $smd_history->ID, smd_fixture( 'smd-test-photographs' )->ID ) === array_column( $smd_under, 'collection_id' ), wp_json_encode( array_column( $smd_under, 'collection_id' ) ) );
smd_check(
	'a collection\'s source names its terms by taxonomy and slug',
	array(
		'terms'       => array(
			array(
				'taxonomy' => 'category',
				'slug'     => 'history',
			),
		),
		'match'       => 'any',
		'entity_type' => '',
		'group_by'    => '',
		'group_order' => 'name',
		'conditions'  => array(),
	) === ( $smd_under[0]['source'] ?? null ),
	wp_json_encode( $smd_under[0]['source'] ?? null )
);
$smd_list_row = array_values( array_filter( $smd_rows, static fn( $row ) => $row['collection_id'] === $smd_list->ID ) );
smd_check( 'a list of terms is of the kind taxonomy_term_directory and names the term it sits under', CollectionType::TERM_DIRECTORY === ( $smd_list_row[0]['collection_type'] ?? '' ) && 1 === count( $smd_list_row[0]['source']['terms'] ?? array() ) );

$smd_source = array(
	'terms'       => array(
		array(
			'taxonomy' => 'category',
			'slug'     => 'history',
		),
	),
	'match'       => 'any',
	'entity_type' => '',
);
smd_check( 'public_count() counts what the collection lists (' . $smd_true . ')', $smd_true === $smd_api->public_count( $smd_source ) );
smd_check( 'public_count() with a category counts that category only', $smd_true === $smd_api->public_count( $smd_source, 'history' ) && $smd_api->public_count( $smd_source, 'photographs' ) < $smd_true );
smd_check( 'public_count() is 0 for a category that is not one of the six', 0 === $smd_api->public_count( $smd_source, 'uncategorized' ) && 0 === $smd_api->public_count( $smd_source, 'nope' ) );
smd_check( 'public_count() is 0 for an empty source (never the whole archive)', 0 === $smd_api->public_count( array() ) );
smd_check( 'public_count() is 0 for a term that does not exist', 0 === $smd_api->public_count( array( 'terms' => array( array( 'taxonomy' => 'category', 'slug' => 'no-such-term' ) ) ) ) );
smd_check( 'public_count() is 0 for a taxonomy a collection may not use', 0 === $smd_api->public_count( array( 'terms' => array( array( 'taxonomy' => 'pp_notify_user', 'slug' => 'x' ) ) ) ) );
smd_check( 'public_count() of a list of lodges counts memories tagged with any lodge', $smd_api->public_count( array( 'entity_type' => 'lodge' ) ) > 0 );
smd_check( 'public_count() of a list of lodges is the number the list itself says: the memories of the lodges on record, each once', Plugin::instance()->members->of_kind( 'lodge' )->total === $smd_api->public_count( array( 'entity_type' => 'lodge' ) ), (string) $smd_api->public_count( array( 'entity_type' => 'lodge' ) ) );
smd_check( 'public_count() with nonsense in it answers 0 and does not break', 0 === $smd_api->public_count( array( 'terms' => 'x', 'match' => array(), 'entity_type' => array( 1 ) ) ) );

$smd_recommendation = array(
	'schema'                   => 'sm-hds/collection-recommendation/1',
	'title'                    => 'SMD Test Recommended',
	'description'              => 'Made by the tests. Safe to delete.',
	'placement'                => 'primary',
	'parent_collection_id'     => $smd_group->ID,
	'parent_recommendation_id' => 0,
	'collection_type'          => CollectionType::TAXONOMY,
	'source'                   => array(
		'terms'       => array(
			array(
				'taxonomy' => 'category',
				'slug'     => 'history',
			),
			array(
				'taxonomy' => 'category',
				'slug'     => 'no-such-term',
			),
		),
		'match'       => 'all',
		'entity_type' => '',
	),
	'show_categories'          => false,
	'expected_public_count'    => 5,
	// Things a caller might try: none may publish.
	'status'                   => 'publish',
	'post_status'              => 'publish',
);

$smd_before = (int) wp_count_posts( CollectionPostType::NAME )->draft + (int) wp_count_posts( CollectionPostType::NAME )->publish;

wp_set_current_user( 0 );
$smd_no = $smd_api->create_draft_collection( $smd_recommendation );
smd_check( 'create_draft_collection() refuses a person who may not edit collections (not_allowed)', false === $smd_no['ok'] && 'not_allowed' === ( $smd_no['errors'][0]['code'] ?? '' ) );

wp_set_current_user( $smd_admin->ID );
$smd_refused = static function ( array $change, string $code ) use ( $smd_api, $smd_recommendation ): bool {
	$answer = $smd_api->create_draft_collection( array_merge( $smd_recommendation, $change ) );
	return false === $answer['ok'] && $code === ( $answer['errors'][0]['code'] ?? '' ) && is_string( $answer['errors'][0]['message'] ?? null ) && '' !== $answer['errors'][0]['message'];
};
smd_check( 'no schema: invalid', $smd_refused( array( 'schema' => '' ), 'invalid' ) );
smd_check( 'another version of the schema: version_mismatch', $smd_refused( array( 'schema' => 'sm-hds/collection-recommendation/2' ), 'version_mismatch' ) );
smd_check( 'no title: invalid', $smd_refused( array( 'title' => '  ' ), 'invalid' ) );
smd_check( 'an unknown kind: invalid', $smd_refused( array( 'collection_type' => 'whatever' ), 'invalid' ) );
smd_check( 'an unknown placement: invalid', $smd_refused( array( 'placement' => 'front-and-centre' ), 'invalid' ) );
smd_check( 'a list of lodges, camps or councils that names none of them: invalid', $smd_refused( array( 'collection_type' => CollectionType::ENTITY_DIRECTORY ), 'invalid' ) );
smd_check( 'a parent that is not a collection: not_found', $smd_refused( array( 'parent_collection_id' => (int) $smd_a_memory[0] ), 'not_found' ) && $smd_refused( array( 'parent_collection_id' => 999999999 ), 'not_found' ) );
smd_check( 'nothing was made by any of the refused calls', $smd_before === (int) wp_count_posts( CollectionPostType::NAME )->draft + (int) wp_count_posts( CollectionPostType::NAME )->publish );

$smd_made    = $smd_api->create_draft_collection( $smd_recommendation );
$smd_made_id = (int) ( $smd_made['collection_id'] ?? 0 );
if ( $smd_made_id ) {
	update_post_meta( $smd_made_id, '_smd_test_fixture', '1' );
}
$smd_new = $smd_made_id ? get_post( $smd_made_id ) : null;
smd_check( 'a sound recommendation is accepted', true === $smd_made['ok'] && array() === $smd_made['errors'] && $smd_new instanceof WP_Post, wp_json_encode( $smd_made ) );
smd_check( 'what is made is a collection, and a DRAFT, whatever the recommendation says', $smd_new && CollectionPostType::NAME === $smd_new->post_type && 'draft' === $smd_new->post_status, $smd_new ? $smd_new->post_status : '' );
smd_check( 'it has the title, the text and the place asked for', $smd_new && 'SMD Test Recommended' === $smd_new->post_title && 'Made by the tests. Safe to delete.' === $smd_new->post_excerpt && $smd_group->ID === (int) $smd_new->post_parent );
$smd_others_last = 0;
foreach ( get_children( array( 'post_parent' => $smd_group->ID, 'post_type' => CollectionPostType::NAME, 'post_status' => 'any', 'exclude' => array( $smd_made_id ) ) ) as $smd_sibling ) { // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
	$smd_others_last = max( $smd_others_last, (int) $smd_sibling->menu_order );
}
smd_check( 'it is placed last in its place, after every collection already arranged there', $smd_new && (int) $smd_new->menu_order > $smd_others_last, $smd_new ? $smd_new->menu_order . ' / ' . $smd_others_last : '' );
smd_check( 'it has the kind, the terms that exist, "every one of them", no category cards, and the card group', $smd_new
	&& CollectionType::TAXONOMY === get_post_meta( $smd_made_id, CollectionMeta::TYPE, true )
	&& array( 'category:' . $smd_history_id ) === get_post_meta( $smd_made_id, CollectionMeta::SOURCE_TERMS, true )
	&& 'match_all' === get_post_meta( $smd_made_id, CollectionMeta::MATCH_MODE, true )
	&& '0' === get_post_meta( $smd_made_id, CollectionMeta::SHOW_CATEGORIES, true )
	&& 'primary' === get_post_meta( $smd_made_id, CollectionMeta::HOME_GROUP, true ) );
smd_check(
	'the term that does not exist is reported as skipped, not made',
	array(
		array(
			'taxonomy' => 'category',
			'slug'     => 'no-such-term',
		),
	) === ( $smd_made['skipped_terms'] ?? null ) && ! term_exists( 'no-such-term', 'category' )
);
smd_check( 'edit_url leads to the collection\'s edit screen', false !== strpos( (string) ( $smd_made['edit_url'] ?? '' ), 'post=' . $smd_made_id ) );
smd_check( 'visitors do not see it: it is not among the published collections', ! in_array( $smd_made_id, array_column( $smd_api->collections(), 'collection_id' ), true ) );

$smd_again = $smd_api->create_draft_collection( $smd_recommendation );
smd_check( 'the same recommendation a second time: conflict, pointing at the one already made', false === $smd_again['ok'] && 'conflict' === ( $smd_again['errors'][0]['code'] ?? '' ) && $smd_made_id === (int) $smd_again['collection_id'] );

$smd_term_list = $smd_api->create_draft_collection(
	array_merge(
		$smd_recommendation,
		array(
			'title'           => 'SMD Test Recommended List',
			'collection_type' => CollectionType::TERM_DIRECTORY,
			'placement'       => 'nested',
			'source'          => array(
				'terms' => array(
					array(
						'taxonomy' => 'category',
						'slug'     => '',
					),
				),
			),
		)
	)
);
$smd_term_list_id = (int) ( $smd_term_list['collection_id'] ?? 0 );
if ( $smd_term_list_id ) {
	update_post_meta( $smd_term_list_id, '_smd_test_fixture', '1' );
}
smd_check( 'a recommended list of terms is made as a draft with its place in the taxonomy', $smd_term_list['ok'] && 'draft' === get_post_status( $smd_term_list_id ) && 'category:0' === get_post_meta( $smd_term_list_id, CollectionMeta::PARENT_TERM, true ) && '' === (string) get_post_meta( $smd_term_list_id, CollectionMeta::HOME_GROUP, true ) );
smd_check( 'skipped_terms is an empty list when nothing was left out', array() === ( $smd_term_list['skipped_terms'] ?? null ) );

// Contract 1.2.0: a card for a subject that has subjects under it arrives as a list of
// subjects with that ONE subject as its only term. No subject exists on the test site and
// the tests make no term, so a term that does exist (the category History) stands in.
$smd_stand_in    = $smd_api->create_draft_collection(
	array_merge(
		$smd_recommendation,
		array(
			'title'           => 'SMD Test Recommended Subjects',
			'collection_type' => CollectionType::TERM_DIRECTORY,
			'placement'       => 'nested',
			'source'          => array(
				'terms'       => array(
					array(
						'taxonomy' => 'category',
						'slug'     => 'history',
					),
				),
				'match'       => 'any',
				'entity_type' => '',
			),
		)
	)
);
$smd_stand_in_id = (int) ( $smd_stand_in['collection_id'] ?? 0 );
if ( $smd_stand_in_id ) {
	update_post_meta( $smd_stand_in_id, '_smd_test_fixture', '1' );
}
smd_check( 'a list of subjects that names one subject: a draft that lists the subjects under that one', $smd_stand_in['ok'] && 'draft' === get_post_status( $smd_stand_in_id ) && 'category:' . $smd_history_id === get_post_meta( $smd_stand_in_id, CollectionMeta::PARENT_TERM, true ), wp_json_encode( $smd_stand_in ) );
smd_check( 'such a draft leaves out subjects with no memories yet, written as a setting of its own', '1' === get_post_meta( $smd_stand_in_id, CollectionMeta::HIDE_EMPTY_TERMS, true ) && '1' === get_post_meta( $smd_term_list_id, CollectionMeta::HIDE_EMPTY_TERMS, true ) );
smd_check( 'nothing was left out of it, so skipped_terms is an empty list', array() === ( $smd_stand_in['skipped_terms'] ?? null ) );
$smd_stand_in_row = array_values( array_filter( $smd_api->collections( array( 'status' => 'draft' ) ), static fn( $row ) => $row['collection_id'] === $smd_stand_in_id ) );
smd_check(
	'collections() gives it back as it came: a list of subjects with that one subject as its source',
	CollectionType::TERM_DIRECTORY === ( $smd_stand_in_row[0]['collection_type'] ?? '' ) && array(
		array(
			'taxonomy' => 'category',
			'slug'     => 'history',
		),
	) === ( $smd_stand_in_row[0]['source']['terms'] ?? null ),
	wp_json_encode( $smd_stand_in_row[0] ?? null )
);

// The subject named is not on the site (the whole-system test of 2026-12-07, seam 2).
$smd_gone    = $smd_api->create_draft_collection(
	array_merge(
		$smd_recommendation,
		array(
			'title'           => 'SMD Test Recommended Gone',
			'collection_type' => CollectionType::TERM_DIRECTORY,
			'placement'       => 'nested',
			'source'          => array(
				'terms' => array(
					array(
						'taxonomy' => 'sm_subject',
						'slug'     => 'smd-no-such-subject',
					),
				),
			),
		)
	)
);
$smd_gone_id = (int) ( $smd_gone['collection_id'] ?? 0 );
if ( $smd_gone_id ) {
	update_post_meta( $smd_gone_id, '_smd_test_fixture', '1' );
}
smd_check(
	'a subject that is not on the site: the draft is made with no subject chosen, and skipped_terms names the subject',
	$smd_gone['ok'] && 'draft' === get_post_status( $smd_gone_id ) && '' === (string) get_post_meta( $smd_gone_id, CollectionMeta::PARENT_TERM, true ) && array(
		array(
			'taxonomy' => 'sm_subject',
			'slug'     => 'smd-no-such-subject',
		),
	) === ( $smd_gone['skipped_terms'] ?? null ),
	wp_json_encode( $smd_gone )
);
smd_check( 'the subject that was missing was not made', ! taxonomy_exists( 'sm_subject' ) || ! term_exists( 'smd-no-such-subject', 'sm_subject' ) );

// Plain text (contract 5.6; decision AD-25): the title and the card text are stored as the
// characters a visitor reads, and are escaped only where they are printed.
echo "\nD6  A recommended draft's title and card text are plain text\n";

$smd_plain_text = '\ScoutingMemories\Discovery\Domain\Text\PlainText';
smd_check( 'an entity becomes its character; a lone < and & stay', 'a "b" & c < d \'e\' R&D' === $smd_plain_text::line( 'a &quot;b&quot; &amp; c &lt; d &#039;e&#039; R&D' ), $smd_plain_text::line( 'a &quot;b&quot; &amp; c &lt; d &#039;e&#039; R&D' ) );
smd_check( 'a tag is taken out, also one written with entities, and one hidden inside another', 'bold plain x' === $smd_plain_text::line( '<b>bold</b> &lt;i&gt;plain&lt;/i&gt; <scr<b>ipt>alert(1)</scr</b>ipt>x' ), $smd_plain_text::line( '<b>bold</b> &lt;i&gt;plain&lt;/i&gt; <scr<b>ipt>alert(1)</scr</b>ipt>x' ) );
smd_check( 'a card text keeps its line breaks; a title is one line', "one\ntwo" === $smd_plain_text::lines( " one \r\n\t two  " ) && 'one two' === $smd_plain_text::line( " one \r\n\t two  " ) );
smd_check( 'what is not a text gives an empty text', '' === $smd_plain_text::lines( array( 'x' ) ) && '' === $smd_plain_text::line( null ) );

$smd_plain_made = $smd_api->create_draft_collection(
	array_merge(
		$smd_recommendation,
		array(
			'title'       => 'SMD Test &quot;Plain&quot; &amp; <b>true</b> \'37 <script>alert(1)</script>',
			'description' => "9 public memories name &quot;National Jamboree&quot; in the title & 'more': a < b, R&amp;D, &#8220;curly&#8221; <b>bold</b>\r\n<script>alert('smd-x')</script>second \\ line",
		)
	)
);
$smd_plain_id   = (int) ( $smd_plain_made['collection_id'] ?? 0 );
if ( $smd_plain_id ) {
	update_post_meta( $smd_plain_id, '_smd_test_fixture', '1' );
}
$smd_plain      = $smd_plain_id ? get_post( $smd_plain_id ) : null;
$smd_plain_want = "9 public memories name \"National Jamboree\" in the title & 'more': a < b, R&D, \u{201C}curly\u{201D} bold\nsecond \\ line";
smd_check( 'the title is stored as the characters themselves, with no tag', $smd_plain && 'SMD Test "Plain" & true \'37' === $smd_plain->post_title, $smd_plain ? $smd_plain->post_title : wp_json_encode( $smd_plain_made ) );
smd_check( 'the card text is stored as the characters themselves (" & \' < as they are), with no tag and no entity', $smd_plain && $smd_plain_want === $smd_plain->post_excerpt, $smd_plain ? $smd_plain->post_excerpt : '' );
smd_check( 'the draft is marked as made from a recommendation', '1' === get_post_meta( $smd_plain_id, CollectionMeta::FROM_RECOMMENDATION, true ) );

if ( $smd_plain ) {
	$smd_screen    = new \ScoutingMemories\Discovery\Presentation\Admin\CollectionEditScreen();
	$smd_card_html = Plugin::instance()->templates->part_html( 'discovery-card', array( 'card' => Plugin::instance()->cards->for_collection( $smd_plain ) ) );
	smd_check(
		'the card prints it safely: the quotation mark is a quotation mark, escaped once, and no tag of the text is on the page',
		false !== strpos( $smd_card_html, 'name &quot;National Jamboree&quot; in the title &amp; &#039;more&#039;: a &lt; b, R&amp;D' )
			&& false !== strpos( $smd_card_html, 'SMD Test &quot;Plain&quot; &amp; true' )
			&& false === strpos( $smd_card_html, '&amp;quot;' ) && false === strpos( $smd_card_html, '&amp;amp;' )
			&& false === stripos( $smd_card_html, '<script' ) && false === stripos( $smd_card_html, 'alert(' ) && false === strpos( $smd_card_html, '<b>' ),
		$smd_card_html
	);

	ob_start();
	$smd_screen->texts( $smd_plain );
	$smd_field_html = (string) ob_get_clean();
	preg_match( '#<textarea[^>]*id="excerpt"[^>]*>(.*?)</textarea>#s', $smd_field_html, $smd_field );
	smd_check(
		'the "Card text" field prints it safely, and shows exactly the stored text (what a browser shows is what a save keeps)',
		isset( $smd_field[1] )
			&& false !== strpos( $smd_field[1], '&quot;National Jamboree&quot;' ) && false === strpos( $smd_field[1], '&amp;quot;' )
			&& false === strpos( $smd_field[1], '<' )
			&& $smd_plain_want === html_entity_decode( $smd_field[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
		$smd_field[1] ?? $smd_field_html
	);

	// A card text that was stored the old way (with entities and a tag) is read as plain text
	// too. Nothing is written: the collection is changed only in memory.
	$smd_old               = clone $smd_plain;
	$smd_old->post_excerpt = '9 memories name &quot;Jamboree&quot; <i>here</i><script>alert(2)</script>';
	ob_start();
	$smd_screen->texts( $smd_old );
	$smd_old_field = (string) ob_get_clean();
	$smd_old_card  = Plugin::instance()->templates->part_html( 'discovery-card', array( 'card' => Plugin::instance()->cards->for_collection( $smd_old ) ) );
	smd_check(
		'a card text stored the old way (with &quot; and a tag) shows the quotation mark in the field and on the card, and no tag',
		false !== strpos( $smd_old_field, '>9 memories name &quot;Jamboree&quot; here</textarea>' )
			&& false !== strpos( $smd_old_card, '9 memories name &quot;Jamboree&quot; here<' )
			&& false === stripos( $smd_old_card . $smd_old_field, 'alert(' ),
		$smd_old_field
	);

	$smd_says = static function ( WP_Post $post ) use ( $smd_screen ): string {
		ob_start();
		$smd_screen->reminder( $post );
		return (string) ob_get_clean();
	};
	smd_check( 'the edit screen of a draft made from a recommendation asks the person to read the card title and the card text before publishing', false !== strpos( $smd_says( $smd_plain ), 'Read the card title and the card text before you publish it' ), $smd_says( $smd_plain ) );
	$smd_as_published              = clone $smd_plain;
	$smd_as_published->post_status = 'publish';
	smd_check( 'it does not ask once the collection is published, nor on a collection a person made', '' === $smd_says( $smd_as_published ) && '' === $smd_says( $smd_draft ) && '' === $smd_says( $smd_history ) );
}

echo "\nD4  sm_taxonomy_collection_post_ids (contract 8)\n";

smd_check( 'a number that is not a collection: no answer (null stays null)', null === apply_filters( 'sm_taxonomy_collection_post_ids', null, 999999999 ) && null === apply_filters( 'sm_taxonomy_collection_post_ids', null, (int) $smd_a_memory[0] ) );
$smd_ids = apply_filters( 'sm_taxonomy_collection_post_ids', null, $smd_history->ID );
smd_check( 'a collection: the numbers of its public memories (' . $smd_true . ')', is_array( $smd_ids ) && $smd_true === count( $smd_ids ) && $smd_ids === array_values( array_unique( array_map( 'intval', $smd_ids ) ) ) );
$smd_sample = array_slice( (array) $smd_ids, 0, 25 );
$smd_public = true;
foreach ( $smd_sample as $smd_id ) {
	$smd_post   = get_post( $smd_id );
	$smd_public = $smd_public && $smd_post && 'post' === $smd_post->post_type && 'publish' === $smd_post->post_status && '' === $smd_post->post_password && ! metadata_exists( 'post', $smd_id, '_members_access_role' );
}
smd_check( 'every one of them is a memory the public may see', $smd_public );
$smd_group_ids = apply_filters( 'sm_taxonomy_collection_post_ids', null, $smd_group->ID );
smd_check( 'a group of cards: the memories of everything placed under it', is_array( $smd_group_ids ) && ! array_diff( (array) $smd_ids, $smd_group_ids ) );
// The test list is a list of categories until a historical subject has public memories; from
// then on it is a list of the subjects under one subject. Either way its memories are counted
// here on their own: published, open to everybody, filed in that taxonomy under that term.
$smd_listed                                = count( (array) apply_filters( 'sm_taxonomy_collection_post_ids', null, $smd_list->ID ) );
list( $smd_list_taxonomy, $smd_list_term ) = explode( ':', (string) get_post_meta( $smd_list->ID, CollectionMeta::PARENT_TERM, true ) . ':0' );
$smd_under                                 = new WP_Query(
	array(
		'post_type'      => 'post',
		'post_status'    => 'publish',
		'has_password'   => false,
		'fields'         => 'ids',
		'posts_per_page' => 1,
		'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			(int) $smd_list_term > 0
				? array(
					'taxonomy' => $smd_list_taxonomy,
					'terms'    => array( (int) $smd_list_term ),
				)
				: array(
					'taxonomy' => $smd_list_taxonomy,
					'operator' => 'EXISTS',
				),
		),
	)
);
smd_check( 'a list of terms: the memories under any of its terms (' . $smd_listed . ')', $smd_listed > 0 && $smd_listed <= (int) $smd_under->found_posts && ( 'category' !== $smd_list_taxonomy || $smd_listed >= $smd_true ), $smd_listed . ' listed, ' . (int) $smd_under->found_posts . ' filed there' );

// The drafts made above are removed again.
foreach ( array( $smd_made_id, $smd_term_list_id, $smd_stand_in_id, $smd_gone_id, $smd_plain_id ) as $smd_id ) {
	if ( $smd_id ) {
		wp_delete_post( $smd_id, true );
		delete_transient( TransientCountStore::PREFIX . $smd_id );
	}
}

// ---------------------------------------------------------------------------------------
echo "\nD5  The collection tree\n";

$smd_now = array(
	1 => array( 'parent' => 0, 'order' => 10, 'slug' => 'a' ),
	2 => array( 'parent' => 0, 'order' => 20, 'slug' => 'b' ),
	3 => array( 'parent' => 2, 'order' => 10, 'slug' => 'c' ),
);
$smd_plan = TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 0 ), array( 'id' => 3, 'parent' => 2 ) ), 10 );
smd_check( 'the same arrangement: nothing to write', $smd_plan->is_ok() && array() === $smd_plan->changes );
$smd_plan = TreePlan::check( $smd_now, array( array( 'id' => 2, 'parent' => 0 ), array( 'id' => 3, 'parent' => 2 ), array( 'id' => 1, 'parent' => 2 ) ), 10 );
smd_check(
	'a move: exactly the collections that changed place are named',
	$smd_plan->is_ok() && array(
		2 => array( 'parent' => 0, 'order' => 10 ),
		1 => array( 'parent' => 2, 'order' => 20 ),
	) == $smd_plan->changes, // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- order of keys does not matter.
	wp_json_encode( $smd_plan->changes )
);
$smd_odd  = array(
	1 => array( 'parent' => 0, 'order' => 0, 'slug' => 'a' ),
	2 => array( 'parent' => 0, 'order' => 5, 'slug' => 'b' ),
	3 => array( 'parent' => 2, 'order' => 7, 'slug' => 'c' ),
	4 => array( 'parent' => 2, 'order' => 9, 'slug' => 'd' ),
);
$smd_plan = TreePlan::check( $smd_odd, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 0 ), array( 'id' => 4, 'parent' => 2 ), array( 'id' => 3, 'parent' => 2 ) ), 10 );
smd_check(
	'a move in one place renumbers that place only: the other places keep the numbers they have',
	$smd_plan->is_ok() && array(
		4 => array( 'parent' => 2, 'order' => 10 ),
		3 => array( 'parent' => 2, 'order' => 20 ),
	) == $smd_plan->changes, // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- order of keys does not matter.
	wp_json_encode( $smd_plan->changes )
);
smd_check( 'a collection missing from what was sent: refused (stale)', TreePlan::STALE === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 0 ) ), 10 )->error );
smd_check( 'an unknown collection in what was sent: refused (stale)', TreePlan::STALE === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 0 ), array( 'id' => 3, 'parent' => 2 ), array( 'id' => 9, 'parent' => 0 ) ), 10 )->error );
smd_check( 'a collection under itself: refused', TreePlan::LOOP === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 1 ), array( 'id' => 2, 'parent' => 0 ), array( 'id' => 3, 'parent' => 2 ) ), 10 )->error );
smd_check( 'a circle (2 under 3, 3 under 2): refused', TreePlan::LOOP === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 3 ), array( 'id' => 3, 'parent' => 2 ) ), 10 )->error );
smd_check( 'more levels than allowed: refused', TreePlan::TOO_DEEP === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 1 ), array( 'id' => 3, 'parent' => 2 ) ), 2 )->error );
$smd_now[3]['slug'] = 'a';
$smd_plan           = TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 2, 'parent' => 0 ), array( 'id' => 3, 'parent' => 0 ) ), 10 );
smd_check( 'two collections in one place with the same address name: refused, and the name is told', TreePlan::SAME_ADDRESS === $smd_plan->error && 'a' === $smd_plan->detail );
smd_check( 'something that is not a list, or holds nonsense: refused', TreePlan::INVALID === TreePlan::check( $smd_now, 'x', 10 )->error && TreePlan::INVALID === TreePlan::check( $smd_now, array( array( 'id' => 'DROP TABLE', 'parent' => 0 ) ), 10 )->error && TreePlan::INVALID === TreePlan::check( $smd_now, array( array( 'id' => 1, 'parent' => 0 ), array( 'id' => 1, 'parent' => 0 ) ), 10 )->error );

// On the site: swap the two test collections inside the test group, and put them back. The
// arrangement sent holds every collection, as the screen sends it; before anything is
// written it is checked that only test collections would move.
$smd_tree_store = new CollectionTreeStore( new CollectionRepository( new CollectionMeta( $smd_taxonomies ) ) );
$smd_arranger   = new TreeArranger( $smd_tree_store, $smd_invalidation );
$smd_fixtures   = array( $smd_list->ID, $smd_group->ID, $smd_history->ID, $smd_draft->ID );

$smd_row = static function ( int $id ): array {
	global $wpdb;
	return (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ), ARRAY_A );
};
$smd_arrangement = static function ( bool $swapped ) use ( $smd_tree_store, $smd_history, $smd_draft ): array {
	$rows = array();
	foreach ( $smd_tree_store->nodes() as $id => $node ) {
		$rows[ $id ] = array(
			'id'     => $id,
			'parent' => $node['parent'],
		);
	}
	// The order the store reads is the order kept; to swap, the two rows change seats.
	$first  = $rows[ $smd_history->ID ];
	$second = $rows[ $smd_draft->ID ];
	$out    = array();
	foreach ( $rows as $id => $row ) {
		if ( $id === $smd_history->ID || $id === $smd_draft->ID ) {
			continue;
		}
		$out[] = $row;
	}
	return array_merge( $out, $swapped ? array( $second, $first ) : array( $first, $second ) );
};

$smd_current = array();
foreach ( $smd_tree_store->nodes() as $smd_id => $smd_node ) {
	$smd_current[ $smd_id ] = array(
		'parent' => $smd_node['parent'],
		'order'  => $smd_node['order'],
		'slug'   => $smd_node['slug'],
	);
}
$smd_dry = TreePlan::check( $smd_current, $smd_arrangement( true ), CollectionRepository::MAX_DEPTH );
if ( ! $smd_dry->is_ok() || array_diff( array_keys( $smd_dry->changes ), $smd_fixtures ) ) {
	echo "skip saving the tree on this site: it would also move collections that are not test collections\n";
} else {
	$smd_was     = array( $smd_row( $smd_history->ID ), $smd_row( $smd_draft->ID ) );
	$smd_planted = array( 'x' => 424242 );
	set_transient( $smd_key, $smd_planted, DAY_IN_SECONDS );

	$smd_saved = $smd_arranger->save( $smd_arrangement( true ) );
	$smd_is    = array( $smd_row( $smd_history->ID ), $smd_row( $smd_draft->ID ) );
	smd_check( 'saving a swap is accepted', $smd_saved->is_ok() && isset( $smd_saved->changes[ $smd_history->ID ], $smd_saved->changes[ $smd_draft->ID ] ) );
	smd_check( 'the two collections changed seats', (int) $smd_is[0]['menu_order'] > (int) $smd_is[1]['menu_order'] );
	$smd_only = true;
	foreach ( array( 0, 1 ) as $smd_i ) {
		$smd_changed = array_keys( array_diff_assoc( $smd_is[ $smd_i ], $smd_was[ $smd_i ] ) );
		$smd_only    = $smd_only && ! array_diff( $smd_changed, array( 'menu_order', 'post_parent' ) );
	}
	smd_check( 'only the parent and the position were written: title, text, address, state and dates are as they were', $smd_only );
	smd_check( 'saving the tree forgets the remembered counts', false === get_transient( $smd_key ) );

	$smd_bad = $smd_arrangement( false );
	foreach ( $smd_bad as $smd_i => $smd_one ) {
		if ( $smd_one['id'] === $smd_group->ID ) {
			$smd_bad[ $smd_i ]['parent'] = $smd_history->ID;
		}
	}
	$smd_mid    = array( $smd_row( $smd_history->ID ), $smd_row( $smd_draft->ID ), $smd_row( $smd_group->ID ) );
	$smd_refuse = $smd_arranger->save( $smd_bad );
	smd_check( 'an arrangement with a circle is refused and writes nothing at all', TreePlan::LOOP === $smd_refuse->error && array( $smd_row( $smd_history->ID ), $smd_row( $smd_draft->ID ), $smd_row( $smd_group->ID ) ) === $smd_mid );

	$smd_arranger->save( $smd_arrangement( false ) );
	smd_check( 'and the swap is put back', (int) $smd_row( $smd_history->ID )['menu_order'] < (int) $smd_row( $smd_draft->ID )['menu_order'] );
}

echo "\nD5  The general index and the card groups\n";

// The collections of the index, read page by page as a visitor would turn them.
$smd_entries = array();
for ( $smd_number_of = 1; $smd_number_of <= 20; $smd_number_of++ ) {
	$smd_view_of = Plugin::instance()->directories->directory( 'collection', '', '', $smd_number_of );
	$smd_entries = array_merge( $smd_entries, $smd_view_of->entries );
	if ( $smd_number_of >= $smd_view_of->pages ) {
		break;
	}
}
$smd_titles = array_map( static fn( $entry ) => $entry->title, $smd_entries );
smd_check( 'the index lists the published test collections, also the one inside the group', in_array( 'SMD Test Group', $smd_titles, true ) && in_array( 'SMD Test History', $smd_titles, true ) && in_array( 'SMD Test Term List', $smd_titles, true ) );
smd_check( 'the index does not list a draft', ! in_array( 'SMD Test Draft', $smd_titles, true ) && ! in_array( 'Youth Scouting', $smd_titles, true ) );
$smd_sorted = $smd_titles;
usort( $smd_sorted, static fn( $a, $b ) => strnatcasecmp( remove_accents( $a ), remove_accents( $b ) ) );
smd_check( 'the index is in A to Z order (' . count( $smd_titles ) . ' names)', array_map( 'strtolower', $smd_sorted ) === array_map( 'strtolower', $smd_titles ) || $smd_sorted == $smd_titles ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
$smd_letters = Plugin::instance()->directories->directory( '', '', '', 1 )->letters;
$smd_expect  = $smd_letters;
usort( $smd_expect, static fn( $a, $b ) => ( '#' === (string) $a ) <=> ( '#' === (string) $b ) ?: strcmp( (string) $a, (string) $b ) );
smd_check( 'its letters run A to Z, with # (no letter) last', $smd_letters && $smd_expect === $smd_letters );
$smd_urls_ok = true;
foreach ( $smd_entries as $smd_entry ) {
	$smd_urls_ok = $smd_urls_ok && 0 === strpos( $smd_entry->url, home_url( '/explore/' ) );
}
smd_check( 'every index entry leads to a page under /explore/', $smd_urls_ok );

$smd_primary   = do_shortcode( '[sm_discovery group="primary"]' );
$smd_secondary = do_shortcode( '[sm_discovery group="secondary"]' );
smd_check( '[sm_discovery group="primary"] shows the cards put in the main group', false !== strpos( $smd_primary, 'SMD Test Term List' ) && false === strpos( $smd_primary, 'SMD Test History' ) );
smd_check( '[sm_discovery group="secondary"] shows the cards put in the second group, wherever they sit in the tree', false !== strpos( $smd_secondary, 'SMD Test History' ) && false === strpos( $smd_secondary, 'SMD Test Term List' ) );
smd_check( 'a group name that does not exist shows nothing', '' === do_shortcode( '[sm_discovery group="tertiary"]' ) );
smd_check( '[sm_discovery] alone still shows the Explore cards', false !== strpos( do_shortcode( '[sm_discovery]' ), 'Order of the Arrow' ) );

// ---------------------------------------------------------------------------------------
echo "\nD7  Lists of lodges, camps and councils open by state\n";

// The parts, on their own (no site data).
$smd_ref = static fn( int $id, string $name, int $memories, int $state ) => new EntityReference( 'council', $id, $name, 'slug-' . $id, null, $memories, null, null, null, array_filter( array( 'state' => $state ) ) );
$smd_two = array( new StateReference( 11, 'Alabama', 'alabama' ), new StateReference( 10, 'Texas', 'texas' ), new StateReference( 12, 'Utah', 'utah' ) );
$smd_few = array( $smd_ref( 1, 'Alpha', 2, 10 ), $smd_ref( 2, 'Beta', 0, 10 ), $smd_ref( 3, 'Gamma', 1, 11 ), $smd_ref( 4, 'Delta', 1, 0 ), $smd_ref( 5, 'Epsilon', 0, 99 ) );
$smd_idx = new EntityStateIndex( $smd_few, $smd_two );
smd_check( 'records are sorted into their states, by state name, with "not recorded" last; a state with no record has no group', array( 'alabama', 'texas', EntityStateIndex::NOT_RECORDED ) === array_keys( $smd_idx->groups ) );
smd_check( 'a state knows how many of its records have a memory', 1 === $smd_idx->groups['texas']->with_memories && 2 === $smd_idx->groups['texas']->total() );
smd_check( 'no state, or a state the index does not hold: "not recorded"', 2 === $smd_idx->groups[ EntityStateIndex::NOT_RECORDED ]->total() && 1 === $smd_idx->groups[ EntityStateIndex::NOT_RECORDED ]->with_memories && '' === $smd_idx->state_name( $smd_few[3] ) );
smd_check( 'the totals add up, and "not recorded" is not counted as a state', 5 === $smd_idx->total && 3 === $smd_idx->with_memories && 2 === $smd_idx->states( true ) && 'Alabama' === $smd_idx->state_name( $smd_few[2] ) );

$smd_many_refs = array();
for ( $smd_i = 1; $smd_i <= 60; $smd_i++ ) {
	$smd_many_refs[] = $smd_ref( $smd_i, sprintf( 'Council %03d', $smd_i ), $smd_i <= 50 ? 1 : 0, 10 );
}
$smd_dir = new EntityDirectoryPage( $smd_many_refs, '', '', false, 1 );
smd_check( 'a list leaves out the ones with no memories unless asked, and says how many it left out', 50 === $smd_dir->matching && 10 === $smd_dir->left_out() && 2 === $smd_dir->pages && $smd_dir->long );
$smd_dir = new EntityDirectoryPage( $smd_many_refs, '', '', true, 1 );
smd_check( 'asked for, they are listed too', 60 === $smd_dir->matching && 0 === $smd_dir->left_out() && 10 === $smd_dir->without );
$smd_dir = new EntityDirectoryPage( array_slice( $smd_many_refs, 0, 5 ), '', '', false, 1 );
smd_check( 'a list that fits on one page is not "long" (no letter row, no page links)', ! $smd_dir->long && 1 === $smd_dir->pages );
$smd_dir = new EntityDirectoryPage( $smd_many_refs, 'council 05', '', false, 1 );
smd_check( 'the words typed narrow both the list and the number left out', 1 === $smd_dir->matching && 9 === $smd_dir->left_out() );

$smd_default = CollectionDefinition::from_array( array( 'type' => CollectionType::ENTITY_DIRECTORY, 'entity_type' => 'lodge' ), Config::entity_type_names() );
$smd_off     = CollectionDefinition::from_array( array( 'type' => CollectionType::ENTITY_DIRECTORY, 'entity_type' => 'lodge', 'by_state' => '0', 'hide_without_memories' => '0', 'parent_id' => 5 ), Config::entity_type_names() );
$smd_off_top = CollectionDefinition::from_array( array( 'type' => CollectionType::ENTITY_DIRECTORY, 'entity_type' => 'lodge', 'by_state' => '0' ), Config::entity_type_names() );
smd_check( 'a list with nothing stored for the two new settings: by state, without the ones with no memories', $smd_default->by_state && $smd_default->hide_without_memories );
smd_check( 'both settings can be switched off (on a list that sits under a parent)', ! $smd_off->by_state && ! $smd_off->hide_without_memories );
smd_check( 'a list with no parent is never one A to Z list, whatever is stored: it opens in groups', $smd_off_top->by_state && Presentation::GROUPED_DIRECTORY === $smd_off_top->presentation && Presentation::ALPHABETICAL_DIRECTORY === $smd_off->presentation );
// The settings on the edit screen (contract 5.8 and the corrective brief, C2.1 and C2.4).
$smd_get_field = static fn( string $key ) => function_exists( 'acf_get_field' ) ? acf_get_field( $key ) : null;
$smd_shown_as  = $smd_get_field( 'field_smd_presentation' );
smd_check(
	'"How this collection is shown" offers the seven ways, in these words',
	is_array( $smd_shown_as ) && 'How this collection is shown' === $smd_shown_as['label'] && array(
		'navigation_grid'        => 'Cards for the collections under it',
		'grouped_directory'      => 'Names in groups',
		'historical_entity'      => 'One subject\'s own page',
		'event_series'           => 'Editions of an event',
		'content_listing'        => 'A list of memories',
		'alphabetical_directory' => 'A to Z list',
		'mixed_collection'       => 'Cards and memories together',
	) === $smd_shown_as['choices'],
	wp_json_encode( $smd_shown_as['choices'] ?? null )
);
$smd_when = $smd_get_field( 'field_smd_when_empty' );
smd_check( '"When it has no memories" offers "Hide it" (first) and "Show this even while it is empty"', is_array( $smd_when ) && array( 'hide' => 'Hide it', 'show' => 'Show this even while it is empty' ) === $smd_when['choices'] && 'hide' === $smd_when['default_value'], wp_json_encode( $smd_when['choices'] ?? null ) );
$smd_missing = array();
foreach ( array( 'field_smd_source', 'field_smd_group_by', 'field_smd_group_order', 'field_smd_group_manual', 'field_smd_condition_1', 'field_smd_condition_1_has', 'field_smd_condition_2', 'field_smd_condition_3', 'field_smd_condition_3_has', 'field_smd_featured', 'field_smd_directory_link', 'field_smd_search_box' ) as $smd_field_key ) {
	if ( ! is_array( $smd_get_field( $smd_field_key ) ) ) {
		$smd_missing[] = $smd_field_key;
	}
}
smd_check( 'the kind of names, the grouping, its order, three conditions, featured, the link and the search box are settings on the screen', array() === $smd_missing, implode( ', ', $smd_missing ) );
smd_check( 'the older switches are gone from the screen (their stored values are still read)', ! $smd_get_field( 'field_smd_collection_type' ) && ! $smd_get_field( 'field_smd_list_by_state' ) && ! $smd_get_field( 'field_smd_hide_without_memories' ) && ! $smd_get_field( 'field_smd_hide_empty_terms' ) );
$smd_rules = new CollectionFieldRules( new CollectionRepository( new CollectionMeta( $smd_taxonomies ) ), new ScoutingFormsEntityAdapter(), new WordPressSubjectTermProvider( $smd_taxonomies ), Plugin::instance()->members, Plugin::instance()->groupings );
smd_check( '"Group the names by" offers only what the site holds: state, period, active today; never region, programme or kind of organisation', array( 'state', 'period', 'active_status' ) === array_keys( $smd_rules->group_by_choices() ), wp_json_encode( $smd_rules->group_by_choices() ) );
smd_check( 'no button, action or code makes a ready set of collections any more', ! has_action( 'admin_post_smd_add_starter_collections' ) && ! class_exists( 'ScoutingMemories\Discovery\Application\Collection\StarterCollections' ) && ! file_exists( SMD_DIR . 'config/default-collections.php' ) );
smd_check( 'WordPress knows the address of a state\'s page and of a group\'s page', '4' === get_option( RewriteRegistration::VERSION_OPTION ) && (bool) preg_grep( '#/state/#', array_keys( (array) get_option( 'rewrite_rules' ) ) ) && (bool) preg_grep( '#/group/#', array_keys( (array) get_option( 'rewrite_rules' ) ) ), (string) get_option( RewriteRegistration::VERSION_OPTION ) );

// What may not be saved, in the words shown beside the field.
$smd_refusal = $smd_rules->presentation_problem( Presentation::ALPHABETICAL_DIRECTORY, 0, 'lodge' );
smd_check( 'an A to Z list for a collection with no parent is refused with a plain sentence', '' !== $smd_refusal && false !== strpos( $smd_refusal, 'A to Z list' ), $smd_refusal );
smd_check( '... and allowed for a collection that sits under another one', '' === $smd_rules->presentation_problem( Presentation::ALPHABETICAL_DIRECTORY, 5, 'lodge' ) );
smd_check( 'names in groups with no kind of names is refused', '' !== $smd_rules->presentation_problem( Presentation::GROUPED_DIRECTORY, 0, '' ) );
smd_check( 'states have nothing to be grouped by: "Names in groups" is refused for them, "A to Z list" under a parent is not', '' !== $smd_rules->presentation_problem( Presentation::GROUPED_DIRECTORY, 5, 'state' ) && '' === $smd_rules->presentation_problem( Presentation::ALPHABETICAL_DIRECTORY, 5, 'state' ) );
smd_check( 'a way of grouping the site does not hold (region) is refused; state, period and active today are not', '' !== $smd_rules->group_by_problem( 'region', 'council' ) && '' === $smd_rules->group_by_problem( 'state', 'council' ) && '' === $smd_rules->group_by_problem( 'period', 'camp' ) && '' === $smd_rules->group_by_problem( 'active_status', 'lodge' ) );

// The domain rules of the ways of grouping, on names made here.
$smd_named  = static fn( int $id, string $name, ?int $start, ?int $end, ?bool $active ) => new EntityReference( 'council', $id, $name, 'slug-' . $id, null, 1, $start, $end, $active, array() );
$smd_groups = ( new PeriodGrouping( 2026 ) )->groups( array( $smd_named( 1, 'Long', 1915, 1962, false ), $smd_named( 2, 'Still here', 2008, null, true ), $smd_named( 3, 'No years', null, null, null ), $smd_named( 4, 'End only', null, 1931, false ) ) );
smd_check( 'period: a name is in every decade it spans (1915 to 1962 = six decades); "Years not recorded" is last', array( '1910s', '1920s', '1930s', '1940s', '1950s', '1960s', '2000s', '2010s', '2020s', 'not-recorded' ) === array_map( 'strval', array_keys( $smd_groups ) ) && 1 === $smd_groups['1940s']->total(), wp_json_encode( array_keys( $smd_groups ) ) );
smd_check( 'period: still active with no end year runs to this year; an end year alone is that one decade', isset( $smd_groups['2020s'], $smd_groups['1930s'], $smd_groups['not-recorded'] ) && 'Still here' === $smd_groups['2020s']->records[0]->display_name && array( 'Long', 'End only' ) === array_map( static fn( $r ) => $r->display_name, $smd_groups['1930s']->records ) && $smd_groups['not-recorded']->unknown && 'Years not recorded' === $smd_groups['not-recorded']->label, wp_json_encode( array_map( static fn( $r ) => $r->display_name, $smd_groups['1930s']->records ?? array() ) ) );
$smd_status = ( new ActiveStatusGrouping() )->groups( array( $smd_named( 1, 'A', 1920, null, true ), $smd_named( 2, 'B', 1920, 1950, false ), $smd_named( 3, 'C', null, null, null ) ) );
smd_check( 'active or not: "Active today", "No longer active", and the ones not recorded last', array( 'Active today', 'No longer active' ) === array_slice( array_values( array_map( static fn( $g ) => $g->label, $smd_status ) ), 0, 2 ) && 3 === count( $smd_status ) && end( $smd_status )->unknown, wp_json_encode( array_values( array_map( static fn( $g ) => $g->label, $smd_status ) ) ) );

// On the site: the three lists of names made before the setting existed (nothing stored for
// it: they open in groups by state), against numbers counted here straight from the index.
$smd_pages    = ( new ReflectionProperty( Plugin::instance()->controller, 'pages' ) )->getValue( Plugin::instance()->controller );
$smd_build    = static fn( WP_Post $post, array $with = array() ) => $smd_pages->build(
	new PageRequest( $post, (string) ( $with['type'] ?? '' ), (int) ( $with['id'] ?? 0 ), (string) ( $with['category'] ?? '' ), 1, (string) ( $with['q'] ?? '' ), '', ! empty( $with['all'] ), '', (string) ( $with['state'] ?? '' ), (string) ( $with['group'] ?? '' ) )
);
$smd_number   = static fn( string $label ): int => (int) str_replace( ',', '', (string) strtok( $label, ' ' ) );
$smd_labels   = static fn( array $crumbs ): array => array_map( static fn( $crumb ) => $crumb->label, $crumbs );
$smd_counted  = static fn( int $count, array $words ): string => number_format_i18n( $count ) . ' ' . ( 1 === $count ? $words['one'] : $words['many'] );
$smd_memories = static fn( int $count ): string => $count < 1 ? 'No memories yet' : number_format_i18n( $count ) . ( 1 === $count ? ' memory' : ' memories' );
// Forgets what one page view remembers, after a setting was changed by the test.
$smd_fresh = static function (): void {
	foreach ( array( 'tallies', 'members', 'whole' ) as $smd_kept ) {
		( new ReflectionProperty( Plugin::instance()->members, $smd_kept ) )->setValue( Plugin::instance()->members, array() );
	}
	// As a press of Update would: every remembered number is forgotten.
	$smd_listening = smd_listener( 'shutdown', CountInvalidation::class );
	if ( $smd_listening ) {
		$smd_listening->on_tree_saved();
	}
};
// How many public memories a set of index rows opens together, each once.
$smd_distinct = static function ( array $rows ): int {
	$seen = array();
	foreach ( $rows as $row ) {
		$seen += array_fill_keys( $row['posts'], true );
	}
	return count( $seen );
};
$smd_starter  = array();

foreach ( array( 'council', 'lodge', 'camp' ) as $smd_type ) {
	$smd_post = smd_test_starter_list( $smd_type );
	if ( ! $smd_post || 'publish' !== $smd_post->post_status ) {
		echo 'skip the list of ' . $smd_type . "s: its collection is not published on this site\n";
		continue;
	}
	$smd_starter[ $smd_type ] = $smd_post;
	$smd_facts                = smd_test_index_facts( $smd_type );
	$smd_words                = Config::entity_types()[ $smd_type ];
	$smd_many                 = $smd_words['many'];

	// The first page: one card for each state with memories.
	$smd_first = $smd_build( $smd_post );
	$smd_names = 0;
	$smd_wrong = array();
	$smd_urls  = true;
	foreach ( $smd_first->group_cards as $smd_card ) {
		$smd_state_name = 'State not recorded' === $smd_card->title ? '' : $smd_card->title;
		$smd_in_state   = $smd_facts['by_state'][ $smd_state_name ] ?? array( 'with' => -1, 'memories' => -1 );
		$smd_names     += $smd_number( $smd_card->subtitle );
		if ( $smd_memories( $smd_in_state['memories'] ) !== $smd_card->count_label || $smd_counted( $smd_in_state['with'], $smd_words ) !== $smd_card->subtitle ) {
			$smd_wrong[] = $smd_card->title . ': ' . $smd_card->count_label . ' / ' . $smd_card->subtitle . ' (counted here: ' . $smd_in_state['memories'] . ' / ' . $smd_in_state['with'] . ')';
		}
		$smd_urls = $smd_urls && $smd_in_state['memories'] > 0 && 1 === preg_match( '#/(state/[a-z0-9-]+|entity/' . $smd_type . '/\d+)/$#', $smd_card->url );
	}
	smd_check( $smd_many . ': the first page lists no ' . $smd_words['one'] . ' at all, only groups (the states)', null === $smd_first->directory && array() === $smd_first->entity_cards && array() !== $smd_first->group_cards && 'By state' === $smd_first->group_label, $smd_first->group_label );
	smd_check( $smd_many . ': every state card says how many memories it opens (each memory once) and from how many ' . $smd_many, array() === $smd_wrong, implode( '; ', array_slice( $smd_wrong, 0, 3 ) ) );
	smd_check( $smd_many . ': the ' . $smd_many . ' on the cards add up to the ' . $smd_facts['with'] . ' that have memories', $smd_facts['with'] === $smd_names, (string) $smd_names );
	smd_check( $smd_many . ': one card for each of the ' . $smd_facts['states'] . ' states with memories' . ( $smd_facts['none'] ? ', and "State not recorded" last' : ', and no "State not recorded" card' ), count( $smd_first->group_cards ) === $smd_facts['states'] + ( $smd_facts['none'] ? 1 : 0 ) && ( 'State not recorded' === end( $smd_first->group_cards )->title ) === ( $smd_facts['none'] > 0 ), (string) count( $smd_first->group_cards ) );
	smd_check( $smd_many . ': every card leads on (to the state\'s page, or straight to the one ' . $smd_words['one'] . ' of a state that has only one) and opens at least one memory', $smd_urls );
	$smd_want = sprintf( '%s from %s, in %s states.', $smd_memories( $smd_facts['memories'] ), $smd_counted( $smd_facts['with'], $smd_words ), number_format_i18n( $smd_facts['states'] ) );
	smd_check( $smd_many . ': the line under the heading says "' . $smd_want . '"', $smd_want === $smd_first->list_summary, $smd_first->list_summary );
	smd_check( $smd_many . ': the card on the Explore page says the same number of memories, never a number of names on record', $smd_memories( $smd_facts['memories'] ) === Plugin::instance()->cards->for_collection( $smd_post )->count_label, Plugin::instance()->cards->for_collection( $smd_post )->count_label );

	// One state's page: the state with the most.
	$smd_big   = $smd_facts['biggest'];
	$smd_in    = $smd_facts['by_state'][ $smd_big ];
	$smd_rest  = $smd_in['total'] - $smd_in['with'];
	$smd_state = $smd_build( $smd_post, array( 'state' => sanitize_title( $smd_big ) ) );
	$smd_empty = array_filter( $smd_state ? $smd_state->entity_cards : array(), static fn( $card ) => 'No memories yet' === $card->count_label );
	smd_check( $smd_many . ' in ' . $smd_big . ': the heading and the trail (Explore, the collection, the state)', $smd_state && ucfirst( $smd_many ) . ' in ' . $smd_big === $smd_state->heading && array( $smd_post->post_title, $smd_big ) === array_slice( $smd_labels( $smd_state->breadcrumbs ), -2 ) && 'Explore' === $smd_state->breadcrumbs[0]->label && ! $smd_state->breadcrumbs[ count( $smd_state->breadcrumbs ) - 2 ]->is_current(), $smd_state ? $smd_state->heading : 'not found' );
	smd_check( $smd_many . ' in ' . $smd_big . ': the ' . $smd_in['with'] . ' with memories are listed, and none without', $smd_state && $smd_in['with'] === $smd_state->directory->matching && array() === $smd_empty && array() === $smd_state->group_cards );
	$smd_want = sprintf( '%s from %s in %s.', $smd_memories( $smd_in['memories'] ), $smd_counted( $smd_in['with'], $smd_words ), $smd_big );
	smd_check( $smd_many . ' in ' . $smd_big . ': the line says "' . $smd_want . '"', $smd_state && $smd_want === $smd_state->list_summary, $smd_state ? $smd_state->list_summary : '' );
	smd_check( $smd_many . ' in ' . $smd_big . ': the letter row and the page links show only when the list is longer than one page', $smd_state && ( $smd_in['with'] > EntityDirectoryPage::PER_PAGE ) === $smd_state->directory->long );
	if ( $smd_rest > 0 ) {
		$smd_want = sprintf( '%s more %s in %s %s nothing saved yet.', number_format_i18n( $smd_rest ), 1 === $smd_rest ? $smd_words['one'] : $smd_many, $smd_big, 1 === $smd_rest ? 'has' : 'have' );
		smd_check( $smd_many . ' in ' . $smd_big . ': the line under the list says "' . $smd_want . '" and offers to show them', $smd_state && $smd_want === $smd_state->more_line && in_array( $smd_state->more_link, array( 'Show them too', 'Show it too' ), true ) && false !== strpos( $smd_state->more_url, 'smd_all=1' ), $smd_state ? $smd_state->more_line : '' );
		$smd_all = $smd_build( $smd_post, array( 'state' => sanitize_title( $smd_big ), 'all' => true ) );
		smd_check( $smd_many . ' in ' . $smd_big . ': shown too, the list holds all ' . $smd_in['total'] . ', and a link leads back', $smd_all && $smd_in['total'] === $smd_all->directory->matching && $smd_all->list_with_empty && in_array( $smd_all->more_link, array( 'Leave them out', 'Leave it out' ), true ) && $smd_state->url === $smd_all->more_url );
	}

	// A search from the first page looks in every state and names each one's state.
	$smd_known = null;
	foreach ( smd_test_index_rows( $smd_type ) as $smd_row_of ) {
		if ( $smd_row_of['state'] === $smd_big && $smd_row_of['memories'] > 0 ) {
			$smd_known = $smd_row_of;
			break;
		}
	}
	$smd_typed = trim( (string) strtok( $smd_known['name'], '(' ) );
	$smd_found = $smd_build( $smd_post, array( 'q' => $smd_typed ) );
	$smd_hit   = array_values( array_filter( $smd_found->entity_cards, static fn( $card ) => $card->title === $smd_known['name'] ) );
	$smd_stray = array_filter( $smd_found->entity_cards, static fn( $card ) => false === stripos( $card->title, $smd_typed ) || 'No memories yet' === $card->count_label );
	smd_check( $smd_many . ': a search from the first page finds "' . $smd_typed . '", names its state, and shows only matches with memories', $smd_hit && 0 === strpos( $smd_hit[0]->subtitle, $smd_big ) && array() === $smd_stray && array() === $smd_found->group_cards );
	smd_check( $smd_many . ': the search result\'s trail leads back to the groups', array( $smd_post->post_title, 'Search' ) === array_slice( $smd_labels( $smd_found->breadcrumbs ), -2 ) && 'Explore' === $smd_found->breadcrumbs[0]->label && get_permalink( $smd_post ) === $smd_found->breadcrumbs[ count( $smd_found->breadcrumbs ) - 2 ]->url );
	smd_check( $smd_many . ': the number on the card of "' . $smd_known['name'] . '" is its public memories counted here (' . $smd_known['memories'] . ')', $smd_hit && $smd_memories( $smd_known['memories'] ) === $smd_hit[0]->count_label, $smd_hit ? $smd_hit[0]->count_label : '' );

	// A state where nothing has a memory yet, when the index has one: no card, but its address answers.
	foreach ( $smd_facts['by_state'] as $smd_name => $smd_numbers ) {
		if ( '' !== $smd_name && 0 === $smd_numbers['with'] ) {
			$smd_bare = $smd_build( $smd_post, array( 'state' => sanitize_title( $smd_name ) ) );
			smd_check( $smd_many . ' in ' . $smd_name . ' (none has a memory): no card on the first page, and its own address says so in one sentence and offers to show them', ! in_array( $smd_name, array_map( static fn( $card ) => $card->title, $smd_first->group_cards ), true ) && $smd_bare && array() === $smd_bare->entity_cards && 'No ' . $smd_words['one'] . ' in ' . $smd_name . ' has a memory yet.' === $smd_bare->list_empty && in_array( $smd_bare->more_link, array( 'Show them', 'Show it' ), true ), $smd_bare ? $smd_bare->list_empty : 'not found' );
			break;
		}
	}

	smd_check( $smd_many . ': a state the list has nothing under, a state with a category, and a "group" address on a list by state are "not found"', null === $smd_build( $smd_post, array( 'state' => 'no-such-state' ) ) && null === $smd_build( $smd_post, array( 'state' => sanitize_title( $smd_big ), 'category' => 'history' ) ) && null === $smd_build( $smd_post, array( 'group' => '1930s' ) ) );

	// A name's own trail goes through its state.
	$smd_one_page = $smd_build( $smd_post, array( 'type' => $smd_type, 'id' => $smd_known['id'] ) );
	smd_check( $smd_many . ': a ' . $smd_words['one'] . '\'s own page leads back to its state', $smd_one_page && array( $smd_post->post_title, $smd_big, $smd_known['name'] ) === array_slice( $smd_labels( $smd_one_page->breadcrumbs ), -3 ) && 'Explore' === $smd_one_page->breadcrumbs[0]->label && false !== strpos( $smd_one_page->breadcrumbs[ count( $smd_one_page->breadcrumbs ) - 2 ]->url, '/state/' . sanitize_title( $smd_big ) . '/' ) );

	// What the other plugins are told about this kind of name (contract 1.3.0).
	$smd_source_row = current( array_filter( $smd_api->entity_sources(), static fn( array $row ): bool => $smd_type === $row['entity_type'] ) );
	$smd_methods    = array_column( $smd_source_row['group_by'] ?? array(), null, 'method' );
	smd_check( $smd_many . ': entity_sources() says ' . $smd_facts['total'] . ' on record, ' . $smd_facts['with'] . ' with memories, ' . $smd_facts['memories'] . ' memories, in ' . $smd_facts['states'] . ' states', $smd_source_row && $smd_facts['total'] === $smd_source_row['total'] && $smd_facts['with'] === $smd_source_row['with_public_documents'] && $smd_facts['memories'] === $smd_source_row['public_documents'] && $smd_facts['states'] === ( $smd_methods['state']['groups'] ?? -1 ) && $smd_facts['with'] - $smd_facts['none'] === ( $smd_methods['state']['names_with_documents'] ?? -1 ), wp_json_encode( $smd_source_row ) );
	$smd_api_groups = array_column( $smd_api->group_counts( array( 'entity_type' => $smd_type, 'group_by' => 'state' ) ), null, 'label' );
	smd_check( $smd_many . ': group_counts() by state gives ' . $smd_big . ' ' . $smd_in['with'] . ' ' . $smd_many . ' and ' . $smd_in['memories'] . ' memories, and no group without memories', $smd_in['with'] === ( $smd_api_groups[ $smd_big ]['names_with_documents'] ?? -1 ) && $smd_in['memories'] === ( $smd_api_groups[ $smd_big ]['public_documents'] ?? -1 ) && ! array_filter( $smd_api_groups, static fn( array $row ): bool => $row['public_documents'] < 1 ), wp_json_encode( $smd_api_groups[ $smd_big ] ?? null ) );
	// Active or not, counted here.
	$smd_rows_of = smd_test_index_rows( $smd_type );
	$smd_active  = array_filter( $smd_rows_of, static fn( array $row ): bool => true === $row['active'] && $row['memories'] > 0 );
	$smd_former  = array_filter( $smd_rows_of, static fn( array $row ): bool => false === $row['active'] && $row['memories'] > 0 );
	$smd_api_two = array_column( $smd_api->group_counts( array( 'entity_type' => $smd_type, 'group_by' => 'active_status' ) ), null, 'group' );
	smd_check( $smd_many . ': group_counts() by active or not: ' . count( $smd_active ) . ' active today (' . $smd_distinct( $smd_active ) . ' memories), ' . count( $smd_former ) . ' no longer active (' . $smd_distinct( $smd_former ) . ')', count( $smd_active ) === ( $smd_api_two['active']['names_with_documents'] ?? -1 ) && $smd_distinct( $smd_active ) === ( $smd_api_two['active']['public_documents'] ?? -1 ) && count( $smd_former ) === ( $smd_api_two['former']['names_with_documents'] ?? -1 ) && $smd_distinct( $smd_former ) === ( $smd_api_two['former']['public_documents'] ?? -1 ), wp_json_encode( $smd_api_two ) );
	// One decade, counted here: every name that was active in the 1950s.
	$smd_fifties     = array_filter(
		$smd_rows_of,
		static function ( array $row ): bool {
			if ( $row['memories'] < 1 || ( null === $row['start'] && null === $row['end'] ) ) {
				return false;
			}
			$start = $row['start'] ?? $row['end'];
			$end   = $row['end'] ?? ( true === $row['active'] ? (int) gmdate( 'Y' ) : $start );
			return intdiv( $start, 10 ) * 10 <= 1950 && max( $end, $start ) >= 1950;
		}
	);
	$smd_api_decades = array_column( $smd_api->group_counts( array( 'entity_type' => $smd_type, 'group_by' => 'period' ) ), null, 'group' );
	smd_check( $smd_many . ': group_counts() by period: the 1950s hold ' . count( $smd_fifties ) . ' ' . $smd_many . ' and ' . $smd_distinct( $smd_fifties ) . ' memories', count( $smd_fifties ) === ( $smd_api_decades['1950s']['names_with_documents'] ?? -1 ) && $smd_distinct( $smd_fifties ) === ( $smd_api_decades['1950s']['public_documents'] ?? -1 ), wp_json_encode( $smd_api_decades['1950s'] ?? null ) );
}
smd_check( 'a state\'s or a group\'s address on a collection that is not names in groups is "not found"', null === $smd_build( $smd_list, array( 'state' => 'texas' ) ) && null === $smd_build( $smd_group, array( 'state' => 'texas' ) ) && null === $smd_build( $smd_group, array( 'group' => '1930s' ) ) );
smd_check( 'group_counts() answers nothing for a way of grouping the site does not hold', array() === $smd_api->group_counts( array( 'entity_type' => 'council', 'group_by' => 'region' ) ) && array() === $smd_api->group_counts( array( 'entity_type' => 'state', 'group_by' => 'state' ) ) );
smd_check( 'presentation_modes() lists the seven ways', array( 'navigation_grid', 'grouped_directory', 'historical_entity', 'event_series', 'content_listing', 'alphabetical_directory', 'mixed_collection' ) === array_column( $smd_api->presentation_modes(), 'presentation' ) );
smd_check( 'entity_sources() lists states with no way of grouping', array() === ( current( array_filter( $smd_api->entity_sources(), static fn( array $row ): bool => 'state' === $row['entity_type'] ) )['group_by'] ?? null ) );

// A page of names where nothing has a memory yet, and one with no names: one plain sentence.
// The index is stood in for here, so the site's own lists are not needed for it.
$smd_stand_in = static fn( array $records ) => new class( $records, $smd_two ) implements EntityProvider {
	public function __construct( private array $records, private array $the_states ) {}
	public function supports( string $entity_type ): bool {
		return true;
	}
	public function all( string $entity_type ): array {
		return $this->records;
	}
	public function find( string $entity_type, int $source_entry_id ): ?EntityReference {
		return null;
	}
	public function by_term( string $entity_type, int $term_id ): ?EntityReference {
		return null;
	}
	public function associations( EntityReference $entity ): array {
		return array();
	}
	public function states(): array {
		return $this->the_states;
	}
	public function of_council( string $entity_type, int $council_entry_id ): array {
		return array();
	}
};
$smd_any_post = smd_fixture( 'smd-test-lodges' ) ?? $smd_list;
foreach ( array(
	'No lodges have memories yet.' => array( $smd_ref( 1, 'Alpha', 0, 10 ), $smd_ref( 2, 'Beta', 0, 11 ) ),
	'No lodges are listed yet.'    => array(),
) as $smd_sentence => $smd_records ) {
	$smd_bare_page = new LandingPage( $smd_default, $smd_any_post, 1 );
	$smd_provider  = $smd_stand_in( $smd_records );
	( new GroupedDirectoryPage(
		$smd_provider,
		new MemberCounts( new CollectionRepository( new CollectionMeta( $smd_taxonomies ) ), new CollectionQueryService(), Plugin::instance()->wordpress, $smd_provider, new TransientCountStore() ),
		new GroupingCatalogue( $smd_provider ),
		Plugin::instance()->cards,
		Plugin::instance()->urls,
		new NameListWriter( Plugin::instance()->cards )
	) )->build( $smd_bare_page, array(), new PageRequest( $smd_any_post, '', 0, '', 1, '', '', false, '', '' ) );
	smd_check( 'a page of ' . count( $smd_records ) . ' lodges, none with a memory, says only: "' . $smd_sentence . '"', $smd_sentence === $smd_bare_page->list_empty && array() === $smd_bare_page->group_cards && array() === $smd_bare_page->entity_cards && '' === $smd_bare_page->list_summary && '' === $smd_bare_page->more_line, $smd_bare_page->list_empty . ' | ' . $smd_bare_page->list_summary );
}

// "Part of this council".
$smd_parts = smd_test_council_parts();
if ( isset( $smd_starter['council'], $smd_starter['lodge'], $smd_starter['camp'] ) && $smd_parts['with'] ) {
	$smd_council = $smd_build( $smd_starter['council'], array( 'type' => 'council', 'id' => $smd_parts['with']['id'] ) );
	$smd_shown   = array();
	$smd_led     = true;
	foreach ( $smd_council->parts as $smd_part ) {
		$smd_shown[ $smd_part['label'] ] = array_map( static fn( $card ) => $card->title, $smd_part['cards'] );
		$smd_kind                         = 'Lodges' === $smd_part['label'] ? 'lodge' : 'camp';
		foreach ( $smd_part['cards'] as $smd_card ) {
			$smd_led = $smd_led && 1 === preg_match( '#^' . preg_quote( get_permalink( $smd_starter[ $smd_kind ] ), '#' ) . 'entity/' . $smd_kind . '/\d+/$#', $smd_card->url ) && 'No memories yet' !== $smd_card->count_label;
		}
	}
	$smd_same = static function ( array $a, array $b ): bool {
		sort( $a );
		sort( $b );
		return $a === $b;
	};
	smd_check( $smd_parts['with']['name'] . ': "Part of this council" lists its lodges, then its camps, that have memories', array( 'Lodges', 'Camps' ) === array_keys( $smd_shown ) && $smd_same( $smd_shown['Lodges'], array_values( $smd_parts['with']['lodges'] ) ) && $smd_same( $smd_shown['Camps'], array_values( $smd_parts['with']['camps'] ) ), wp_json_encode( $smd_shown ) );
	smd_check( 'each of them leads to its own page in the collection that lists lodges, or camps', $smd_led );
	smd_check( 'the section is left out of one of the council\'s categories', array() === $smd_build( $smd_starter['council'], array( 'type' => 'council', 'id' => $smd_parts['with']['id'], 'category' => 'history' ) )->parts );
	if ( $smd_parts['without'] ) {
		smd_check( 'a council with no lodge or camp with memories has no such section', array() === $smd_build( $smd_starter['council'], array( 'type' => 'council', 'id' => $smd_parts['without'] ) )->parts );
	}
	$smd_a_lodge = (int) array_key_first( $smd_parts['with']['lodges'] );
	smd_check( 'a lodge\'s page has no such section', array() === $smd_build( $smd_starter['lodge'], array( 'type' => 'lodge', 'id' => $smd_a_lodge ) )->parts );

	// A type whose list is not published is left out. Nothing is unpublished for this: the
	// lists of lodges are taken out of what WordPress answers, for this one question only.
	$smd_adapter  = new ScoutingFormsEntityAdapter();
	$smd_no_lodge = static fn( $posts ) => array_values( array_filter( (array) $posts, static fn( $post ) => 'lodge' !== get_post_meta( $post->ID, CollectionMeta::ENTITY_TYPE, true ) ) );
	add_filter( 'the_posts', $smd_no_lodge );
	$smd_fewer = ( new CouncilPartsService( $smd_adapter, new CollectionRepository( new CollectionMeta( $smd_taxonomies ) ), Plugin::instance()->cards ) )->of( $smd_adapter->find( 'council', $smd_parts['with']['id'] ) );
	remove_filter( 'the_posts', $smd_no_lodge );
	smd_check( 'with no published list of lodges, the lodges are left out and the camps stay', array( 'Camps' ) === array_column( $smd_fewer, 'label' ) );

	// A camp that names several councils is a camp of each of them.
	foreach ( smd_test_index_rows( 'camp' ) as $smd_row_of ) {
		if ( count( $smd_row_of['councils'] ) > 1 ) {
			$smd_each = true;
			foreach ( $smd_row_of['councils'] as $smd_council_id ) {
				$smd_each = $smd_each && in_array( $smd_row_of['id'], array_map( static fn( $camp ) => $camp->source_entry_id, $smd_adapter->of_council( 'camp', $smd_council_id ) ), true );
			}
			smd_check( 'a camp that names ' . count( $smd_row_of['councils'] ) . ' councils is found under each of them', $smd_each );
			break;
		}
	}
} else {
	echo "skip \"Part of this council\": the three starter lists are not all published, or no council has both a lodge and a camp with memories\n";
}

// The test list of lodges (under a parent; saved the older way with both switches off).
$smd_flat = smd_fixture( 'smd-test-lodges' );
if ( $smd_flat ) {
	$smd_facts = smd_test_index_facts( 'lodge' );
	$smd_rows  = smd_test_index_rows( 'lodge' );
	$smd_words = Config::entity_types()['lodge'];
	$smd_keys  = array( CollectionMeta::LIST_BY_STATE, CollectionMeta::HIDE_WITHOUT_MEMORIES, CollectionMeta::PRESENTATION, CollectionMeta::SOURCE, CollectionMeta::GROUP_BY, CollectionMeta::GROUP_ORDER, CollectionMeta::GROUP_MANUAL, CollectionMeta::WHEN_EMPTY, CollectionMeta::CONDITION . '1', CollectionMeta::CONDITION . '1' . CollectionMeta::CONDITION_HAS, CollectionMeta::FEATURED );
	// Sets the settings named, takes away every other one of the list above, and reads the page afresh.
	$smd_set = static function ( array $meta ) use ( $smd_flat, $smd_keys, $smd_fresh ): void {
		foreach ( $smd_keys as $smd_key ) {
			if ( array_key_exists( $smd_key, $meta ) ) {
				update_post_meta( $smd_flat->ID, $smd_key, $meta[ $smd_key ] );
			} else {
				delete_post_meta( $smd_flat->ID, $smd_key );
			}
		}
		$smd_fresh();
	};
	$smd_as_made = array(
		CollectionMeta::LIST_BY_STATE         => '0',
		CollectionMeta::HIDE_WITHOUT_MEMORIES => '0',
	);
	$smd_card_of = static fn( WP_Post $post ) => Plugin::instance()->cards->for_collection( $post );
	$smd_titles  = static fn( array $cards ): array => array_map( static fn( $card ) => $card->title, $cards );

	$smd_page = $smd_build( $smd_flat );
	smd_check( 'saved the older way, both switches off: one A to Z list of all ' . number_format_i18n( $smd_facts['total'] ) . ' lodges, and nothing is offered', array() === $smd_page->group_cards && $smd_page->directory && $smd_facts['total'] === $smd_page->directory->matching && '' === $smd_page->more_line, $smd_page->directory ? (string) $smd_page->directory->matching : 'no list' );
	smd_check( '... a state\'s address is "not found", and the card says the memories (' . $smd_facts['memories'] . '), not the lodges on record', null === $smd_build( $smd_flat, array( 'state' => 'texas' ) ) && $smd_memories( $smd_facts['memories'] ) === $smd_card_of( $smd_flat )->count_label, $smd_card_of( $smd_flat )->count_label );

	$smd_set(
		array(
			CollectionMeta::LIST_BY_STATE         => '0',
			CollectionMeta::HIDE_WITHOUT_MEMORIES => '1',
		)
	);
	$smd_page = $smd_build( $smd_flat );
	smd_check( 'the older "leave out" switch on: one list of the ' . $smd_facts['with'] . ' with memories, and the rest offered', array() === $smd_page->group_cards && $smd_facts['with'] === $smd_page->directory->matching && false !== strpos( $smd_page->more_line, number_format_i18n( $smd_facts['total'] - $smd_facts['with'] ) . ' more lodges have nothing saved yet.' ), $smd_page->more_line );

	// The new settings.
	$smd_grouped = static fn( string $by, array $more = array() ): array => array_merge( array(
		CollectionMeta::PRESENTATION => Presentation::GROUPED_DIRECTORY,
		CollectionMeta::SOURCE       => 'lodge',
		CollectionMeta::GROUP_BY     => $by,
		CollectionMeta::WHEN_EMPTY   => 'hide',
	), $more );

	// By decade.
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_PERIOD ) );
	$smd_page    = $smd_build( $smd_flat );
	$smd_decades = array_values( array_filter( $smd_titles( $smd_page->group_cards ), static fn( string $title ): bool => 1 === preg_match( '/^\d{4}s$/', $title ) ) );
	$smd_sorted  = $smd_decades;
	sort( $smd_sorted );
	smd_check( 'names in groups by period: one card for each decade, earliest first, each with its own address /group/<decade>/', count( $smd_decades ) > 1 && $smd_sorted === $smd_decades && ! array_filter( $smd_page->group_cards, static fn( $card ) => ! preg_match( '#/(group/[a-z0-9-]+|entity/lodge/\d+)/$#', $card->url ) ), wp_json_encode( $smd_titles( $smd_page->group_cards ) ) . ' ' . $smd_page->group_label );
	$smd_decade = $smd_build( $smd_flat, array( 'group' => '1950s' ) );
	smd_check( 'the 1950s: the heading, the trail, and only lodges with memories', $smd_decade && 'Lodges active in the 1950s' === $smd_decade->heading && array( 'Explore', 'SMD Test Lists', 'SMD Test Lodges', '1950s' ) === $smd_labels( $smd_decade->breadcrumbs ) && $smd_decade->directory->matching > 0 && $smd_number( $smd_decade->list_summary ) > 0, $smd_decade ? $smd_decade->heading . ' | ' . implode( ' > ', $smd_labels( $smd_decade->breadcrumbs ) ) . ' | ' . $smd_decade->list_summary : 'not found' );
	smd_check( 'a decade the list has not, and a state\'s address on a list by decade, are "not found"', null === $smd_build( $smd_flat, array( 'group' => '1790s' ) ) && null === $smd_build( $smd_flat, array( 'state' => 'texas' ) ) );

	// Active or not.
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_ACTIVE ) );
	$smd_page = $smd_build( $smd_flat );
	smd_check( 'names in groups by active or not: "Active today" then "No longer active"', array( 'Active today', 'No longer active' ) === array_slice( $smd_titles( $smd_page->group_cards ), 0, 2 ), wp_json_encode( $smd_titles( $smd_page->group_cards ) ) );

	// The four orders of the groups.
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, array( CollectionMeta::GROUP_ORDER => CollectionDefinition::GROUPS_BY_COUNT ) ) );
	$smd_page   = $smd_build( $smd_flat );
	$smd_counts = array_values( array_map( static fn( $card ) => $smd_number( $card->count_label ), array_filter( $smd_page->group_cards, static fn( $card ) => 'State not recorded' !== $card->title ) ) );
	$smd_down   = $smd_counts;
	rsort( $smd_down );
	smd_check( 'order "Most memories first": the state cards go from the most memories down', $smd_counts && $smd_down === $smd_counts, wp_json_encode( array_slice( $smd_counts, 0, 6 ) ) );
	$smd_set(
		$smd_grouped(
			CollectionDefinition::GROUP_STATE,
			array(
				CollectionMeta::GROUP_ORDER  => CollectionDefinition::GROUPS_BY_HAND,
				CollectionMeta::GROUP_MANUAL => "Texas\nAlabama",
			)
		)
	);
	$smd_page = $smd_build( $smd_flat );
	smd_check( 'order "By hand" (Texas, Alabama): those two first, the others after them', array( 'Texas', 'Alabama' ) === array_slice( $smd_titles( $smd_page->group_cards ), 0, 2 ), wp_json_encode( array_slice( $smd_titles( $smd_page->group_cards ), 0, 4 ) ) );
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, array( CollectionMeta::GROUP_ORDER => CollectionDefinition::GROUPS_BY_OLDEST ) ) );
	$smd_page   = $smd_build( $smd_flat );
	$smd_oldest = array();
	foreach ( $smd_rows as $smd_row_of ) {
		if ( $smd_row_of['memories'] > 0 && null !== $smd_row_of['start'] && '' !== $smd_row_of['state'] ) {
			$smd_oldest[ $smd_row_of['state'] ] = min( $smd_oldest[ $smd_row_of['state'] ] ?? 9999, $smd_row_of['start'] );
		}
	}
	asort( $smd_oldest );
	smd_check( 'order "Oldest first": the first state card is a state of the oldest lodge with memories (' . reset( $smd_oldest ) . ')', reset( $smd_oldest ) === ( $smd_oldest[ $smd_page->group_cards[0]->title ] ?? -1 ), $smd_page->group_cards[0]->title );

	// Hide or show while empty.
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, array( CollectionMeta::WHEN_EMPTY => 'show' ) ) );
	$smd_page       = $smd_build( $smd_flat );
	$smd_all_states = count( $smd_facts['by_state'] );
	$smd_tx         = $smd_build( $smd_flat, array( 'state' => 'texas' ) );
	smd_check( '"Show this even while it is empty": a card for every state that has a lodge on record (' . $smd_all_states . '), and a state lists all of its lodges with nothing offered', $smd_all_states === count( $smd_page->group_cards ) && $smd_tx && $smd_facts['by_state']['Texas']['total'] === $smd_tx->directory->matching && '' === $smd_tx->more_line, count( $smd_page->group_cards ) . ' cards' );
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE ) );
	$smd_page = $smd_build( $smd_flat );
	smd_check( '"Hide it": only the ' . ( $smd_facts['states'] + ( $smd_facts['none'] ? 1 : 0 ) ) . ' groups with memories', $smd_facts['states'] + ( $smd_facts['none'] ? 1 : 0 ) === count( $smd_page->group_cards ), count( $smd_page->group_cards ) . ' cards' );

	// A group with a single name links straight through to it.
	$smd_single = '';
	foreach ( $smd_facts['by_state'] as $smd_name => $smd_numbers ) {
		if ( '' !== $smd_name && 1 === $smd_numbers['with'] && 1 === $smd_numbers['total'] ) {
			$smd_single = (string) $smd_name;
			break;
		}
	}
	if ( '' !== $smd_single ) {
		$smd_its_card = current( array_filter( $smd_page->group_cards, static fn( $card ) => $card->title === $smd_single ) );
		$smd_its_page = $smd_build( $smd_flat, array( 'state' => sanitize_title( $smd_single ) ) );
		smd_check( $smd_single . ' has one lodge on record, with memories: its card links straight to the lodge, and its own address sends the visitor on', $smd_its_card && 1 === preg_match( '#/entity/lodge/\d+/$#', $smd_its_card->url ) && $smd_its_page && $smd_its_card->url === $smd_its_page->redirect, ( $smd_its_card ? $smd_its_card->url : 'no card' ) . ' | ' . ( $smd_its_page ? $smd_its_page->redirect : 'not found' ) );
	} else {
		echo "skip a group with a single name: no state has exactly one lodge on record\n";
	}

	// "Only memories that have": has, has not, and inherited from the collection above.
	$smd_lodge_posts = array_values( array_unique( array_merge( array(), ...array_column( $smd_rows, 'posts' ) ) ) );
	$smd_in_history  = static fn( bool $has ): int => count( array_filter( $smd_lodge_posts, static fn( int $id ): bool => $has === has_term( 'history', 'category', $id ) ) );
	$smd_condition   = static fn( string $term, string $has ): array => array(
		CollectionMeta::CONDITION . '1' => $term,
		CollectionMeta::CONDITION . '1' . CollectionMeta::CONDITION_HAS => $has,
	);
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, $smd_condition( 'category:' . $smd_history_id, '1' ) ) );
	$smd_has = $smd_number( $smd_card_of( $smd_flat )->count_label );
	smd_check( 'condition "has History": the card and the page count only lodge memories in History (' . $smd_in_history( true ) . ')', $smd_in_history( true ) === $smd_has && $smd_has === $smd_number( $smd_build( $smd_flat )->list_summary ), $smd_has . ' / ' . $smd_build( $smd_flat )->list_summary );
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, $smd_condition( 'category:' . $smd_history_id, '0' ) ) );
	$smd_has_not = $smd_number( $smd_card_of( $smd_flat )->count_label );
	smd_check( 'condition "has not History": the other lodge memories (' . $smd_in_history( false ) . '), and the two together are all ' . $smd_facts['memories'], $smd_in_history( false ) === $smd_has_not && $smd_facts['memories'] === $smd_has + $smd_has_not, (string) $smd_has_not );
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE, $smd_condition( 'camp:0', '1' ) ) );
	$smd_with_camp = count( array_filter( $smd_lodge_posts, static fn( int $id ): bool => (bool) wp_get_object_terms( $id, 'camp', array( 'fields' => 'ids' ) ) ) );
	smd_check( 'condition "has any camp": lodge memories that also carry a camp (' . $smd_with_camp . ')', $smd_with_camp === $smd_number( $smd_card_of( $smd_flat )->count_label ), $smd_card_of( $smd_flat )->count_label );
	// The same condition on the collection above: the list under it keeps to it.
	$smd_parent = get_post( $smd_flat->post_parent );
	$smd_set( $smd_grouped( CollectionDefinition::GROUP_STATE ) );
	update_post_meta( $smd_parent->ID, CollectionMeta::CONDITION . '1', 'category:' . $smd_history_id );
	update_post_meta( $smd_parent->ID, CollectionMeta::CONDITION . '1' . CollectionMeta::CONDITION_HAS, '1' );
	$smd_fresh();
	smd_check( 'a condition on the collection above is kept to by the list under it', $smd_has === $smd_number( $smd_card_of( $smd_flat )->count_label ), $smd_card_of( $smd_flat )->count_label );
	delete_post_meta( $smd_parent->ID, CollectionMeta::CONDITION . '1' );
	delete_post_meta( $smd_parent->ID, CollectionMeta::CONDITION . '1' . CollectionMeta::CONDITION_HAS );
	$smd_set( $smd_as_made );
	smd_check( 'and the test list is as it was made', '0' === get_post_meta( $smd_flat->ID, CollectionMeta::LIST_BY_STATE, true ) && '' === (string) get_post_meta( $smd_flat->ID, CollectionMeta::PRESENTATION, true ) );

	// The collection above: every memory once, the hidden card, the featured card, the single step.
	$smd_sum = 0;
	foreach ( get_children( array( 'post_parent' => $smd_parent->ID, 'post_type' => CollectionPostType::NAME, 'post_status' => 'publish' ) ) as $smd_child ) {
		$smd_sum += Plugin::instance()->members->of_collection( $smd_child );
	}
	$smd_parent_count = Plugin::instance()->members->of_collection( $smd_parent );
	$smd_public_posts = (int) ( new WP_Query( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids', 'posts_per_page' => 1 ) ) )->found_posts;
	smd_check( 'the collection above counts each memory once: ' . $smd_parent_count . ', fewer than its cards added up (' . $smd_sum . '), and no more than the public memories of the site (' . $smd_public_posts . ')', $smd_parent_count > 0 && $smd_parent_count < $smd_sum && $smd_parent_count <= $smd_public_posts );
	$smd_page   = $smd_build( $smd_parent );
	$smd_shown  = $smd_titles( $smd_page->child_cards );
	smd_check( 'a collection with no public memory gets no card ("SMD Test Empty Hidden"); set to show while empty it does ("SMD Test Empty Shown"); both addresses answer', ! in_array( 'SMD Test Empty Hidden', $smd_shown, true ) && in_array( 'SMD Test Empty Shown', $smd_shown, true ) && $smd_build( smd_fixture( 'smd-test-empty-hidden' ) ) instanceof LandingPage && $smd_build( smd_fixture( 'smd-test-empty-shown' ) ) instanceof LandingPage, wp_json_encode( $smd_shown ) );
	$smd_step       = smd_fixture( 'smd-test-single-step' );
	$smd_step_child = smd_fixture( 'smd-test-single-step-child' );
	$smd_step_card  = current( array_filter( $smd_page->child_cards, static fn( $card ) => 'SMD Test Single Step' === $card->title ) );
	$smd_step_page  = $smd_build( $smd_step );
	smd_check( 'a card with a single card under it links straight to that one, and its own address sends the visitor on', $smd_step_card && get_permalink( $smd_step_child ) === $smd_step_card->url && $smd_step_page && get_permalink( $smd_step_child ) === $smd_step_page->redirect, ( $smd_step_card ? $smd_step_card->url : 'no card' ) . ' | ' . ( $smd_step_page ? $smd_step_page->redirect : 'not found' ) );
	smd_check( 'a collection with several cards is a page of its own (no sending on)', '' === $smd_page->redirect && count( $smd_page->child_cards ) > 1 );
	smd_check( 'the cards keep the order set for them', 'SMD Test Lodges' === $smd_shown[0], wp_json_encode( $smd_shown ) );
	update_post_meta( smd_fixture( 'smd-test-states' )->ID, CollectionMeta::FEATURED, '1' );
	$smd_fresh();
	$smd_shown = $smd_titles( $smd_build( $smd_parent )->child_cards );
	smd_check( '"Featured" puts a card first in its grid; the others keep their order', 'SMD Test States' === $smd_shown[0] && 'SMD Test Lodges' === $smd_shown[1], wp_json_encode( $smd_shown ) );
	delete_post_meta( smd_fixture( 'smd-test-states' )->ID, CollectionMeta::FEATURED );
	$smd_fresh();

	// The other ways of showing.
	$smd_states_page = $smd_build( smd_fixture( 'smd-test-states' ) );
	$smd_state_facts = current( array_filter( $smd_api->entity_sources(), static fn( array $row ): bool => 'state' === $row['entity_type'] ) );
	smd_check( 'A to Z list (states): the names with memories as one list, no groups, and the rest offered', $smd_states_page && array() === $smd_states_page->group_cards && $smd_states_page->directory && $smd_state_facts['with_public_documents'] === $smd_states_page->directory->matching && '' !== $smd_states_page->more_line, $smd_states_page && $smd_states_page->directory ? $smd_states_page->directory->matching . ' | ' . $smd_states_page->more_line : 'no list' );
	$smd_subject_page = $smd_build( smd_fixture( 'smd-test-one-subject' ) );
	smd_check( 'One subject\'s own page: the six category cards, and no list of memories on the page itself', $smd_subject_page && 6 === count( $smd_subject_page->category_cards ) && null === $smd_subject_page->memory_query, $smd_subject_page ? count( $smd_subject_page->category_cards ) . ' cards' : 'not found' );
	$smd_mixed = $smd_build( smd_fixture( 'smd-test-mixed' ) );
	smd_check( 'Cards and memories together: the cards of the collections under it, then its own memories, and no sending on', $smd_mixed && array( 'SMD Test Mixed Child' ) === $smd_titles( $smd_mixed->child_cards ) && null !== $smd_mixed->memory_query && '' === $smd_mixed->redirect, $smd_mixed ? wp_json_encode( $smd_titles( $smd_mixed->child_cards ) ) . ' ' . $smd_mixed->redirect : 'not found' );
	smd_check( '... its search box sends to the General Index for councils, and its link reads "Browse the complete A to Z list of councils"', $smd_mixed && $smd_mixed->show_search && Plugin::instance()->urls->index() === $smd_mixed->search_url && 'council' === $smd_mixed->search_kind && 'Browse the complete A to Z list of councils' === $smd_mixed->directory_words && false !== strpos( $smd_mixed->directory_url, 'smd_kind=council' ), $smd_mixed ? $smd_mixed->search_url . ' | ' . $smd_mixed->search_kind . ' | ' . $smd_mixed->directory_words . ' | ' . $smd_mixed->directory_url : '' );
	smd_check( 'a page with neither setting has neither', $smd_subject_page && '' === $smd_subject_page->search_url && '' === $smd_subject_page->directory_url );
	$smd_by_decade = $smd_build( smd_fixture( 'smd-test-camps-by-decade' ) );
	$smd_camp_rows = array_filter( smd_test_index_rows( 'camp' ), static fn( array $row ): bool => $row['memories'] > 0 );
	smd_check( 'camps by decade: the line says the memories of all camps once (' . $smd_distinct( $smd_camp_rows ) . ') though a camp is in several decades', $smd_by_decade && $smd_distinct( $smd_camp_rows ) === $smd_number( $smd_by_decade->list_summary ) && array_sum( array_map( static fn( $card ) => $smd_number( $card->count_label ), $smd_by_decade->group_cards ) ) > $smd_distinct( $smd_camp_rows ), $smd_by_decade ? $smd_by_decade->list_summary : '' );
	$smd_two_groups = $smd_build( smd_fixture( 'smd-test-councils-active' ) );
	smd_check( 'councils active or not: two cards, and each group has its own page', $smd_two_groups && array( 'Active today', 'No longer active' ) === array_slice( $smd_titles( $smd_two_groups->group_cards ), 0, 2 ) && $smd_build( smd_fixture( 'smd-test-councils-active' ), array( 'group' => 'former' ) ) instanceof LandingPage, $smd_two_groups ? wp_json_encode( $smd_titles( $smd_two_groups->group_cards ) ) : '' );

	// Remembered numbers: a change under a collection also forgets the number of the one above.
	$smd_store = ( new ReflectionProperty( Plugin::instance()->members, 'store' ) )->getValue( Plugin::instance()->members );
	$smd_store->set( $smd_parent->ID, 'smd-test-key', 7 );
	do_action( 'save_post_' . CollectionPostType::NAME, $smd_flat->ID, $smd_flat, true );
	smd_listener( 'shutdown', CountInvalidation::class )?->settle();
	smd_check( 'saving a collection forgets the remembered numbers of the collection above it too', null === $smd_store->get( $smd_parent->ID, 'smd-test-key' ) );
} else {
	echo "skip the settings: the test list of lodges is not there\n";
}

// The General Index: the complete directories.
$smd_directories = Plugin::instance()->directories;
$smd_kinds       = $smd_directories->kinds();
smd_check( 'the General Index has a directory for councils, camps, lodges, states and collections, and for no kind the site has no names of', isset( $smd_kinds['council'], $smd_kinds['camp'], $smd_kinds['lodge'], $smd_kinds['state'], $smd_kinds['collection'] ) && ! array_diff( array_keys( $smd_kinds ), array( 'council', 'camp', 'lodge', 'state', 'event', 'award', 'program', 'collection' ) ) && ! array_filter( $smd_kinds, static fn( array $kind ): bool => $kind['total'] < 1 ), wp_json_encode( array_keys( $smd_kinds ) ) );
foreach ( array( 'council', 'camp', 'lodge' ) as $smd_type ) {
	$smd_facts = smd_test_index_facts( $smd_type );
	smd_check( 'the directory of ' . $smd_type . 's lists every one on record (' . $smd_facts['total'] . '), ' . $smd_facts['with'] . ' of them with memories', $smd_facts['total'] === ( $smd_kinds[ $smd_type ]['total'] ?? -1 ) && $smd_facts['with'] === ( $smd_kinds[ $smd_type ]['with_memories'] ?? -1 ), wp_json_encode( $smd_kinds[ $smd_type ] ?? null ) );
}
$smd_view = $smd_directories->directory( 'council', '', '', 1 );
smd_check( 'a directory opens with one page of 48 names, with letters and more pages', 48 === count( $smd_view->entries ) && $smd_view->pages > 1 && in_array( 'A', $smd_view->letters, true ) && 1 === $smd_view->first_number() && 48 === $smd_view->last_number() );
$smd_bare_row = current( array_filter( smd_test_index_rows( 'council' ), static fn( array $row ): bool => 0 === $row['memories'] ) );
$smd_full_row = current( array_filter( smd_test_index_rows( 'council' ), static fn( array $row ): bool => $row['memories'] > 0 ) );
$smd_typed    = trim( (string) strtok( $smd_bare_row['name'], '(' ) );
$smd_found    = current( array_filter( $smd_directories->directory( 'council', $smd_typed, '', 1 )->entries, static fn( $entry ) => $entry->title === $smd_bare_row['name'] ) );
smd_check( 'a council with no memory is listed too, says "Nothing saved yet", and links to its own page', $smd_found && 'Council · Nothing saved yet' === $smd_found->note && 1 === preg_match( '#/entity/council/' . $smd_bare_row['id'] . '/$#', $smd_found->url ), $smd_found ? $smd_found->note . ' ' . $smd_found->url : 'not listed' );
$smd_typed = trim( (string) strtok( $smd_full_row['name'], '(' ) );
$smd_found = current( array_filter( $smd_directories->directory( '', $smd_typed, '', 1 )->entries, static fn( $entry ) => $entry->title === $smd_full_row['name'] ) );
smd_check( 'a search of all kinds finds "' . $smd_full_row['name'] . '" with its number of memories', $smd_found && 'Council · ' . $smd_memories( $smd_full_row['memories'] ) === $smd_found->note, $smd_found ? $smd_found->note : 'not found' );
$smd_letter_view = $smd_directories->directory( 'lodge', '', 'M', 1 );
smd_check( 'a first letter keeps only names that start with it; an unknown kind is "all kinds"; a page past the end is the last page', $smd_letter_view->entries && ! array_filter( $smd_letter_view->entries, static fn( $entry ) => 'M' !== $entry->letter() ) && '' === $smd_directories->directory( 'no-such-kind', '', '', 1 )->kind && $smd_view->pages === $smd_directories->directory( 'council', '', '', 99999 )->page );
if ( isset( $smd_kinds['event'] ) ) {
	$smd_events = $smd_directories->directory( 'event', '', '', 1 );
	smd_check( 'the directory of events lists the approved subjects of the event fields, each with its memories or "Nothing saved yet"', $smd_events->entries && ! array_filter( $smd_events->entries, static fn( $entry ) => 0 !== strpos( $entry->note, 'Event · ' ) ), $smd_events->entries ? $smd_events->entries[0]->note : 'none' );
}

// Contract 1.3.0: a tree of drafts, parents first, and what is refused.
wp_set_current_user( $smd_admin->ID );
$smd_repo     = new CollectionRepository( new CollectionMeta( $smd_taxonomies, new ScoutingFormsEntityAdapter() ) );
$smd_draft_of = static function ( array $fields ) use ( $smd_api ): array {
	$answer = $smd_api->create_draft_collection(
		array_merge(
			array(
				'schema'               => 'sm-hds/collection-recommendation/1',
				'description'          => 'Made by the tests. Safe to delete.',
				'collection_type'      => CollectionType::NAVIGATION,
				'placement'            => 'nested',
				'parent_collection_id' => 0,
				'source'               => array(),
			),
			$fields
		)
	);
	if ( ! empty( $answer['collection_id'] ) ) {
		update_post_meta( (int) $answer['collection_id'], '_smd_test_fixture', '1' );
	}
	return $answer;
};
$smd_top     = $smd_draft_of( array( 'title' => 'SMD Click Councils', 'placement' => 'primary', 'presentation' => 'navigation_grid', 'search_box' => true, 'directory_link' => true, 'featured' => true, 'source' => array( 'entity_type' => 'council' ) ) );
$smd_top_id  = (int) ( $smd_top['collection_id'] ?? 0 );
$smd_kid     = $smd_draft_of(
	array(
		'title'                => 'SMD Click Councils by State',
		'placement'            => 'grouping',
		'parent_collection_id' => $smd_top_id,
		'collection_type'      => CollectionType::ENTITY_DIRECTORY,
		'presentation'         => 'grouped_directory',
		'when_empty'           => 'show',
		'source'               => array(
			'entity_type' => 'council',
			'group_by'    => 'state',
			'group_order' => 'count',
			'conditions'  => array(
				array( 'taxonomy' => 'camp', 'slug' => '*', 'has' => false ),
				array( 'taxonomy' => 'category', 'slug' => 'history', 'has' => true ),
				array( 'taxonomy' => 'category', 'slug' => 'no-such-category', 'has' => true ),
			),
		),
	)
);
$smd_kid_id  = (int) ( $smd_kid['collection_id'] ?? 0 );
$smd_kid_def = $smd_kid_id ? $smd_repo->find( $smd_kid_id ) : null;
smd_check( 'a tree of drafts made parents first: both are drafts, the second sits under the first', ! empty( $smd_top['ok'] ) && ! empty( $smd_kid['ok'] ) && 'draft' === get_post_status( $smd_top_id ) && 'draft' === get_post_status( $smd_kid_id ) && $smd_top_id === (int) wp_get_post_parent_id( $smd_kid_id ), wp_json_encode( array( $smd_top, $smd_kid ) ) );
smd_check( 'the draft keeps the way of showing, the grouping, its order, "show while empty" and the conditions', $smd_kid_def && Presentation::GROUPED_DIRECTORY === $smd_kid_def->presentation && 'council' === $smd_kid_def->source && 'state' === $smd_kid_def->group_by && 'count' === $smd_kid_def->group_order && $smd_kid_def->show_when_empty && 2 === count( $smd_kid_def->conditions ), $smd_kid_def ? wp_json_encode( array( $smd_kid_def->presentation, $smd_kid_def->source, $smd_kid_def->group_by, $smd_kid_def->group_order, $smd_kid_def->show_when_empty, $smd_kid_def->conditions ) ) : 'not made' );
smd_check( 'a condition on a term that does not exist is left out and reported in skipped_terms, not guessed', in_array( array( 'taxonomy' => 'category', 'slug' => 'no-such-category' ), (array) ( $smd_kid['skipped_terms'] ?? array() ), false ), wp_json_encode( $smd_kid['skipped_terms'] ?? null ) );
$smd_top_def = $smd_top_id ? $smd_repo->find( $smd_top_id ) : null;
smd_check( 'the first keeps featured, the search box, the link and the kind of names', $smd_top_def && $smd_top_def->featured && $smd_top_def->search_box && $smd_top_def->directory_link && 'council' === $smd_top_def->source && Presentation::NAVIGATION_GRID === $smd_top_def->presentation );
$smd_listed = current( array_filter( $smd_api->collections( array( 'status' => 'draft' ) ), static fn( array $row ): bool => $smd_kid_id === $row['collection_id'] ) );
smd_check( 'collections() gives the draft back with its presentation, group_by and conditions', $smd_listed && 'grouped_directory' === $smd_listed['presentation'] && 'state' === ( $smd_listed['source']['group_by'] ?? '' ) && array( array( 'taxonomy' => 'camp', 'slug' => '*', 'has' => false ), array( 'taxonomy' => 'category', 'slug' => 'history', 'has' => true ) ) === ( $smd_listed['source']['conditions'] ?? null ), wp_json_encode( $smd_listed ) );
$smd_count_all = static fn(): int => count( get_posts( array( 'post_type' => CollectionPostType::NAME, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
$smd_before    = $smd_count_all();
$smd_directory = array( 'collection_type' => CollectionType::ENTITY_DIRECTORY );
$smd_refused   = array(
	'an A to Z list as a primary card'            => $smd_directory + array( 'title' => 'SMD Click Refused 1', 'placement' => 'primary', 'presentation' => 'alphabetical_directory', 'source' => array( 'entity_type' => 'council' ) ),
	'an A to Z list with no parent'               => $smd_directory + array( 'title' => 'SMD Click Refused 2', 'presentation' => 'alphabetical_directory', 'source' => array( 'entity_type' => 'council' ) ),
	'grouping by region (not held)'               => $smd_directory + array( 'title' => 'SMD Click Refused 3', 'presentation' => 'grouped_directory', 'source' => array( 'entity_type' => 'council', 'group_by' => 'region' ) ),
	'states in groups (nothing to group them by)' => $smd_directory + array( 'title' => 'SMD Click Refused 4', 'parent_collection_id' => $smd_top_id, 'presentation' => 'grouped_directory', 'source' => array( 'entity_type' => 'state' ) ),
	'a way of showing that does not exist'        => array( 'title' => 'SMD Click Refused 5', 'presentation' => 'carousel' ),
);
foreach ( $smd_refused as $smd_what => $smd_fields ) {
	$smd_answer = $smd_draft_of( $smd_fields );
	smd_check( 'refused as invalid, with a plain sentence: ' . $smd_what, false === $smd_answer['ok'] && 'invalid' === ( $smd_answer['errors'][0]['code'] ?? '' ) && '' !== ( $smd_answer['errors'][0]['message'] ?? '' ) && empty( $smd_answer['collection_id'] ), wp_json_encode( $smd_answer ) );
}
smd_check( 'nothing was made by the refused ones', $smd_before === $smd_count_all() );
$smd_az = $smd_draft_of( $smd_directory + array( 'title' => 'SMD Click States A to Z', 'parent_collection_id' => $smd_top_id, 'presentation' => 'alphabetical_directory', 'source' => array( 'entity_type' => 'state' ) ) );
smd_check( 'an A to Z list under a parent is made (states)', ! empty( $smd_az['ok'] ) && 'draft' === get_post_status( (int) $smd_az['collection_id'] ), wp_json_encode( $smd_az ) );
$smd_old_way = $smd_draft_of( $smd_directory + array( 'title' => 'SMD Click Older Caller', 'source' => array( 'entity_type' => 'lodge' ) ) );
$smd_old_def = ! empty( $smd_old_way['ok'] ) ? $smd_repo->find( (int) $smd_old_way['collection_id'] ) : null;
smd_check( 'a 1.2.0 caller that names no way of showing still gets its list: names in groups by state', $smd_old_def && Presentation::GROUPED_DIRECTORY === $smd_old_def->presentation && 'state' === $smd_old_def->group_by, wp_json_encode( $smd_old_way ) . ( $smd_old_def ? ' ' . $smd_old_def->presentation . '/' . $smd_old_def->group_by : '' ) );
foreach ( array( $smd_az['collection_id'] ?? 0, $smd_old_way['collection_id'] ?? 0, $smd_kid_id, $smd_top_id ) as $smd_gone ) {
	if ( $smd_gone ) {
		wp_delete_post( (int) $smd_gone, true );
	}
}
wp_set_current_user( 0 );

// One name as a source (contract 5.6): a term of lodge, council or camp that exists is kept,
// and the draft is that name's own page. Only a term that is not on the site is skipped.
wp_set_current_user( $smd_admin->ID );
$smd_live_entities = ( new ReflectionProperty( Plugin::instance()->members, 'entities' ) );
foreach ( array( 'lodge', 'council', 'camp' ) as $smd_one_type ) {
	$smd_busiest = get_terms(
		array(
			'taxonomy'   => $smd_one_type,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'number'     => 1,
			'hide_empty' => true,
		)
	);
	$smd_one     = is_array( $smd_busiest ) && $smd_busiest ? $smd_busiest[0] : null;
	if ( ! $smd_one instanceof WP_Term ) {
		smd_check( 'a ' . $smd_one_type . ' term with memories is on the site', false );
		continue;
	}
	// Counted here by a plain question of the site's own, not by the plugin.
	$smd_by_hand    = new WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'has_password'   => false,
			'fields'         => 'ids',
			'posts_per_page' => 1,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => $smd_one_type,
					'terms'    => array( (int) $smd_one->term_id ),
				),
			),
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_members_access_role',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	$smd_one_count  = (int) $smd_by_hand->found_posts;
	$smd_one_source = array(
		'terms'       => array(
			array(
				'taxonomy' => $smd_one_type,
				'slug'     => $smd_one->slug,
			),
			array(
				'taxonomy' => $smd_one_type,
				'slug'     => 'smd-no-such-name',
			),
		),
		'match'       => 'any',
		'entity_type' => '',
	);
	$smd_one_made   = $smd_api->create_draft_collection(
		array(
			'schema'                => 'sm-hds/collection-recommendation/1',
			'title'                 => 'SMD Test One ' . ucfirst( $smd_one_type ),
			'description'           => 'Made by the tests. Safe to delete.',
			'placement'             => 'nested',
			'parent_collection_id'  => $smd_group->ID,
			'collection_type'       => 'curated_collection',
			'presentation'          => Presentation::HISTORICAL_ENTITY,
			'source'                => $smd_one_source,
			'show_categories'       => true,
			'inherit_parent_source' => false,
			'when_empty'            => 'hide',
			'featured'              => true,
		)
	);
	$smd_one_id     = (int) ( $smd_one_made['collection_id'] ?? 0 );
	if ( $smd_one_id ) {
		update_post_meta( $smd_one_id, '_smd_test_fixture', '1' );
	}
	$smd_one_choice = $smd_one_type . ':' . (int) $smd_one->term_id;
	smd_check(
		'a draft for one ' . $smd_one_type . ' (' . $smd_one->slug . ') keeps that term as its source, as one subject\'s own page',
		true === ( $smd_one_made['ok'] ?? false )
			&& array( $smd_one_choice ) === get_post_meta( $smd_one_id, CollectionMeta::SOURCE_TERMS, true )
			&& Presentation::HISTORICAL_ENTITY === get_post_meta( $smd_one_id, CollectionMeta::PRESENTATION, true ),
		wp_json_encode( $smd_one_made ) . ' ' . wp_json_encode( get_post_meta( $smd_one_id, CollectionMeta::SOURCE_TERMS, true ) )
	);
	smd_check(
		'only the ' . $smd_one_type . ' term that is not on the site is in skipped_terms',
		array(
			array(
				'taxonomy' => $smd_one_type,
				'slug'     => 'smd-no-such-name',
			),
		) === ( $smd_one_made['skipped_terms'] ?? null ),
		wp_json_encode( $smd_one_made['skipped_terms'] ?? null )
	);
	unset( $smd_one_source['terms'][1] );
	$smd_one_public = $smd_api->public_count( $smd_one_source );
	smd_check( 'public_count() of that one ' . $smd_one_type . ' is the number of its public memories (' . $smd_one_count . ')', $smd_one_count > 0 && $smd_one_count === $smd_one_public, (string) $smd_one_public );

	$smd_one_post = $smd_one_id ? get_post( $smd_one_id ) : null;
	if ( $smd_one_post ) {
		$smd_fresh();
		$smd_one_page  = $smd_build( $smd_one_post );
		$smd_one_cards = $smd_one_page ? array_sum( array_map( static fn( $card ) => $card->is_link() ? $smd_number( $card->count_label ) : 0, $smd_one_page->category_cards ) ) : -1;
		$smd_one_card  = Plugin::instance()->cards->for_collection( $smd_one_post );
		$smd_record    = $smd_live_entities->getValue( Plugin::instance()->members )->by_term( $smd_one_type, (int) $smd_one->term_id );
		smd_check(
			'its page shows the six category cards, and they open at least its memories (each memory is in one category or more)',
			$smd_one_page && 6 === count( $smd_one_page->category_cards ) && $smd_one_cards >= $smd_one_count,
			(string) $smd_one_cards
		);
		smd_check(
			'its card says the same number of memories',
			$smd_one_card && $smd_memories( $smd_one_count ) === $smd_one_card->count_label,
			$smd_one_card ? $smd_one_card->count_label : 'no card'
		);
		smd_check(
			'where the term stands for a record of the index, the page shows that record\'s facts',
			$smd_one_page && ( ! $smd_record || ( '' === $smd_record->years() ) === ! isset( $smd_one_page->facts['Years'] ) ),
			wp_json_encode( $smd_one_page ? $smd_one_page->facts : null )
		);
		$smd_written = $smd_api->collections(
			array(
				'status'               => 'draft',
				'parent_collection_id' => $smd_group->ID,
			)
		);
		$smd_written = array_values( array_filter( $smd_written, static fn( $row ) => $smd_one_id === $row['collection_id'] ) );
		smd_check(
			'collections() gives the term back by its taxonomy and slug',
			$smd_written && array(
				array(
					'taxonomy' => $smd_one_type,
					'slug'     => $smd_one->slug,
				),
			) === $smd_written[0]['source']['terms'],
			wp_json_encode( $smd_written[0]['source'] ?? null )
		);
		// On the edit screen a person finds the same name by typing it, and sees it by its name.
		$smd_typed  = mb_substr( $smd_record ? $smd_record->display_name : $smd_one->name, 0, 6 );
		$smd_offers = array();
		foreach ( ( new ScoutingMemories\Discovery\Infrastructure\ACF\ConditionPicker( new TaxonomyRepository(), $smd_live_entities->getValue( Plugin::instance()->members ) ) )->search( $smd_typed, false ) as $smd_offer_group ) {
			foreach ( $smd_offer_group['children'] as $smd_offer ) {
				$smd_offers[ (string) ( $smd_offer['id'] ?? '' ) ] = true;
			}
		}
		smd_check(
			'"Categories to show" offers a ' . $smd_one_type . ' by its name ("' . $smd_typed . '"), and never "Any ' . $smd_one_type . '"',
			! $smd_record || ( count( $smd_offers ) > 0 && ! isset( $smd_offers[ $smd_one_type . ':0' ] ) && ( isset( $smd_offers[ $smd_one_choice ] ) || count( $smd_offers ) > 20 ) ),
			implode( ', ', array_slice( array_keys( $smd_offers ), 0, 8 ) )
		);
		smd_check( 'the choice is kept when the collection is saved from the edit screen', array( $smd_one_choice ) === ( new TaxonomyRepository() )->clean_choices( array( $smd_one_choice, $smd_one_type . ':999999999' ) ) );
		wp_delete_post( $smd_one_id, true );
	}
}
wp_set_current_user( 0 );

// "Only memories that have" holds wherever a collection's memories are counted or listed:
// public_count(), the card, the parent's number, the list on the page. Counted here first
// by a plain question of the site's own, not by the plugin.
wp_set_current_user( $smd_admin->ID );
$smd_plain = static function ( array $clauses ): array {
	$found = new WP_Query(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'has_password'   => false,
			'fields'         => 'ids',
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'tax_query'      => array_merge( array( 'relation' => 'AND' ), $clauses ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => '_members_access_role',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	return array_map( 'intval', $found->posts );
};
$smd_any   = static fn( string $taxonomy, bool $has = true ): array => array(
	'taxonomy' => $taxonomy,
	'operator' => $has ? 'EXISTS' : 'NOT EXISTS',
);
$smd_in    = static fn( string $taxonomy, string $slug, bool $has = true ): array => array(
	'taxonomy' => $taxonomy,
	'field'    => 'slug',
	'terms'    => array( $slug ),
	'operator' => $has ? 'IN' : 'NOT IN',
);
$smd_cond  = static fn( string $taxonomy, string $slug, bool $has = true ): array => compact( 'taxonomy', 'slug', 'has' );
$smd_cases = array(
	'conditions only: any lodge, and the category Memorabilia'    => array(
		'terms'      => array(),
		'conditions' => array( $smd_cond( 'lodge', '*' ), $smd_cond( 'category', 'memorabilia' ) ),
		'plain'      => array( $smd_any( 'lodge' ), $smd_in( 'category', 'memorabilia' ) ),
	),
	'conditions only: any camp, and the category Memorabilia'     => array(
		'terms'      => array(),
		'conditions' => array( $smd_cond( 'camp', '*' ), $smd_cond( 'category', 'memorabilia' ) ),
		'plain'      => array( $smd_any( 'camp' ), $smd_in( 'category', 'memorabilia' ) ),
	),
	'a term (History) and any camp'                                => array(
		'terms'      => array( array( 'taxonomy' => 'category', 'slug' => 'history' ) ),
		'conditions' => array( $smd_cond( 'camp', '*' ) ),
		'plain'      => array( $smd_in( 'category', 'history' ), $smd_any( 'camp' ) ),
	),
	'a term (History) and NO camp ("has not")'                     => array(
		'terms'      => array( array( 'taxonomy' => 'category', 'slug' => 'history' ) ),
		'conditions' => array( $smd_cond( 'camp', '*', false ) ),
		'plain'      => array( $smd_in( 'category', 'history' ), $smd_any( 'camp', false ) ),
	),
	'any council, and NOT the category Photographs ("has not")'   => array(
		'terms'      => array(),
		'conditions' => array( $smd_cond( 'council', '*' ), $smd_cond( 'category', 'photographs', false ) ),
		'plain'      => array( $smd_any( 'council' ), $smd_in( 'category', 'photographs', false ) ),
	),
);
// A real subject with a condition, when the Taxonomy plugin's subjects are on the site (read only).
foreach ( array( 'awards-and-recognition' => 'council', 'camp-staff-memories' => 'camp' ) as $smd_subject_slug => $smd_place ) {
	if ( taxonomy_exists( 'sm_subject' ) && term_exists( $smd_subject_slug, 'sm_subject' ) ) {
		$smd_cases[ 'the subject ' . $smd_subject_slug . ' and any ' . $smd_place ] = array(
			'terms'      => array( array( 'taxonomy' => 'sm_subject', 'slug' => $smd_subject_slug ) ),
			'conditions' => array( $smd_cond( $smd_place, '*' ) ),
			'plain'      => array( array_merge( $smd_in( 'sm_subject', $smd_subject_slug ), array( 'include_children' => true ) ), $smd_any( $smd_place ) ),
		);
	}
}
$smd_case_top = $smd_api->create_draft_collection(
	array(
		'schema'               => 'sm-hds/collection-recommendation/1',
		'title'                => 'SMD Test Conditions',
		'description'          => 'Made by the tests. Safe to delete.',
		'placement'            => 'nested',
		'parent_collection_id' => $smd_group->ID,
		'collection_type'      => 'navigation',
		'presentation'         => Presentation::NAVIGATION_GRID,
		'source'               => array(),
	)
);
$smd_case_top_id = (int) ( $smd_case_top['collection_id'] ?? 0 );
if ( $smd_case_top_id ) {
	update_post_meta( $smd_case_top_id, '_smd_test_fixture', '1' );
}
smd_check( 'a draft to hold the test collections with conditions is made', $smd_case_top_id > 0, wp_json_encode( $smd_case_top ) );
$smd_case_ids = array();
$smd_case_all = array();
foreach ( $smd_cases as $smd_case_name => $smd_case ) {
	$smd_expected = $smd_plain( $smd_case['plain'] );
	sort( $smd_expected );
	$smd_case_source = array(
		'terms'       => $smd_case['terms'],
		'match'       => 'any',
		'entity_type' => '',
		'conditions'  => $smd_case['conditions'],
	);
	$smd_unnarrowed  = $smd_case['terms'] ? $smd_api->public_count( array( 'terms' => $smd_case['terms'], 'match' => 'any', 'entity_type' => '' ) ) : -1;
	$smd_answer      = $smd_api->public_count( $smd_case_source );
	smd_check(
		$smd_case_name . ': public_count() is the ' . count( $smd_expected ) . ' public memories that meet it' . ( $smd_unnarrowed >= 0 ? ' (the term alone has ' . $smd_unnarrowed . ')' : '' ),
		count( $smd_expected ) > 0 && count( $smd_expected ) === $smd_answer,
		(string) $smd_answer
	);

	$smd_case_made = $smd_api->create_draft_collection(
		array(
			'schema'                => 'sm-hds/collection-recommendation/1',
			'title'                 => 'SMD Test Condition ' . ( count( $smd_case_ids ) + 1 ),
			'description'           => 'Made by the tests. Safe to delete.',
			'placement'             => 'nested',
			'parent_collection_id'  => $smd_case_top_id,
			// With nothing picked, the kind the Analysis plugin sends is "picked by hand".
			'collection_type'       => $smd_case['terms'] ? 'taxonomy_collection' : 'curated_collection',
			'presentation'          => Presentation::CONTENT_LISTING,
			'source'                => $smd_case_source,
			'show_categories'       => false,
			'inherit_parent_source' => false,
		)
	);
	$smd_case_id   = (int) ( $smd_case_made['collection_id'] ?? 0 );
	if ( ! $smd_case_id ) {
		smd_check( $smd_case_name . ': a draft is made for it', false, wp_json_encode( $smd_case_made ) );
		continue;
	}
	update_post_meta( $smd_case_id, '_smd_test_fixture', '1' );
	$smd_case_ids[] = $smd_case_id;
	$smd_case_all  += array_fill_keys( $smd_expected, true );
	$smd_case_post  = get_post( $smd_case_id );
	$smd_given_back = array_values( array_filter( $smd_api->collections( array( 'status' => 'draft', 'parent_collection_id' => $smd_case_top_id ) ), static fn( $row ) => $smd_case_id === $row['collection_id'] ) );
	smd_check(
		$smd_case_name . ': the draft keeps the conditions as sent, and collections() gives them back',
		$smd_given_back && $smd_case['conditions'] === $smd_given_back[0]['source']['conditions'] && array() === ( $smd_case_made['skipped_terms'] ?? null ),
		wp_json_encode( $smd_given_back[0]['source']['conditions'] ?? null )
	);
	smd_check( $smd_case_name . ': public_count() of what collections() gives back is the same number', $smd_given_back && count( $smd_expected ) === $smd_api->public_count( $smd_given_back[0]['source'] ) );

	$smd_fresh();
	$smd_case_page   = $smd_build( $smd_case_post );
	$smd_case_listed = $smd_case_page && $smd_case_page->memory_query ? array_map( 'intval', Plugin::instance()->wordpress->ids( $smd_case_page->memory_query ) ) : array();
	sort( $smd_case_listed );
	smd_check(
		$smd_case_name . ': its page lists exactly those memories, and none that does not meet it',
		$smd_case_page && '' === $smd_case_page->notice && $smd_expected === $smd_case_listed,
		count( $smd_case_listed ) . ' listed; notice: ' . ( $smd_case_page ? $smd_case_page->notice : 'no page' )
	);
	smd_check(
		$smd_case_name . ': the number the page counts is the number it lists',
		$smd_case_page && $smd_case_page->memory_query && count( $smd_case_listed ) === Plugin::instance()->wordpress->count( $smd_case_page->memory_query )
	);
	$smd_case_card = Plugin::instance()->cards->for_collection( $smd_case_post );
	smd_check(
		$smd_case_name . ': its card says that number',
		$smd_case_card && $smd_memories( count( $smd_expected ) ) === $smd_case_card->count_label,
		$smd_case_card ? $smd_case_card->count_label : 'no card'
	);
}
// The category cards keep to the conditions too: switched on for the first case, each card
// counts the memories of that category that meet the conditions.
if ( $smd_case_ids ) {
	update_post_meta( $smd_case_ids[0], CollectionMeta::SHOW_CATEGORIES, '1' );
	$smd_fresh();
	$smd_with_cards = $smd_build( get_post( $smd_case_ids[0] ) );
	$smd_card_says  = array();
	foreach ( $smd_with_cards ? $smd_with_cards->category_cards : array() as $smd_category_card ) {
		$smd_card_says[ $smd_category_card->title ] = $smd_category_card->is_link() ? $smd_number( $smd_category_card->count_label ) : 0;
	}
	$smd_first_case = reset( $smd_cases );
	smd_check(
		'the category cards keep to the conditions: Memorabilia says the whole number, History only the memories that are in both',
		6 === count( $smd_card_says )
			&& count( $smd_plain( $smd_first_case['plain'] ) ) === ( $smd_card_says['Memorabilia'] ?? -1 )
			&& count( $smd_plain( array_merge( $smd_first_case['plain'], array( $smd_in( 'category', 'history' ) ) ) ) ) === ( $smd_card_says['History'] ?? -1 ),
		wp_json_encode( $smd_card_says )
	);
	update_post_meta( $smd_case_ids[0], CollectionMeta::SHOW_CATEGORIES, '0' );
}
// The parent's number: in a preview (the drafts count), the collection they sit under
// counts each memory once, however many of them hold it.
if ( count( $smd_case_ids ) > 1 && $smd_case_top_id ) {
	$smd_repo_for_parent = ( new ReflectionProperty( Plugin::instance()->members, 'collections' ) )->getValue( Plugin::instance()->members );
	$smd_repo_for_parent->show_drafts();
	$smd_fresh();
	$smd_parent_says = Plugin::instance()->members->of_collection( get_post( $smd_case_top_id ) );
	( new ReflectionProperty( $smd_repo_for_parent, 'with_drafts' ) )->setValue( $smd_repo_for_parent, false );
	$smd_fresh();
	smd_check(
		'the collection they sit under counts the ' . count( $smd_case_all ) . ' different memories that meet any of them, each once',
		count( $smd_case_all ) === $smd_parent_says,
		(string) $smd_parent_says
	);
}
foreach ( array_merge( $smd_case_ids, array( $smd_case_top_id ) ) as $smd_case_id ) {
	if ( $smd_case_id ) {
		wp_delete_post( $smd_case_id, true );
	}
}
// A source of "has not" rows alone names nothing to find memories by: it lists nothing, never the whole archive.
smd_check(
	'a source of "has not" rows alone counts nothing',
	0 === $smd_api->public_count(
		array(
			'terms'       => array(),
			'match'       => 'any',
			'entity_type' => '',
			'conditions'  => array( $smd_cond( 'camp', '*', false ) ),
		)
	)
);
wp_set_current_user( 0 );

// What a visitor sees after the walk-through of 2026-12-12: a name's page is always the six
// category cards; a list in groups and a list of memories show the collections placed
// under them; a card's picture is a file that is on the disk; no sentence is made up.
wp_set_current_user( $smd_admin->ID );
$smd_walk_make = static function ( array $with ) use ( $smd_api ): int {
	$made = $smd_api->create_draft_collection(
		array_merge(
			array(
				'schema'    => 'sm-hds/collection-recommendation/1',
				'placement' => 'nested',
			),
			$with
		)
	);
	$id   = (int) ( $made['collection_id'] ?? 0 );
	if ( $id ) {
		update_post_meta( $id, '_smd_test_fixture', '1' );
	}
	return $id;
};
$smd_walk_list = $smd_walk_make(
	array(
		'title'                => 'SMD Test Walk Lodges',
		'parent_collection_id' => $smd_group->ID,
		'collection_type'      => 'historical_entity_directory',
		'presentation'         => Presentation::GROUPED_DIRECTORY,
		'source'               => array(
			'entity_type' => 'lodge',
			'group_by'    => 'state',
		),
		'show_categories'      => false,
	)
);
$smd_walk_plain    = $smd_walk_list ? $smd_walk_make(
	array(
		'title'                => 'SMD Test Walk Plain Child',
		'parent_collection_id' => $smd_walk_list,
		'collection_type'      => 'taxonomy_collection',
		'presentation'         => Presentation::CONTENT_LISTING,
		'source'               => array( 'terms' => array( array( 'taxonomy' => 'category', 'slug' => 'history' ) ) ),
		'show_categories'      => false,
	)
) : 0;
$smd_walk_featured = $smd_walk_list ? $smd_walk_make(
	array(
		'title'                => 'SMD Test Walk Featured Child',
		'description'          => 'A sentence of its own.',
		'parent_collection_id' => $smd_walk_list,
		'collection_type'      => 'taxonomy_collection',
		'presentation'         => Presentation::CONTENT_LISTING,
		'source'               => array( 'terms' => array( array( 'taxonomy' => 'category', 'slug' => 'movies' ) ) ),
		'featured'             => true,
		'show_categories'      => false,
	)
) : 0;
$smd_walk_under    = $smd_walk_plain ? $smd_walk_make(
	array(
		'title'                => 'SMD Test Walk Under A List',
		'parent_collection_id' => $smd_walk_plain,
		'collection_type'      => 'taxonomy_collection',
		'presentation'         => Presentation::CONTENT_LISTING,
		'source'               => array( 'terms' => array( array( 'taxonomy' => 'category', 'slug' => 'memorabilia' ) ) ),
		'show_categories'      => false,
	)
) : 0;
smd_check( 'the test collections for the walk-through checks are made (drafts)', $smd_walk_list && $smd_walk_plain && $smd_walk_featured && $smd_walk_under );

if ( $smd_walk_list && $smd_walk_plain && $smd_walk_featured && $smd_walk_under ) {
	$smd_walk_repo = ( new ReflectionProperty( Plugin::instance()->members, 'collections' ) )->getValue( Plugin::instance()->members );
	$smd_walk_repo->show_drafts();
	$smd_fresh();

	// 1. A name reached through a list that does not show the category cards on its own page.
	$smd_walk_term = get_term_by( 'slug', 'kamargo_lodge_294', 'lodge' );
	$smd_walk_name = $smd_walk_term ? $smd_live_entities->getValue( Plugin::instance()->members )->by_term( 'lodge', (int) $smd_walk_term->term_id ) : null;
	smd_check( 'a lodge of the index with many memories is found to test with', (bool) $smd_walk_name );
	if ( $smd_walk_name ) {
		$smd_walk_page = $smd_build(
			get_post( $smd_walk_list ),
			array(
				'type' => 'lodge',
				'id'   => $smd_walk_name->source_entry_id,
			)
		);
		$smd_walk_says = array();
		foreach ( $smd_walk_page ? $smd_walk_page->category_cards : array() as $smd_walk_card ) {
			$smd_walk_says[ $smd_walk_card->title ] = $smd_walk_card->is_link() ? $smd_number( $smd_walk_card->count_label ) : 0;
		}
		$smd_walk_in = static fn( string $slug ): int => count(
			$smd_plain(
				array(
					array(
						'taxonomy' => 'lodge',
						'field'    => 'term_id',
						'terms'    => $smd_walk_name->terms(),
					),
					$smd_in( 'category', $slug ),
				)
			)
		);
		smd_check(
			'a name\'s page, reached through a list that shows no category cards itself, is the six category cards and not one flat list of everything',
			$smd_walk_page && 6 === count( $smd_walk_says ) && null === $smd_walk_page->memory_query && '' === $smd_walk_page->notice,
			wp_json_encode( $smd_walk_says )
		);
		smd_check( 'the name\'s page says its facts (years, council, state)', $smd_walk_page && count( $smd_walk_page->facts ) >= 2, wp_json_encode( $smd_walk_page ? $smd_walk_page->facts : null ) );
		smd_check(
			'each category card of the name says the number of its memories in that category, or "No memories yet"',
			$smd_walk_in( 'history' ) === ( $smd_walk_says['History'] ?? -1 ) && $smd_walk_in( 'memorabilia' ) === ( $smd_walk_says['Memorabilia'] ?? -1 ) && $smd_walk_in( 'oral-history' ) === ( $smd_walk_says['Oral History'] ?? -1 ),
			wp_json_encode( $smd_walk_says )
		);
		$smd_walk_open = $smd_build(
			get_post( $smd_walk_list ),
			array(
				'type'     => 'lodge',
				'id'       => $smd_walk_name->source_entry_id,
				'category' => 'memorabilia',
			)
		);
		smd_check(
			'a category card of the name opens the list of that category, with as many memories as the card said',
			$smd_walk_open && $smd_walk_open->memory_query && ! $smd_walk_open->category_cards && ( $smd_walk_says['Memorabilia'] ?? -1 ) === Plugin::instance()->wordpress->count( $smd_walk_open->memory_query )
		);
	}

	// 3. A list in groups shows the collections placed under it, above the groups, featured first.
	$smd_walk_groups = $smd_build( get_post( $smd_walk_list ) );
	$smd_walk_titles = array_map( static fn( $card ) => $card->title, $smd_walk_groups ? $smd_walk_groups->child_cards : array() );
	smd_check(
		'names in groups: the collections placed under it are cards on its page, the featured one first, and the groups are still there',
		array( 'SMD Test Walk Featured Child', 'SMD Test Walk Plain Child' ) === $smd_walk_titles && count( $smd_walk_groups->group_cards ) > 10,
		wp_json_encode( $smd_walk_titles )
	);
	$smd_walk_search = $smd_build( get_post( $smd_walk_list ), array( 'q' => 'Kamargo' ) );
	smd_check( 'names in groups: the answer to a search does not repeat those cards', $smd_walk_search && ! $smd_walk_search->child_cards );
	$smd_walk_listing = $smd_build( get_post( $smd_walk_plain ) );
	smd_check(
		'a list of memories: the collection placed under it is a card on its page, and its own memories are still listed',
		$smd_walk_listing && array( 'SMD Test Walk Under A List' ) === array_map( static fn( $card ) => $card->title, $smd_walk_listing->child_cards ) && $smd_walk_listing->memory_query
	);

	// 4. No sentence is made up for a card: without a card text there is none.
	$smd_walk_bare  = Plugin::instance()->cards->for_collection( get_post( $smd_walk_plain ) );
	$smd_walk_given = Plugin::instance()->cards->for_collection( get_post( $smd_walk_featured ) );
	smd_check( 'a collection made without a card text has no sentence on its card', $smd_walk_bare && '' === $smd_walk_bare->text && '' === get_post( $smd_walk_plain )->post_excerpt, $smd_walk_bare ? $smd_walk_bare->text : 'no card' );
	smd_check( 'a collection made with a card text shows exactly that sentence', $smd_walk_given && 'A sentence of its own.' === $smd_walk_given->text );
	$smd_walk_html = Plugin::instance()->templates->part_html( 'discovery-card', array( 'card' => $smd_walk_bare ) );
	smd_check( 'the drawn card of the first has its title and no "See what has been saved" sentence', str_contains( $smd_walk_html, 'SMD Test Walk Plain Child' ) && ! str_contains( $smd_walk_html, 'has been saved' ) );

	( new ReflectionProperty( $smd_walk_repo, 'with_drafts' ) )->setValue( $smd_walk_repo, false );
	$smd_fresh();
}
foreach ( array( $smd_walk_under, $smd_walk_featured, $smd_walk_plain, $smd_walk_list ) as $smd_walk_id ) {
	if ( $smd_walk_id ) {
		wp_delete_post( $smd_walk_id, true );
	}
}

// 2. A card's picture is a file that is on the disk (read only: the pictures already in the
// media library, some with every size here, some with the original alone, some with nothing).
$smd_pictures      = new CardPicture();
$smd_picture_ids   = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_mime_type' => 'image',
		'post_status'    => 'inherit',
		'fields'         => 'ids',
		'posts_per_page' => 400,
		'orderby'        => 'ID',
		'order'          => 'DESC',
	)
);
// The pictures chosen for the collections come first: they are the ones a visitor meets.
foreach ( get_posts( array( 'post_type' => CollectionPostType::NAME, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1 ) ) as $smd_with_picture ) {
	if ( get_post_thumbnail_id( $smd_with_picture ) ) {
		array_unshift( $smd_picture_ids, (int) get_post_thumbnail_id( $smd_with_picture ) );
	}
}
$smd_uploads       = wp_get_upload_dir();
$smd_picture_kinds = array( 'whole' => 0, 'partly' => 0, 'nothing' => 0 );
$smd_picture_wrong = array();
foreach ( array_unique( $smd_picture_ids ) as $smd_picture_id ) {
	$smd_picture_meta  = wp_get_attachment_metadata( $smd_picture_id );
	$smd_picture_main  = (string) get_attached_file( $smd_picture_id );
	$smd_picture_files = array( $smd_picture_main );
	foreach ( (array) ( $smd_picture_meta['sizes'] ?? array() ) as $smd_picture_size ) {
		$smd_picture_files[] = dirname( $smd_picture_main ) . '/' . $smd_picture_size['file'];
	}
	$smd_picture_first = ! empty( $smd_picture_meta['original_image'] ) ? (string) $smd_picture_meta['original_image'] : (string) preg_replace( '/-scaled(\.[A-Za-z0-9]+)$/', '$1', basename( $smd_picture_main ) );
	if ( basename( $smd_picture_main ) !== $smd_picture_first ) {
		$smd_picture_files[] = dirname( $smd_picture_main ) . '/' . $smd_picture_first;
	}
	$smd_picture_here = array_filter( $smd_picture_files, 'is_file' );
	$smd_picture_kind = ! $smd_picture_here ? 'nothing' : ( count( $smd_picture_here ) === count( $smd_picture_files ) ? 'whole' : 'partly' );
	++$smd_picture_kinds[ $smd_picture_kind ];
	$smd_picture_html = $smd_pictures->markup( (int) $smd_picture_id, 'block h-48 w-full object-cover' );
	if ( 'nothing' === $smd_picture_kind ) {
		if ( '' !== $smd_picture_html ) {
			$smd_picture_wrong[] = $smd_picture_id . ': a picture is drawn though no file is here';
		}
		continue;
	}
	$smd_picture_src  = preg_match( '/ src="([^"]+)"/', $smd_picture_html, $smd_found ) ? html_entity_decode( $smd_found[1] ) : '';
	$smd_picture_path = str_replace( $smd_uploads['baseurl'], $smd_uploads['basedir'], $smd_picture_src );
	if ( '' === $smd_picture_src || ! is_file( $smd_picture_path ) ) {
		$smd_picture_wrong[] = $smd_picture_id . ': the file asked for is not here (' . $smd_picture_src . ')';
	} elseif ( ! preg_match( '/ width="\d+" height="\d+"/', $smd_picture_html ) || ! str_contains( $smd_picture_html, 'loading="lazy"' ) || ! str_contains( $smd_picture_html, 'object-cover' ) ) {
		$smd_picture_wrong[] = $smd_picture_id . ': width, height, loading="lazy" or object-cover is missing';
	} elseif ( 'partly' === $smd_picture_kind && str_contains( $smd_picture_html, 'srcset' ) ) {
		$smd_picture_wrong[] = $smd_picture_id . ': other sizes are offered though some are not here';
	}
}
smd_check(
	'card pictures: of ' . array_sum( $smd_picture_kinds ) . ' pictures of the media library (' . $smd_picture_kinds['whole'] . ' with every file here, ' . $smd_picture_kinds['partly'] . ' with only some, ' . $smd_picture_kinds['nothing'] . ' with none), each card asks only for a file that is on the disk, with width, height and loading="lazy"; a picture with no file draws nothing (the letter tile)',
	! $smd_picture_wrong && array_sum( $smd_picture_kinds ) > 0,
	implode( ' | ', array_slice( $smd_picture_wrong, 0, 4 ) )
);
smd_check( 'card pictures: at least one picture whose resized copies are missing is still drawn from a file that is here (the original)', $smd_picture_kinds['partly'] > 0, wp_json_encode( $smd_picture_kinds ) );
smd_check( 'card pictures: a picture that is not there at all draws nothing', '' === $smd_pictures->markup( 0, 'x' ) && '' === $smd_pictures->markup( 999999999, 'x' ) );
wp_set_current_user( 0 );

// A preview of a tree that is not published yet (last: the switch stays on for this run).
$smd_tree_top = smd_fixture( 'smd-test-draft-tree' );
if ( $smd_tree_top ) {
	$smd_live_repo  = ( new ReflectionProperty( Plugin::instance()->members, 'collections' ) )->getValue( Plugin::instance()->members );
	$smd_live_store = ( new ReflectionProperty( Plugin::instance()->members, 'store' ) )->getValue( Plugin::instance()->members );
	$smd_public_way = Plugin::instance()->members->of_collection( $smd_tree_top );
	smd_check( 'a draft with only drafts under it opens nothing for a visitor, and has no card under it', 0 === $smd_public_way && array() === $smd_live_repo->published_children( $smd_tree_top->ID ) && ! $smd_live_repo->showing_drafts() );
	$smd_live_repo->show_drafts();
	$smd_fresh();
	$smd_previewed = Plugin::instance()->members->of_collection( $smd_tree_top );
	$smd_kids      = $smd_live_repo->published_children( $smd_tree_top->ID );
	smd_check( 'in its preview the two drafts under it show, and it counts the memories they would open (' . $smd_previewed . ')', 2 === count( $smd_kids ) && $smd_previewed > 0 && $smd_previewed >= Plugin::instance()->members->of_collection( $smd_kids[0] ), count( $smd_kids ) . ' / ' . $smd_previewed );
	smd_check( 'a number worked out for a preview is never remembered', null === $smd_live_store->get( $smd_tree_top->ID, 'members' ) );
	smd_check( 'a draft\'s address is its preview address, and a step under it is added to that', false !== strpos( Plugin::instance()->urls->collection( $smd_kids[1]->ID ), 'preview=true' ) && 1 === preg_match( '/[?&]smd_state=texas(&|$)/', Plugin::instance()->urls->state( $smd_kids[1]->ID, 'texas' ) ), Plugin::instance()->urls->state( $smd_kids[1]->ID, 'texas' ) );
	$smd_preview_card = Plugin::instance()->cards->for_collection( $smd_tree_top );
	smd_check( 'the card of the draft says that number', $smd_preview_card && $smd_memories( $smd_previewed ) === $smd_preview_card->count_label, $smd_preview_card ? $smd_preview_card->count_label : 'no card' );
}

echo "\n" . ( $GLOBALS['smd_failed'] ? 'FAILED: ' . $GLOBALS['smd_failed'] . ' check(s)' : 'All checks passed.' ) . "\n";
if ( $GLOBALS['smd_failed'] ) {
	exit( 1 );
}
