<?php
/**
 * What the index says about lodges, camps and councils, worked out here on its own: straight
 * from the Scouting Forms index and from WordPress's tags, without any class of this plugin.
 * The tests compare what the pages show with these numbers.
 *
 * It only reads. Required by tests/fixtures.php and tests/inside.test.php.
 *
 * @package ScoutingMemories\Discovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The address word of a starter collection's list type, found by the key kept on the collection. */
const SMD_TEST_STARTER_KEYS = array(
	'council' => 'council-district-troop-memories',
	'lodge'   => 'order-of-the-arrow',
	'camp'    => 'summer-camp-memories',
);

/**
 * One type's records as plain rows: id, name, memories, state (name or ''), councils (ids).
 *
 * @return array<int,array{id:int,name:string,memories:int,state:string,councils:int[]}>
 */
function smd_test_index_rows( string $type ): array {
	$repository = '\\ScoutingMemories\\Forms\\Models\\ArchiveRepository';
	$method     = array(
		'lodge'   => 'getLodges',
		'camp'    => 'getCamps',
		'council' => 'getCouncils',
	)[ $type ];

	$states = array();
	foreach ( (array) $repository::getStates() as $state ) {
		$states[ (int) $state['id'] ] = (string) $state['name'];
	}
	// The public memories under each tag, counted the public way: published, no password,
	// not limited to a role. Read straight from WordPress, with no class of this plugin.
	static $public = null;
	if ( null === $public ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test reading post ids.
		$public = array_fill_keys( array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_members_access_role' )" ) ), true );
	}
	$posts = array();
	foreach ( (array) get_terms(
		array(
			'taxonomy'   => $type,
			'hide_empty' => false,
		)
	) as $term ) {
		$posts[ (string) $term->name ] = array_values( array_filter( array_map( 'intval', (array) get_objects_in_term( (int) $term->term_id, $type ) ), static fn( int $id ): bool => isset( $public[ $id ] ) ) );
	}

	$rows = array();
	foreach ( (array) $repository::$method() as $row ) {
		$named = $row['council_id'] ?? $row['council_meta'] ?? '';
		if ( is_string( $named ) && is_serialized( $named ) ) {
			$named = unserialize( $named, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- a test reading the index's own list.
		}
		$rows[] = array(
			'id'       => (int) $row['id'],
			'name'     => trim( (string) ( $row['display_name'] ?? $row['name'] ) ),
			'memories' => count( $posts[ trim( (string) ( $row['slug'] ?? '' ) ) ] ?? array() ),
			'posts'    => $posts[ trim( (string) ( $row['slug'] ?? '' ) ) ] ?? array(),
			'start'    => preg_match( '/^(1[89]|20)\d\d$/', trim( (string) ( $row['start_date'] ?? '' ) ) ) ? (int) $row['start_date'] : null,
			'end'      => preg_match( '/^(1[89]|20)\d\d$/', trim( (string) ( $row['end_date'] ?? '' ) ) ) ? (int) $row['end_date'] : null,
			'active'   => isset( $row['active'] ) ? 'Yes' === $row['active'] : null,
			'state'    => $states[ (int) ( $row['state_id'] ?? 0 ) ] ?? '',
			'councils' => array_values( array_filter( array_map( 'intval', (array) $named ) ) ),
		);
	}
	return $rows;
}

/**
 * The numbers a list's pages must show.
 *
 * @return array{total:int,with:int,memories:int,states:int,none:int,by_state:array<string,array{with:int,total:int,memories:int}>,biggest:string}
 */
function smd_test_index_facts( string $type ): array {
	$by_state = array();
	$with     = 0;
	$none     = 0;
	$rows     = smd_test_index_rows( $type );
	$all      = array();
	$seen     = array();
	foreach ( $rows as $row ) {
		$state = $row['state'];
		if ( ! isset( $by_state[ $state ] ) ) {
			$by_state[ $state ] = array(
				'with'     => 0,
				'total'    => 0,
				'memories' => 0,
			);
			$seen[ $state ]     = array();
		}
		// Each memory once, however many names of the state lead to it.
		$all                            += array_fill_keys( $row['posts'], true );
		$seen[ $state ]                 += array_fill_keys( $row['posts'], true );
		$by_state[ $state ]['memories']  = count( $seen[ $state ] );
		++$by_state[ $state ]['total'];
		if ( $row['memories'] > 0 ) {
			++$by_state[ $state ]['with'];
			++$with;
			if ( '' === $state ) {
				++$none;
			}
		}
	}
	$states  = 0;
	$biggest = '';
	foreach ( $by_state as $state => $numbers ) {
		if ( '' !== $state && $numbers['with'] > 0 ) {
			++$states;
			if ( '' === $biggest || $numbers['with'] > $by_state[ $biggest ]['with'] ) {
				$biggest = (string) $state;
			}
		}
	}
	return array(
		'total'    => count( $rows ),
		'with'     => $with,
		'memories' => count( $all ),
		'states'   => $states,
		'none'     => $none,
		'by_state' => $by_state,
		'biggest'  => $biggest,
	);
}

/** The starter collection that lists a type (whatever its state), or null. */
function smd_test_starter_list( string $type ): ?WP_Post {
	// The published list of this kind of name that opens in groups by state (the oldest one).
	// Since the hierarchy was published, the starter collection itself is a page of cards.
	$lists = get_posts(
		array(
			'post_type'        => 'sm_collection',
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
			'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => 'smd_presentation',
					'value' => 'grouped_directory',
				),
				array(
					'key'   => 'smd_entity_type',
					'value' => $type,
				),
				array(
					'key'   => 'smd_group_by',
					'value' => 'state',
				),
				array(
					'key'     => '_smd_test_fixture',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	if ( $lists ) {
		return $lists[0];
	}
	$found = get_posts(
		array(
			'post_type'        => 'sm_collection',
			'post_status'      => 'any',
			'meta_key'         => '_smd_starter_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'       => SMD_TEST_STARTER_KEYS[ $type ], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts'      => 1,
			'suppress_filters' => true,
		)
	);
	return $found ? $found[0] : null;
}

/**
 * A council whose record is named by a lodge with memories and by a camp with memories, and
 * a council with memories that no lodge or camp with memories names.
 *
 * @return array{with:array{id:int,name:string,lodges:array<int,string>,camps:array<int,string>}|null,without:int}
 */
function smd_test_council_parts(): array {
	$parts = array();
	foreach ( array( 'lodge', 'camp' ) as $type ) {
		foreach ( smd_test_index_rows( $type ) as $row ) {
			if ( $row['memories'] < 1 ) {
				continue;
			}
			foreach ( $row['councils'] as $council ) {
				$parts[ $council ][ $type ][ $row['id'] ] = $row['name'];
			}
		}
	}
	$with    = null;
	$without = 0;
	foreach ( smd_test_index_rows( 'council' ) as $council ) {
		$own = $parts[ $council['id'] ] ?? array();
		if ( ! $with && ! empty( $own['lodge'] ) && ! empty( $own['camp'] ) ) {
			$with = array(
				'id'     => $council['id'],
				'name'   => $council['name'],
				'lodges' => $own['lodge'],
				'camps'  => $own['camp'],
			);
		}
		if ( ! $without && ! $own && $council['memories'] > 0 ) {
			$without = $council['id'];
		}
	}
	return array(
		'with'    => $with,
		'without' => $without,
	);
}
