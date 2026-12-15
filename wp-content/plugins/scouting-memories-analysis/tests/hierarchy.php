<?php
/**
 * Tests on a real site: coverage by name and the recommended hierarchy.
 *
 * Run (from the site's folder):
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/hierarchy.php
 *
 * It runs one quick scan (about a quarter of a minute). Numbers are compared with counts
 * made here by hand, straight from the WordPress tables, without any class of the plugin.
 *
 * The Taxonomy plugin and the Discovery plugin are NOT written to: for this one process
 * two stand-ins answer on their hooks. Each hands every question on to the real plugin
 * and only keeps what it is asked to make (a candidate entry, a draft rule, a draft
 * collection) in memory. The Discovery stand-in answers as shared contract 1.3.0, the
 * shape Discovery is building; the real hand-off is tried once Discovery offers it.
 *
 * Decisions and hand-written recommendations from before the tests are put back at the end.
 */

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Plugin;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'SMA_VERSION' ) ) {
	echo "Scouting Memories Analysis is switched off. Switch it on first.\n";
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

/**
 * Stands in for the Taxonomy plugin (contract 6.1): reads go to the real one, proposals stay here.
 * It answers as the dictionary was BEFORE the recommended hierarchy was approved: an entry this
 * plugin's hierarchy proposed is left out, so the test meets the same lines whether or not the
 * site's own hierarchy has been approved, sent and published since.
 */
final class Sma_Hierarchy_Taxonomy {
	/** @var array<string,array<string,mixed>> */
	public array $entries = array();
	/** @var array<string,array<string,mixed>> */
	public array $rules = array();
	/** @var string[] */
	public array $calls = array();

	public function __construct( private ?object $real ) {}

	public function contract_version(): string {
		return '1.3.0';
	}
	private static function from_the_hierarchy( ?array $entry ): bool {
		return is_array( $entry ) && in_array( 'Scouting Memories Analysis: the recommended hierarchy', (array) ( $entry['source_refs'] ?? array() ), true );
	}
	public function vocabulary( array $args = array() ): array {
		return $this->real ? array_values( array_filter( (array) $this->real->vocabulary( $args ), static fn( $entry ): bool => ! self::from_the_hierarchy( is_array( $entry ) ? $entry : null ) ) ) : array();
	}
	public function find_entry( string $entry_key ): ?array {
		if ( isset( $this->entries[ $entry_key ] ) ) {
			return $this->entries[ $entry_key ];
		}
		$entry = $this->real ? $this->real->find_entry( $entry_key ) : null;
		return self::from_the_hierarchy( $entry ) ? null : $entry;
	}
	public function propose_entry( array $entry ): array {
		$this->calls[]                                 = 'propose_entry';
		$this->entries[ (string) $entry['entry_key'] ] = $entry;
		return array( 'ok' => true, 'errors' => array(), 'entry_key' => (string) $entry['entry_key'] );
	}
	public function propose_rule( array $rule ): array {
		$this->calls[]                             = 'propose_rule';
		$this->rules[ (string) $rule['rule_key'] ] = $rule;
		return array( 'ok' => true, 'errors' => array(), 'rule_key' => (string) $rule['rule_key'] );
	}
}

/**
 * Stands in for the Discovery plugin (contract 6.2): reads go to the real one, drafts stay here.
 * It lists the collections as they were BEFORE any sub-collection was made: a collection that
 * sits inside another one is left out, for the same reason as above.
 */
final class Sma_Hierarchy_Discovery {
	/** @var array<int,array<string,mixed>> Number => what was asked for, in the order asked. */
	public array $drafts  = array();
	/** @var int[] Numbers of drafts that were removed again (as a person would bin one). */
	public array $removed = array();
	public int $next      = 9101;
	public string $version = '1.3.0';

	public function __construct( private ?object $real ) {}

	public function contract_version(): string {
		return $this->version;
	}
	public function collections( array $args = array() ): array {
		$all = $this->real ? array_values( array_filter( (array) $this->real->collections( $args ), static fn( $collection ): bool => 0 === (int) ( $collection['parent_collection_id'] ?? 0 ) ) ) : array();
		// The drafts kept here are drafts: listed when drafts are asked for, as the real plugin lists its own.
		if ( in_array( (string) ( $args['status'] ?? 'publish' ), array( 'any', 'draft' ), true ) ) {
			foreach ( $this->drafts as $id => $draft ) {
				if ( in_array( $id, $this->removed, true ) ) {
					continue;
				}
				$all[] = array(
					'collection_id'        => $id,
					'title'                => (string) ( $draft['title'] ?? '' ),
					'status'               => 'draft',
					'parent_collection_id' => (int) ( $draft['parent_collection_id'] ?? 0 ),
					'collection_type'      => (string) ( $draft['collection_type'] ?? '' ),
					'source'               => (array) ( $draft['source'] ?? array() ),
					'url'                  => '',
				);
			}
		}
		return $all;
	}
	/** What the real plugin says about its names; nothing when it does not offer the method yet. */
	public function entity_sources(): array {
		return $this->real && is_callable( array( $this->real, 'entity_sources' ) ) ? (array) $this->real->entity_sources() : array();
	}
	public function group_counts( array $source ): array {
		return $this->real && is_callable( array( $this->real, 'group_counts' ) ) ? (array) $this->real->group_counts( $source ) : array();
	}
	public function public_count( array $source, string $category_slug = '' ): int {
		return $this->real ? (int) $this->real->public_count( $source, $category_slug ) : 0;
	}
	public function create_draft_collection( array $recommendation ): array {
		$id                  = $this->next++;
		$this->drafts[ $id ] = $recommendation;
		return array( 'ok' => true, 'errors' => array(), 'collection_id' => $id, 'edit_url' => 'https://example.test/edit/' . $id, 'skipped_terms' => array() );
	}
}

/** A person with one role, without a user in the database. */
function sma_person( string $role ): WP_User {
	$user        = new WP_User();
	$user->roles = array( $role );
	return $user;
}

/** @param array<string,mixed> $params */
function sma_call( string $method, string $path, array $params = array() ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/sm-analysis/v1' . $path );
	foreach ( $params as $name => $value ) {
		$request->set_param( $name, $value );
	}
	return rest_do_request( $request );
}

/**
 * A count by hand: the memories the public may see that carry a term of every taxonomy
 * given. Written against the WordPress tables only.
 *
 * @param array<string,string[]> $with Taxonomy => slugs (any one of them); an empty list means any term but "none".
 */
function sma_hand_count( array $with ): int {
	global $wpdb;
	$sql = "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = ''
		AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_members_access_role' AND m.meta_value <> '' )";
	foreach ( $with as $taxonomy => $slugs ) {
		$which = $slugs
			? 't.slug IN (' . implode( ',', array_map( static fn( string $slug ): string => "'" . esc_sql( $slug ) . "'", $slugs ) ) . ')'
			: "LOWER(TRIM(t.name)) NOT IN ('none','')";
		$sql  .= " AND EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tr.object_id = p.ID AND tt.taxonomy = '" . esc_sql( $taxonomy ) . "' AND {$which} )";
	}
	return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
}

/** What already existed, in a few numbers: it must be the same after the tests. */
function sma_existing_data(): array {
	global $wpdb;
	return array(
		'posts'         => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',ID,post_title,post_status,post_modified,CRC32(post_content)))) c FROM {$wpdb->posts} WHERE post_type <> 'revision'", ARRAY_A ),
		'post settings' => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',meta_id,post_id,meta_key,CRC32(IFNULL(meta_value,''))))) c FROM {$wpdb->postmeta}", ARRAY_A ),
		'terms'         => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',term_id,name,slug))) c FROM {$wpdb->terms}", ARRAY_A ),
		'term links'    => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',object_id,term_taxonomy_id))) c FROM {$wpdb->term_relationships}", ARRAY_A ),
		'term taxonomy' => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',term_taxonomy_id,term_id,taxonomy,count))) c FROM {$wpdb->term_taxonomy}", ARRAY_A ),
	);
}

global $wpdb;

// Every statement this process sends that writes anything, and to which table. Other
// sessions share the test database; what THIS process wrote is known for certain.
$GLOBALS['sma_writes']        = 0;
$GLOBALS['sma_wrote_outside'] = array();
add_filter(
	'query',
	static function ( $statement ) {
		global $wpdb;
		if ( preg_match( '/^\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+(?:\w+\s+)?FROM|(?:ALTER|CREATE|DROP|TRUNCATE|RENAME)\s+TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)\s+`?(\w+)/i', (string) $statement, $found ) ) {
			++$GLOBALS['sma_writes'];
			if ( 0 !== strpos( $found[1], $wpdb->prefix . 'sma_' ) ) {
				if ( $wpdb->options === $found[1] && false !== strpos( (string) $statement, "'sma_settings'" ) ) {
					return $statement; // The plugin's own setting, saved and set back by these tests.
				}
				$GLOBALS['sma_wrote_outside'][ $found[1] ][] = substr( preg_replace( '/\s+/', ' ', (string) $statement ), 0, 160 );
			}
		}
		return $statement;
	}
);

$sma_runs = new RunRepository();
if ( $sma_runs->latest_with_status( RunRepository::RUNNING ) ) {
	echo "A scan is waiting part-way. Let it finish (wp sm-analysis scan) or cancel it (wp sm-analysis cancel), then run the tests again.\n";
	exit( 1 );
}

set_error_handler(
	static function ( int $number, string $message, string $file, int $line ): bool {
		if ( false !== strpos( $file, 'scouting-memories-analysis' ) ) {
			sma_check( 'No PHP warning from the plugin', false, "{$message} in {$file}:{$line}" );
		}
		return false;
	}
);

$sma_t_dec    = Schema::table( 'decisions' );
$sma_t_manual = Schema::table( 'manual' );
$sma_t_rec    = Schema::table( 'recommendations' );

$sma_before         = sma_existing_data();
$sma_kept_decisions = (array) $wpdb->get_results( "SELECT * FROM {$sma_t_dec}", ARRAY_A );
$sma_kept_manual    = (array) $wpdb->get_results( "SELECT * FROM {$sma_t_manual}", ARRAY_A );
$sma_kept_settings  = get_option( 'sma_settings', null );
$wpdb->query( "DELETE FROM {$sma_t_dec}" );
$wpdb->query( "DELETE FROM {$sma_t_manual}" );

$sma_taxonomy  = new Sma_Hierarchy_Taxonomy( is_object( apply_filters( 'sm_taxonomy_api', null ) ) ? apply_filters( 'sm_taxonomy_api', null ) : null );
$sma_discovery = new Sma_Hierarchy_Discovery( is_object( apply_filters( 'sm_discovery_api', null ) ) ? apply_filters( 'sm_discovery_api', null ) : null );
add_filter( 'sm_taxonomy_api', static fn() => $sma_taxonomy, 9999 );
add_filter( 'sm_discovery_api', static fn() => $sma_discovery, 9999 );

$sma_admins = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);

try {
	echo "A quick scan, so the numbers are today's\n";
	$sma_services = Plugin::services();
	$sma_answer   = $sma_services->scans()->start( ScanStage::MODE_METADATA, 0 );
	for ( $sma_step = 0; $sma_step < 5000 && ( $sma_answer['ok'] ?? false ) && RunRepository::RUNNING === $sma_answer['run']['status']; $sma_step++ ) {
		$sma_answer = $sma_services->scans()->step();
	}
	$sma_run    = $sma_runs->latest_with_status( RunRepository::COMPLETED );
	$sma_run_id = (int) ( $sma_run['id'] ?? 0 );
	sma_check( 'The scan finished, through the stages "coverage" and "hierarchy"', RunRepository::COMPLETED === ( $sma_answer['run']['status'] ?? '' ) && $sma_run_id === (int) $sma_answer['run']['run_id'] );
	$sma_sets = $sma_services->set_resolver();
	$sma_sets->load( $sma_run_id );
	$sma_cover = $sma_services->coverage();
	$sma_public = sma_hand_count( array() );
	sma_check( 'The public memories of the scan are the ones counted by hand (' . number_format( $sma_public ) . ')', $sma_public === (int) $sma_run['public_documents'] && $sma_public === count( $sma_sets->everything() ), $sma_public . ' by hand, ' . $sma_run['public_documents'] . ' in the scan' );

	echo "Coverage by name against counts made by hand\n";
	foreach ( array( 'council', 'camp', 'lodge', 'state', 'sm_subject' ) as $sma_kind ) {
		$sma_rows = $sma_cover->page( $sma_run_id, $sma_kind, '', 3, 0 )['rows'];
		sma_check( "Three {$sma_kind} names with the most public memories are there", 3 === count( $sma_rows ) );
		foreach ( $sma_rows as $sma_row ) {
			$sma_hand = sma_hand_count( array( $sma_kind => array_map( 'strval', (array) $sma_row['slugs'] ) ) );
			$sma_ours = 'sm_subject' === $sma_kind ? (int) $sma_row['notes']['carried'] : (int) $sma_row['public_documents'];
			sma_check( sprintf( '%s "%s": %s distinct public memories carry it, as counted by hand', $sma_kind, $sma_row['label'], number_format( $sma_hand ) ), $sma_hand === $sma_ours && (int) $sma_row['public_documents'] >= $sma_hand, "{$sma_hand} by hand, {$sma_ours} in the table" );
		}
		// The split of the largest name by archival category, each part counted by hand.
		$sma_top   = $sma_rows[0];
		$sma_parts = array();
		foreach ( array_slice( (array) $sma_top['by_category'], 0, 3, true ) as $sma_slug => $sma_count ) {
			$sma_parts[ $sma_slug ] = sma_hand_count( array( $sma_kind => array_map( 'strval', (array) $sma_top['slugs'] ), 'category' => array( (string) $sma_slug ) ) );
		}
		if ( 'sm_subject' !== $sma_kind ) {
			sma_check( sprintf( '"%s" by archival category: its three largest parts are the hand counts', $sma_top['label'] ), $sma_parts === array_slice( (array) $sma_top['by_category'], 0, 3, true ), wp_json_encode( $sma_parts ) . ' by hand, ' . wp_json_encode( array_slice( (array) $sma_top['by_category'], 0, 3, true ) ) );
		}
	}
	$sma_ny = $sma_cover->find( $sma_run_id, 'state', 'NY' );
	sma_check( 'New York is one name though it is kept as two State terms, and no memory is counted twice', $sma_ny && 2 === count( $sma_ny['slugs'] ) && sma_hand_count( array( 'state' => array_map( 'strval', $sma_ny['slugs'] ) ) ) === (int) $sma_ny['public_documents'], wp_json_encode( $sma_ny['slugs'] ?? null ) );
	$sma_lodge = $sma_cover->page( $sma_run_id, 'lodge', '', 1, 0 )['rows'][0];
	$sma_state = (string) array_key_first( (array) $sma_lodge['by_state'] );
	$sma_slugs = $sma_sets->slugs_of( 'state', $sma_state );
	sma_check( sprintf( '"%s" by state: %s memories in %s, as counted by hand', $sma_lodge['label'], number_format( (int) $sma_lodge['by_state'][ $sma_state ] ), $sma_state ), sma_hand_count( array( 'lodge' => array_map( 'strval', $sma_lodge['slugs'] ), 'state' => $sma_slugs ) ) === (int) $sma_lodge['by_state'][ $sma_state ] );

	echo "About a subject, or a passing mention\n";
	$sma_view  = $sma_services->hierarchy_view();
	$sma_store = $sma_services->hierarchy_store();
	$sma_found = $sma_sets->phrases( array( 'conclave', 'conclaves' ) );
	$sma_title = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = '' AND p.post_title REGEXP '(^|[^[:alnum:]])conclaves?([^[:alnum:]]|$)' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_members_access_role' AND m.meta_value <> '' )" ) );
	sma_check( 'Every public memory with "conclave" in its title (' . count( $sma_title ) . ' by hand) is counted as about it', count( $sma_title ) > 0 && array() === array_diff( $sma_title, array_keys( $sma_found['about'] ) ), implode( ',', array_diff( $sma_title, array_keys( $sma_found['about'] ) ) ) );
	sma_check( 'No memory is both about it and a passing mention', array() === array_intersect_key( $sma_found['about'], $sma_found['passing'] ) );
	$sma_fields = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT td.post_id, BIT_OR(td.fields) f FROM ' . Schema::table( 'term_documents' ) . ' td JOIN ' . Schema::table( 'terms' ) . " t ON t.id = td.term_id WHERE t.run_id = %d AND t.term IN ('conclave','conclaves') GROUP BY td.post_id", $sma_run_id ) ) as $sma_row ) {
		$sma_fields[ (int) $sma_row->post_id ] = (int) $sma_row->f;
	}
	$sma_wrong = 0;
	foreach ( $sma_found['about'] as $sma_post => $sma_unused ) {
		$sma_wrong += ( ( $sma_fields[ $sma_post ] ?? 0 ) & 9 ) ? 0 : 1; // 1 = title, 8 = Subject field.
	}
	foreach ( $sma_found['passing'] as $sma_post => $sma_unused ) {
		$sma_wrong += ( ( $sma_fields[ $sma_post ] ?? 0 ) & 9 ) ? 1 : 0;
	}
	sma_check( 'About = in the title or the Subject field; a passing mention is in neither (checked memory by memory)', 0 === $sma_wrong && count( $sma_fields ) > 0, "{$sma_wrong} wrong" );
	$sma_line = $sma_store->line( $sma_run_id, 'conclaves' );
	sma_check( 'The line "Conclaves" counts the memories about it, and the passing mentions apart', $sma_line && (int) $sma_line['signals']['public_documents'] <= count( $sma_found['about'] ) && (int) $sma_line['signals']['public_documents'] > 0 && (int) $sma_line['signals']['primary_documents'] === (int) $sma_line['signals']['public_documents'] && isset( $sma_line['signals']['secondary_documents'] ) );

	echo "Overlap, and no memory counted twice\n";
	$sma_placed = sma_hand_count( array( 'council' => array() ) );
	sma_check( 'Memories with any council: ' . number_format( $sma_placed ) . ' by hand', $sma_placed === count( $sma_sets->any( 'council' ) ) );
	$sma_three = MemorySets::any( array( $sma_sets->any( 'council' ), $sma_sets->any( 'camp' ), $sma_sets->any( 'lodge' ) ) );
	$sma_none  = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = ''
		AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_members_access_role' AND m.meta_value <> '' )
		AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tr.object_id = p.ID AND tt.taxonomy IN ('council','camp','lodge') AND LOWER(TRIM(t.name)) NOT IN ('none','') )"
	);
	$sma_tree  = $sma_view->tree();
	sma_check( 'Memories with no council, camp or lodge: ' . number_format( $sma_none ) . ' by hand, the number the tab accounts for', $sma_none === $sma_public - count( $sma_three ) && $sma_none === (int) $sma_tree['account']['unplaced'], $sma_none . ' by hand, ' . ( $sma_tree['account']['unplaced'] ?? '?' ) . ' on the tab' );
	sma_check( 'Of those, the ones under a recommended line and the ones under none add up', (int) $sma_tree['account']['nowhere'] <= $sma_none && (int) $sma_tree['account']['nowhere'] >= 0 );
	$sma_leaders = array();
	foreach ( array( 'council', 'camp', 'lodge' ) as $sma_kind ) {
		$sma_leaders[ $sma_kind ] = array_map( 'strval', $sma_cover->page( $sma_run_id, $sma_kind, '', 1, 0 )['rows'][0]['slugs'] );
	}
	$sma_together = sma_hand_count( $sma_leaders );
	$sma_every    = MemorySets::every( array( $sma_sets->term( 'council', $sma_leaders['council'][0] ), $sma_sets->term( 'camp', $sma_leaders['camp'][0] ), $sma_sets->term( 'lodge', $sma_leaders['lodge'][0] ) ) );
	sma_check( 'The largest council, camp and lodge are carried together by ' . number_format( $sma_together ) . ' memories (by hand)', $sma_together > 0 && $sma_together === count( $sma_every ) );
	$sma_lines = array();
	foreach ( $sma_tree['lines'] as $sma_one ) {
		$sma_lines[ $sma_one['key'] ] = $sma_one;
	}
	$sma_ok = true;
	foreach ( $sma_lines as $sma_one ) {
		if ( $sma_one['under'] ) {
			$sma_ok = $sma_ok && $sma_one['under']['distinct'] <= $sma_one['under']['added_up'] && $sma_one['under']['distinct'] <= $sma_public;
		}
		foreach ( $sma_one['siblings'] as $sma_other ) {
			$sma_back = array_column( $sma_lines[ $sma_other['key'] ]['siblings'] ?? array(), 'shared', 'key' );
			$sma_ok   = $sma_ok && ( ! isset( $sma_back[ $sma_one['key'] ] ) || $sma_back[ $sma_one['key'] ] === $sma_other['shared'] ) && $sma_other['shared'] <= $sma_one['memories'];
		}
	}
	sma_check( 'Under every parent the distinct memories are no more than the lines added up; what two lines share is the same seen from either side', $sma_ok );
	foreach ( array( 'council-district-troop', 'order-of-the-arrow', 'summer-camp' ) as $sma_key ) {
		sma_check( sprintf( '"%s" holds the distinct memories of the lines under it (%s), not their sum (%s)', $sma_lines[ $sma_key ]['title'], number_format( $sma_lines[ $sma_key ]['memories'] ), number_format( $sma_lines[ $sma_key ]['under']['added_up'] ) ), $sma_lines[ $sma_key ]['memories'] === $sma_lines[ $sma_key ]['under']['distinct'] && $sma_lines[ $sma_key ]['under']['added_up'] > $sma_lines[ $sma_key ]['memories'] );
	}

	echo "The four main cards and every child the owner named\n";
	$sma_named = array( 'council-memories', 'councils-by-state', 'councils-by-period', 'active-former-councils', 'council-mergers', 'council-awards', 'district-memories', 'troop-unit-memories', 'camporees-local-events', 'lodge-memories', 'lodge-histories-mergers', 'chapters', 'sections-regions', 'conclaves', 'national-conferences', 'oa-awards', 'oa-insignia', 'camps-by-state', 'active-historical-camps', 'camp-staff', 'camp-traditions', 'camp-publications', 'camp-memorabilia' );
	sma_check( 'Every child the owner named was examined: each has a line with a verdict', array() === array_diff( $sma_named, array_keys( $sma_lines ) ) && ! array_filter( $sma_named, static fn( string $key ): bool => '' === $sma_lines[ $key ]['verdict'] ), implode( ', ', array_diff( $sma_named, array_keys( $sma_lines ) ) ) );
	$sma_published = array_column( $sma_services->collections()->published(), 'title', 'collection_id' );
	foreach ( array( 'council-district-troop', 'order-of-the-arrow', 'summer-camp', 'national-jamborees' ) as $sma_key ) {
		$sma_one = $sma_lines[ $sma_key ] ?? null;
		sma_check( sprintf( '"%s" is a recommended main card, and the published collection for it is recognised', $sma_one['title'] ?? $sma_key ), $sma_one && 'recommended' === $sma_one['verdict'] && 'primary' === $sma_one['placement'] && ( ! $sma_published || ( $sma_one['exists_as'] && isset( $sma_published[ $sma_one['exists_as']['collection_id'] ] ) ) ) );
	}
	sma_check( 'No main card is shown as a complete A to Z list', ! array_filter( $sma_lines, static fn( array $line ): bool => 'primary' === $line['placement'] && Presentation::ALPHABETICAL === $line['presentation'] ) );
	sma_check( 'National Jamborees is shown as the editions of an event; every edition is an approved subject of the dictionary', 'event_series' === $sma_lines['national-jamborees']['presentation'] && ! array_filter( $sma_lines, static fn( array $line ): bool => 'edition' === $line['examine'] && 'approved' !== ( $sma_taxonomy->find_entry( $line['needs']['entry_key'] )['status'] ?? '' ) ) && count( array_filter( $sma_lines, static fn( array $line ): bool => 'edition' === $line['examine'] ) ) > 0 );
	$sma_smallest = (int) $sma_tree['smallest'];
	$sma_ok       = true;
	foreach ( $sma_lines as $sma_one ) {
		if ( 'recommended' === $sma_one['verdict'] && '' !== $sma_one['parent_key'] ) {
			$sma_ok = $sma_ok && $sma_one['memories'] >= $sma_smallest;
		}
		if ( 'not_enough' === $sma_one['verdict'] && 'grouping' !== $sma_one['placement'] ) {
			$sma_ok = $sma_ok && ( $sma_one['memories'] < $sma_smallest || '' !== $sma_one['parent_key'] );
		}
		if ( in_array( $sma_one['verdict'], array( 'missing', 'waits', 'not_enough', 'seen' ), true ) ) {
			$sma_ok = $sma_ok && ! $sma_one['may_decide'];
		}
		if ( 'missing' === $sma_one['verdict'] ) {
			$sma_ok = $sma_ok && count( $sma_one['missing_data'] ) > 0;
		}
	}
	sma_check( sprintf( 'A line under another is recommended only from %d public memories; a line that is not recommended cannot be approved; "Data that is missing" always says what is missing', $sma_smallest ), $sma_ok );
	$sma_sources = array_column( $sma_discovery->entity_sources(), null, 'entity_type' );
	$sma_facts   = array( 'active-former-councils' => array( 'council', 'active_status' ), 'councils-by-period' => array( 'council', 'period' ), 'active-historical-camps' => array( 'camp', 'active_status' ) );
	if ( ! $sma_sources ) {
		sma_check( 'Active and former councils and camps, and councils by period, wait for the list of names: they are not called missing', array( 'waits' ) === array_values( array_unique( array_map( static fn( string $key ): string => $sma_lines[ $key ]['verdict'], array_keys( $sma_facts ) ) ) ) );
		sma_check( 'Names on record: Discovery does not give them yet, and the line says "not known yet"', false !== strpos( (string) ( $sma_lines['council-memories']['registry']['sentence'] ?? '' ), 'not known yet' ) );
	} else {
		foreach ( $sma_facts as $sma_key => $sma_fact ) {
			$sma_listed = array_column( (array) $sma_sources[ $sma_fact[0] ]['group_by'], 'groups', 'method' )[ $sma_fact[1] ] ?? 0;
			$sma_groups = $sma_discovery->group_counts( array( 'terms' => array(), 'match' => 'any', 'entity_type' => $sma_fact[0], 'group_by' => $sma_fact[1] ) );
			$sma_one    = $sma_lines[ $sma_key ];
			$sma_same   = array_column( $sma_groups, 'public_documents', 'label' ) === array_column( $sma_one['groups'], 'memories', 'label' ) && array_column( $sma_groups, 'names_with_documents', 'label' ) === array_column( $sma_one['groups'], 'names', 'label' );
			sma_check( sprintf( '"%s" is examined through Discovery\'s list of names: %d groups, each with Discovery\'s own numbers', $sma_one['title'], count( $sma_groups ) ), $sma_listed >= 2 ? ( 'recommended' === $sma_one['verdict'] && count( $sma_groups ) === $sma_listed && $sma_same && $sma_fact[1] === ( $sma_store->line( $sma_run_id, $sma_key )['proposal']['source']['group_by'] ?? '' ) ) : 'missing' === $sma_one['verdict'], wp_json_encode( array( $sma_one['verdict'], $sma_listed, $sma_one['groups'] ) ) );
		}
		$sma_total = (int) $sma_sources['council']['total'];
		sma_check( sprintf( 'Names on record come from Discovery (%s councils) and are said apart; they are never the number of a line', number_format( $sma_total ) ), false !== strpos( (string) ( $sma_lines['council-memories']['registry']['sentence'] ?? '' ), number_format( $sma_total ) . ' councils are on record' ) && $sma_total !== $sma_lines['council-memories']['memories'] );
	}
	$sma_signals = $sma_store->line( $sma_run_id, 'council-memories' )['signals'];
	sma_check( 'The names on record are kept as a signal only when Discovery gave them, and then as Discovery gave them', $sma_sources ? (int) $sma_sources['council']['total'] === (int) ( $sma_signals['registry_total'] ?? -1 ) && true === $sma_signals['registry_available'] : ! isset( $sma_signals['registry_total'] ) );
	sma_check( 'Words the scan met often are listed, never recommended', count( array_filter( $sma_lines, static fn( array $line ): bool => 'seen' === $line['verdict'] ) ) > 0 && ! array_filter( $sma_lines, static fn( array $line ): bool => 'found' === $line['section'] && 'recommended' === $line['verdict'] ) );
	$sma_detail = $sma_view->detail( 'conclaves' );
	sma_check( 'A line shows the memories that support it, 20 at most, each with a title and an address', $sma_detail && count( $sma_detail['memories_shown'] ) > 0 && count( $sma_detail['memories_shown'] ) <= 20 && '' !== $sma_detail['memories_shown'][0]['title'] && '' !== $sma_detail['memories_shown'][0]['url'] );

	echo "Only memories really about a subject\n";
	// By hand, from the titles and the Subject fields as WordPress holds them.
	$sma_texts = array();
	foreach ( array_chunk( array_keys( $sma_services->documents()->public_ids( $sma_run_id ) ), 500 ) as $sma_some ) {
		foreach ( (array) $wpdb->get_results( "SELECT ID, CONCAT_WS(' | ', post_title, (SELECT GROUP_CONCAT(meta_value SEPARATOR ' | ') FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = 'meta_subject')) t FROM {$wpdb->posts} p WHERE ID IN (" . implode( ',', array_map( 'intval', $sma_some ) ) . ')' ) as $sma_row ) {
			$sma_texts[ (int) $sma_row->ID ] = html_entity_decode( (string) $sma_row->t, ENT_QUOTES );
		}
	}
	$sma_by_hand = static fn( string $has, string $not = '', string $kind = '' ): int => count( array_filter( '' === $kind ? $sma_texts : array_intersect_key( $sma_texts, $sma_sets->any( $kind ) ), static fn( string $text ): bool => 1 === preg_match( $has, $text ) && ( '' === $not || 1 !== preg_match( $not, $text ) ) ) );
	$sma_hand    = $sma_by_hand( '~^(?=.*\bcamps?\b)(?=.*\b(newsletters?|yearbooks?|leader\W?s\W? guide|brochures?|handbooks?|program guide)\b)~isu', '', 'camp' );
	sma_check( sprintf( '"Camp Publications" counts only publications that name a camp: %d by hand, no newsletter of a lodge among them', $sma_hand ), $sma_hand === $sma_lines['camp-publications']['memories'], (string) $sma_lines['camp-publications']['memories'] );
	$sma_hand = $sma_by_hand( '~\b(camp traditions?|ceremon(y|ies)|campfires?|camp songs?)\b~iu', '~\b(awards?|recognition|conclaves?|order of the arrow|brotherhood|ordeal|vigil)\b~iu', 'camp' );
	sma_check( sprintf( '"Camp Traditions" counts no award ceremony and no conclave: %d by hand', $sma_hand ), $sma_hand === $sma_lines['camp-traditions']['memories'], (string) $sma_lines['camp-traditions']['memories'] );
	$sma_hand = $sma_by_hand( '~\b(merge[rd]?s?|consolidat(ion|ed))\b~iu', '~^(?!.*\bcouncils?\b)~isu', 'council' );
	sma_check( sprintf( '"Council Mergers" counts only what names a council: %d by hand', $sma_hand ), $sma_hand === $sma_lines['council-mergers']['memories'], (string) $sma_lines['council-mergers']['memories'] );
	$sma_ids = $sma_sets->phrases( array(), array(), array(), array( 'x' => '\barea ii-?g\b' ) )['about'];
	sma_check( sprintf( 'A name written with a number is found in the titles: "Area IIG" in %d, as counted by hand', count( $sma_ids ) ), count( $sma_ids ) > 0 && count( $sma_ids ) === $sma_by_hand( '~\barea\s+ii-?g\b~iu' ) );
	sma_check( 'A line says what it was counted from, the names with a number in words', (bool) array_filter( $sma_lines['sections-regions']['found'], static fn( array $found ): bool => $found['is_pattern'] && 'a section or an area with its number' === $found['phrase'] ) );

	echo "The scan's number and the number visitors see\n";
	$sma_bad  = array();
	$sma_seen = 0;
	foreach ( $sma_discovery->collections( array( 'status' => 'publish' ) ) as $sma_collection ) {
		foreach ( $sma_lines as $sma_one ) {
			if ( $sma_one['collection_id'] !== (int) $sma_collection['collection_id'] || 'published' !== $sma_one['collection_state'] ) {
				continue;
			}
			++$sma_seen;
			$sma_leads = $sma_services->collections()->leads_only( $sma_one['collection_id'] );
			$sma_count = $sma_leads ? null : $sma_services->collections()->public_count( (array) $sma_collection['source'] );
			if ( $sma_count !== $sma_one['visitors'] || false === strpos( $sma_one['numbers_short'], 'The scan found' ) || '' === $sma_one['numbers_words'] || ( null !== $sma_count && false === strpos( $sma_one['numbers_words'], number_format( $sma_count ) ) ) ) {
				$sma_bad[] = $sma_one['key'];
			}
		}
	}
	sma_check( sprintf( 'Each of the %d lines with a published collection shows the number Discovery counts now beside the number of the scan, or says why it cannot', $sma_seen ), $sma_seen > 0 && array() === $sma_bad, implode( ', ', $sma_bad ) );
	sma_check( 'One memory is written as one in what was found', ! array_filter( $sma_lines, static fn( array $line ): bool => (bool) preg_match( '/(^|[^\d,])1 (public memories|more mention )/', implode( ' ', $line['reasons'] ) ) ) );
	$sma_one = $sma_lines['camp-traditions'];
	if ( 'published' === $sma_one['collection_state'] && 'not_enough' === $sma_one['verdict'] ) {
		sma_check( '"Camp Traditions" is below the smallest sub-collection and published: it is kept in view with a sentence that says both', $sma_one['kept'] && false !== strpos( $sma_one['kept_words'], 'fewer than ' . $sma_smallest ) && false !== strpos( $sma_one['kept_words'], 'stays published' ) && ! $sma_one['may_decide'] );
	}
	$sma_small = array_values( array_filter( $sma_lines, static fn( array $line ): bool => 'edition' === $line['examine'] && 'not_enough' === $line['verdict'] ) );
	if ( $sma_small ) {
		$sma_edition = $sma_small[0]['key'];
		sma_check( 'A line nobody approved and with no collection is not kept in view', ! $sma_small[0]['kept'] );
		$sma_services->decision_store()->set( 'hierarchy', 'h:' . $sma_edition, $sma_small[0]['title'], 'approved', (int) ( $sma_admins[0] ?? 0 ) );
		$sma_services->hierarchy_builder()->build( $sma_run ); // As the next scan does.
		$sma_now = $sma_view->detail( $sma_edition );
		sma_check( 'Approved before, and now below the smallest number: kept in view, still approved, and the approval can be taken back', $sma_now['kept'] && 'approved' === $sma_now['status'] && $sma_now['may_take_back'] && ! $sma_now['may_decide'] && false !== strpos( $sma_now['kept_words'], 'the approval stays until a person takes it back' ) && 1 <= $sma_view->tree()['counts']['kept'], wp_json_encode( $sma_now['kept_words'] ) );
		$sma_services->decision_store()->clear( 'hierarchy', 'h:' . $sma_edition );
		$sma_services->hierarchy_builder()->build( $sma_run );
		sma_check( 'Taken back, it is listed under "Not enough yet" again', ! $sma_view->detail( $sma_edition )['kept'] );
	}

	echo "The reports\n";
	$sma_report = $sma_services->reports()->get( 'data_to_look_at' )->page( $sma_run, array( 'limit' => 200 ) );
	$sma_found  = implode( "\n", array_column( $sma_report['rows'], 'finding' ) );
	sma_check( '"Data to look at" names New York as two State terms', false !== strpos( $sma_found, 'New York is kept as 2 State terms: "336" and "NY"' ) );
	$sma_test = array_values( array_filter( $sma_report['rows'], static fn( array $row ): bool => false !== strpos( $row['finding'], '"test_635"' ) ) );
	sma_check( '"Data to look at" names the Camp term "test_635" with its memories, counted by hand', 1 === count( $sma_test ) && sma_hand_count( array( 'camp' => array( 'test_635' ) ) ) === (int) $sma_test[0]['memories'], wp_json_encode( $sma_test ) );
	$sma_report = $sma_services->reports()->get( 'coverage_names' )->page( $sma_run, array( 'show' => 'camp', 'limit' => 5 ) );
	sma_check( '"Coverage by name" lists camps, most public memories first, and says the names on record apart (Discovery\'s number, or "not known yet")', count( $sma_report['rows'] ) === 5 && $sma_report['rows'][0]['public'] >= $sma_report['rows'][1]['public'] && false !== strpos( implode( ' ', $sma_report['summary'] ), $sma_discovery->entity_sources() ? number_format( (int) array_column( $sma_discovery->entity_sources(), 'total', 'entity_type' )['camp'] ) . ' camps are on record' : 'not known yet' ) );

	echo "Deciding (through the addresses the screen calls)\n";
	$GLOBALS['current_user'] = sma_person( 'subscriber' );
	sma_check( 'A subscriber may not read the tab', in_array( sma_call( 'GET', '/hierarchy' )->get_status(), array( 401, 403 ), true ) );
	$GLOBALS['current_user'] = sma_person( 'editor' );
	sma_check( 'An Editor cannot approve, and nothing is kept', in_array( sma_call( 'POST', '/hierarchy/lines/conclaves/decision', array( 'decision' => 'approved' ) )->get_status(), array( 401, 403 ), true ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec}" ) );
	wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );
	$sma_response = sma_call( 'GET', '/hierarchy' );
	$sma_data     = $sma_response->get_data();
	sma_check( 'The tab answers with the tree, the counts, the rules and the account', 200 === $sma_response->get_status() && true === $sma_data['ok'] && count( $sma_data['lines'] ) === count( $sma_lines ) && count( $sma_data['rules'] ) >= 8 && $sma_data['may_decide'] && $sma_data['account']['unplaced'] === $sma_none );

	$sma_response = sma_call( 'POST', '/hierarchy/lines/conclaves/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	$sma_key      = (string) ( $sma_data['line']['needs']['entry_key'] ?? '' );
	sma_check( '"Approve" on "Conclaves": approved, and its subject and rule go to the historical dictionary at once', 200 === $sma_response->get_status() && 'approved' === $sma_data['line']['status'] && array( 'propose_entry', 'propose_rule' ) === $sma_taxonomy->calls && true === ( $sma_data['proposal']['ok'] ?? false ), wp_json_encode( array( $sma_taxonomy->calls, $sma_data['proposal'] ?? null ) ) );
	$sma_entry = $sma_taxonomy->entries[ $sma_key ] ?? array();
	sma_check( 'The entry is a candidate with the singular and the plural as other names', 'candidate' === ( $sma_entry['status'] ?? '' ) && 'Conclaves' === ( $sma_entry['canonical_name'] ?? '' ) && in_array( 'Conclave', (array) ( $sma_entry['aliases'] ?? array() ), true ) && array_key_exists( 'exclusion_terms', $sma_entry ) && 'sm_subject' === ( $sma_entry['taxonomy'] ?? '' ) && 'conclaves' === $sma_key, wp_json_encode( $sma_entry ) );
	$sma_rule = array_values( $sma_taxonomy->rules )[0] ?? array();
	sma_check( 'The rule is a draft for that subject, never applied by itself', 'draft' === ( $sma_rule['status'] ?? '' ) && false === ( $sma_rule['auto_apply'] ?? null ) && $sma_key === ( $sma_rule['entry_key'] ?? '' ) && 0 === strpos( (string) ( $sma_rule['rule_key'] ?? '' ), $sma_key . '/' ), wp_json_encode( $sma_rule ) );
	sma_check( 'The line now says its subject is proposed', 'proposed' === $sma_data['line']['needs']['state'] && 'Proposed' === $sma_data['line']['needs']['state_label'] );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/conclaves/propose' );
	sma_check( 'Proposing again adds nothing: the dictionary is not asked twice', 200 === $sma_response->get_status() && 2 === count( $sma_taxonomy->calls ), wp_json_encode( $sma_taxonomy->calls ) );

	$sma_response = sma_call( 'POST', '/hierarchy/lines/national-conferences/decision', array( 'decision' => 'rejected' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( '"Not now" on "National Conferences": kept, shown as "Not now", nothing sent', 200 === $sma_response->get_status() && 'rejected' === $sma_data['line']['status'] && 'Not now' === $sma_data['line']['status_label'] && 2 === count( $sma_taxonomy->calls ) );
	$sma_services->hierarchy_builder()->build( $sma_run );
	sma_check( 'Both decisions stay when the tree is worked out again', 'approved' === $sma_store->line( $sma_run_id, 'conclaves' )['status'] && 'rejected' === $sma_store->line( $sma_run_id, 'national-conferences' )['status'] );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/national-conferences/decision', array( 'decision' => 'new' ) );
	sma_check( 'Taking "Not now" back sets it to not decided', 200 === $sma_response->get_status() && 'new' === $sma_response->get_data()['line']['status'] && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec} WHERE type = 'hierarchy' AND subject_key = 'h:national-conferences'" ) );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/district-memories/decision', array( 'decision' => 'approved' ) );
	sma_check( 'A line under "Not enough yet" cannot be approved: refused in plain words, nothing kept', 409 === $sma_response->get_status() && false !== strpos( $sma_response->get_data()['errors'][0]['message'], 'Only a recommended line can be approved' ) && 'new' === $sma_store->line( $sma_run_id, 'district-memories' )['status'] );
	sma_check( 'A line that does not exist: "no such line"', 404 === sma_call( 'POST', '/hierarchy/lines/no-such-line/decision', array( 'decision' => 'approved' ) )->get_status() && 404 === sma_call( 'GET', '/hierarchy/lines/no-such-line' )->get_status() );
	sma_check( 'A decision that is none of the three is refused', 400 === sma_call( 'POST', '/hierarchy/lines/conclaves/decision', array( 'decision' => 'publish' ) )->get_status() );

	echo "Add a recommendation of my own\n";
	$sma_kamargo  = $sma_cover->page( $sma_run_id, 'lodge', '', 1, 0 )['rows'][0];
	$sma_manual   = array(
		'title'        => 'Test: photographs of the largest lodge',
		'parent_key'   => 'lodge-memories',
		'presentation' => 'content_listing',
		'lists'        => 'terms',
		'inherit'      => true,
		'conditions'   => array(
			array( 'taxonomy' => 'lodge', 'slug' => (string) $sma_kamargo['slugs'][0], 'has' => true ),
			array( 'taxonomy' => 'category', 'slug' => 'photographs', 'has' => true ),
		),
	);
	$sma_response = sma_call( 'POST', '/hierarchy/manual', $sma_manual );
	$sma_data     = $sma_response->get_data();
	$sma_own      = (string) ( $sma_data['key'] ?? '' );
	$sma_line     = '' !== $sma_own ? $sma_store->line( $sma_run_id, $sma_own ) : null;
	$sma_hand     = sma_hand_count( array( 'lodge' => array( (string) $sma_kamargo['slugs'][0] ), 'category' => array( 'photographs' ) ) );
	sma_check( 'A line written by hand is kept and examined at once: ' . number_format( $sma_hand ) . ' public memories, as counted by hand', 200 === $sma_response->get_status() && $sma_line && $sma_hand === (int) $sma_line['signals']['public_documents'] && 'manual' === $sma_line['details']['origin'] && 'lodge-memories' === $sma_line['details']['parent_key'], wp_json_encode( array( $sma_data, $sma_line['signals'] ?? null ) ) );
	$sma_contract = $sma_line ? RecommendationRepository::to_contract( $sma_line ) : array();
	sma_check( 'Handed on, it is a discovery card whose origin is "manual" (contract 5.5, version 1.3.0)', 'manual' === ( $sma_contract['origin'] ?? '' ) && 'discovery_card' === ( $sma_contract['type'] ?? '' ) && array() === ( $sma_contract['missing_data'] ?? null ) && 'content_listing' === ( $sma_contract['proposal']['presentation'] ?? '' ) && 2 === count( $sma_contract['proposal']['source']['conditions'] ?? array() ) );
	sma_check( 'The same title twice is refused', 409 === sma_call( 'POST', '/hierarchy/manual', $sma_manual )->get_status() );
	sma_check( 'No title: refused, and the answer names the box', 400 === ( $sma_response = sma_call( 'POST', '/hierarchy/manual', array( 'title' => '  ' ) + $sma_manual ) )->get_status() && false !== strpos( $sma_response->get_data()['errors'][0]['message'], '"Title"' ) );
	sma_check( 'A complete A to Z list cannot be chosen', 400 === sma_call( 'POST', '/hierarchy/manual', array( 'title' => 'Test: all lodges A to Z', 'parent_key' => '', 'presentation' => 'alphabetical_directory' ) + $sma_manual )->get_status() );
	sma_check( 'Four conditions are refused: three at most', 400 === sma_call( 'POST', '/hierarchy/manual', array( 'title' => 'Test: four conditions', 'conditions' => array_merge( $sma_manual['conditions'], array( array( 'taxonomy' => 'state', 'slug' => '*', 'has' => true ), array( 'taxonomy' => 'camp', 'slug' => '*', 'has' => false ) ) ) ) + $sma_manual )->get_status() );
	$sma_response = sma_call( 'POST', '/hierarchy/manual', array( 'title' => 'Test: a line with too few memories', 'conditions' => array( array( 'taxonomy' => 'camp', 'slug' => 'test_635', 'has' => true ), array( 'taxonomy' => 'lodge', 'slug' => (string) $sma_kamargo['slugs'][0], 'has' => false ), array( 'taxonomy' => 'category', 'slug' => 'movies', 'has' => true ) ) ) + $sma_manual );
	$sma_few      = (string) ( $sma_response->get_data()['key'] ?? '' );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/' . $sma_few . '/decision', array( 'decision' => 'approved' ) );
	sma_check( 'A hand-written line with fewer memories than the smallest sub-collection is listed under "Not enough yet" and cannot be approved either', '' !== $sma_few && 'not_enough' === $sma_store->line( $sma_run_id, $sma_few )['details']['verdict'] && 409 === $sma_response->get_status() && false === $sma_view->detail( $sma_few )['may_decide'] && true === $sma_view->detail( $sma_few )['may_remove'] );
	sma_check( 'It can be removed again', 200 === sma_call( 'POST', '/hierarchy/lines/' . $sma_few . '/remove' )->get_status() );
	sma_check( 'Only the one line was kept', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_manual}" ) );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/' . $sma_own . '/decision', array( 'decision' => 'approved' ) );
	sma_check( 'It can be approved like any other line; it needs no subject, so nothing goes to the dictionary', 200 === $sma_response->get_status() && 'approved' === $sma_response->get_data()['line']['status'] && 2 === count( $sma_taxonomy->calls ) );

	echo "Create the draft collections: parents first\n";
	$sma_featured = '';
	foreach ( $sma_lines as $sma_key => $sma_one ) {
		if ( 0 === strpos( $sma_key, 'featured-lodge-' ) ) {
			$sma_featured = $sma_key;
		}
	}
	$sma_discovery->version = '1.2.0';
	$sma_response           = sma_call( 'POST', '/hierarchy/drafts' );
	sma_check( 'While Discovery follows contract 1.2.0 nothing is made, and the answer says which version is needed', 200 !== $sma_response->get_status() && array() === $sma_discovery->drafts && false !== strpos( $sma_response->get_data()['errors'][0]['message'], '1.3.0' ), wp_json_encode( $sma_response->get_data() ) );
	$sma_discovery->version = '1.3.0';
	// Approved so far: "Conclaves" (under Order of the Arrow, which is published) and the
	// hand-written line (under "Lodge Memories", which is not approved).
	$sma_response = sma_call( 'POST', '/hierarchy/drafts' );
	$sma_data     = $sma_response->get_data();
	$sma_oa       = (int) ( $sma_lines['order-of-the-arrow']['exists_as']['collection_id'] ?? 0 );
	sma_check( 'First press: "Conclaves" is made inside the published "Order of the Arrow"; the line under an unapproved line waits', 200 === $sma_response->get_status() && array( 'conclaves' ) === array_column( $sma_data['made'], 'key' ) && $sma_oa > 0 && $sma_oa === ( $sma_discovery->drafts[9101]['parent_collection_id'] ?? 0 ) && array( $sma_own ) === array_column( $sma_data['waiting'], 'key' ) && false !== strpos( $sma_data['message'], 'Read each draft before you publish it' ) && false !== strpos( $sma_data['message'], 'Lodge Memories' ), wp_json_encode( $sma_data ) );
	sma_call( 'POST', '/hierarchy/lines/lodge-memories/decision', array( 'decision' => 'approved' ) );
	sma_call( 'POST', '/hierarchy/lines/' . $sma_featured . '/decision', array( 'decision' => 'approved' ) );
	sma_call( 'POST', '/hierarchy/lines/order-of-the-arrow/decision', array( 'decision' => 'approved' ) );
	sma_call( 'POST', '/hierarchy/lines/councils-by-state/decision', array( 'decision' => 'approved' ) );
	sma_call( 'POST', '/hierarchy/lines/council-memories/decision', array( 'decision' => 'approved' ) );
	$sma_response = sma_call( 'POST', '/hierarchy/drafts' );
	$sma_data     = $sma_response->get_data();
	$sma_made     = array_column( $sma_data['made'] ?? array(), null, 'key' );
	$sma_order    = array_flip( array_column( $sma_data['made'] ?? array(), 'key' ) );
	sma_check( 'Second press: each parent is made before the lines under it ("Lodge Memories" before its two, "Council Memories" before "Councils by State")', 200 === $sma_response->get_status() && 5 === count( $sma_made ) && isset( $sma_order[ $sma_featured ], $sma_order[ $sma_own ], $sma_order['councils-by-state'] ) && $sma_order['lodge-memories'] < min( $sma_order[ $sma_featured ], $sma_order[ $sma_own ] ) && $sma_order['council-memories'] < $sma_order['councils-by-state'], wp_json_encode( array_column( $sma_data['made'] ?? array(), 'key' ) ) );
	$sma_parent = (int) ( $sma_made['lodge-memories']['collection_id'] ?? 0 );
	sma_check( 'Each child carries the number of its parent\'s collection; the parent sits in the published "Order of the Arrow"', $sma_parent > 0 && $sma_oa === $sma_discovery->drafts[ $sma_parent ]['parent_collection_id'] && $sma_parent === $sma_discovery->drafts[ $sma_made[ $sma_featured ]['collection_id'] ]['parent_collection_id'] && $sma_parent === $sma_discovery->drafts[ $sma_made[ $sma_own ]['collection_id'] ]['parent_collection_id'] );
	sma_check( '"Order of the Arrow" is not made again: a collection with that name is published', array( 'order-of-the-arrow' ) === array_column( $sma_data['there'], 'key' ) && ! in_array( 'Order of the Arrow', array_column( $sma_discovery->drafts, 'title' ), true ) );
	$sma_draft = $sma_discovery->drafts[ $sma_parent ];
	sma_check( 'A draft carries the fields of contract 5.6, version 1.3.0', 'sm-hds/collection-recommendation/1' === $sma_draft['schema'] && 'secondary' === $sma_draft['placement'] && 'navigation_grid' === $sma_draft['presentation'] && 'lodge' === $sma_draft['source']['entity_type'] && 'hide' === $sma_draft['when_empty'] && true === $sma_draft['directory_link'] && true === $sma_draft['search_box'] && is_bool( $sma_draft['inherit_parent_source'] ) && false === $sma_draft['featured'], wp_json_encode( $sma_draft ) );
	$sma_draft = $sma_discovery->drafts[ $sma_made['councils-by-state']['collection_id'] ];
	sma_check( 'A grouping is sent as names in groups: councils, by state, under the draft of "Council Memories"', 'grouping' === $sma_draft['placement'] && 'grouped_directory' === $sma_draft['presentation'] && 'council' === $sma_draft['source']['entity_type'] && 'state' === $sma_draft['source']['group_by'] && 'name' === $sma_draft['source']['group_order'] && $sma_made['council-memories']['collection_id'] === $sma_draft['parent_collection_id'], wp_json_encode( $sma_draft ) );
	$sma_draft = $sma_discovery->drafts[ $sma_made[ $sma_featured ]['collection_id'] ];
	sma_check( 'The card of the name that holds most memories is a featured page of one name, with no card text (a historian writes it) and no reason in it', true === $sma_draft['featured'] && 'historical_entity' === $sma_draft['presentation'] && 'nested' === $sma_draft['placement'] && '' === $sma_draft['description'], wp_json_encode( $sma_draft ) );
	$sma_draft = $sma_discovery->drafts[ $sma_made[ $sma_own ]['collection_id'] ];
	sma_check( 'The hand-written line lists by conditions on terms the memories carry, and expects the number counted by hand', 2 === count( $sma_draft['source']['conditions'] ) && $sma_hand === $sma_draft['expected_public_count'] && 'content_listing' === $sma_draft['presentation'] );
	sma_check( 'The lines are "Sent on" with the number of their draft, and stay so when the tree is worked out again', 'sent' === $sma_store->line( $sma_run_id, 'lodge-memories' )['status'] && 'collection:' . $sma_parent === $sma_store->line( $sma_run_id, 'lodge-memories' )['sent_ref'] && null === $sma_services->hierarchy_builder()->build( $sma_run ) && 'sent' === $sma_store->line( $sma_run_id, $sma_featured )['status'] && 'sent' === $sma_store->line( $sma_run_id, 'conclaves' )['status'] );
	sma_check( 'Pressed again with nothing waiting: nothing is made, and the answer says so', 409 === ( $sma_response = sma_call( 'POST', '/hierarchy/drafts' ) )->get_status() && 6 === count( $sma_discovery->drafts ) && false !== strpos( $sma_response->get_data()['errors'][0]['message'], 'No approved line is waiting' ) );
	sma_check( 'A line that was sent on can no longer be changed or removed here', 409 === sma_call( 'POST', '/hierarchy/lines/conclaves/decision', array( 'decision' => 'new' ) )->get_status() && 409 === sma_call( 'POST', '/hierarchy/lines/' . $sma_own . '/remove' )->get_status() );

	echo "Removing a hand-written line, and the smallest sub-collection\n";
	$sma_response = sma_call( 'POST', '/hierarchy/manual', array( 'title' => 'Test: a line to remove', 'parent_key' => '', 'presentation' => 'content_listing', 'lists' => 'phrases', 'phrases' => 'wood badge, woodbadge', 'conditions' => array() ) );
	$sma_second   = (string) ( $sma_response->get_data()['key'] ?? '' );
	$sma_line     = $sma_store->line( $sma_run_id, $sma_second );
	sma_check( 'A hand-written line that lists by words needs a new subject, with the words as its rule', 200 === $sma_response->get_status() && $sma_line && 'subject' === $sma_line['details']['needs']['kind'] && 'primary' === $sma_line['placement'] && array( 'wood badge', 'woodbadge' ) === $sma_line['details']['needs']['phrases'], wp_json_encode( $sma_line['details']['needs'] ?? null ) );
	$sma_response = sma_call( 'POST', '/hierarchy/lines/' . $sma_second . '/remove' );
	sma_check( '"Remove my recommendation" takes it out of the tree; a line of the scan cannot be removed', 200 === $sma_response->get_status() && null === $sma_store->line( $sma_run_id, $sma_second ) && 404 === sma_call( 'POST', '/hierarchy/lines/camp-staff/remove' )->get_status() && $sma_store->line( $sma_run_id, 'camp-staff' ) );
	$sma_small = $sma_store->line( $sma_run_id, 'camporees-local-events' );
	$sma_count = (int) $sma_small['signals']['public_documents'];
	$sma_services->settings()->save( array( 'batch_size' => $sma_services->settings()->batch_size(), 'time_limit' => $sma_services->settings()->time_limit(), 'smallest_sub_collection' => $sma_count + 1 ) );
	$sma_services->manual_recommendations()->rebuild();
	sma_check( sprintf( 'With the smallest sub-collection at %d, "Camporees and Local Events" (%d) is listed under "Not enough yet" with its number', $sma_count + 1, $sma_count ), 'not_enough' === $sma_store->line( $sma_run_id, 'camporees-local-events' )['details']['verdict'] && $sma_count === (int) $sma_store->line( $sma_run_id, 'camporees-local-events' )['signals']['public_documents'] );
	$sma_services->settings()->save( array( 'batch_size' => $sma_services->settings()->batch_size(), 'time_limit' => $sma_services->settings()->time_limit(), 'smallest_sub_collection' => $sma_smallest ) );
	$sma_services->manual_recommendations()->rebuild();
	sma_check( 'Set back, it is recommended again', 'recommended' === $sma_store->line( $sma_run_id, 'camporees-local-events' )['details']['verdict'] );
	sma_check( 'A smallest sub-collection of 0, or of letters, is refused', 'smallest_sub_collection' === $sma_services->settings()->refused_field( array( 'batch_size' => '10', 'time_limit' => '5', 'smallest_sub_collection' => '0' ) ) && 'smallest_sub_collection' === $sma_services->settings()->refused_field( array( 'batch_size' => '10', 'time_limit' => '5', 'smallest_sub_collection' => 'five' ) ) && '' === $sma_services->settings()->refused_field( array( 'batch_size' => '10', 'time_limit' => '5', 'smallest_sub_collection' => '5' ) ) );
} finally {
	// Leave nothing of the tests: no decision, no hand-written line; the settings as they were.
	wp_set_current_user( 0 );
	$wpdb->query( "DELETE FROM {$sma_t_dec}" );
	$wpdb->query( "DELETE FROM {$sma_t_manual}" );
	$wpdb->query( "UPDATE {$sma_t_rec} SET status = 'new', decided_by = 0, decided_at = NULL, sent_ref = '', sent_note = ''" );
	foreach ( $sma_kept_decisions as $sma_row ) {
		$wpdb->insert( $sma_t_dec, $sma_row );
	}
	foreach ( $sma_kept_manual as $sma_row ) {
		$wpdb->insert( $sma_t_manual, $sma_row );
	}
	if ( null === $sma_kept_settings ) {
		delete_option( 'sma_settings' );
	} else {
		update_option( 'sma_settings', $sma_kept_settings );
	}
	$sma_latest = $sma_runs->latest_with_status( RunRepository::COMPLETED );
	if ( $sma_latest ) {
		$sma_fresh = new Services();
		$sma_fresh->hierarchy_builder()->build( $sma_latest );
		$sma_fresh->recommendations()->apply_decisions( (int) $sma_latest['id'] );
	}
	restore_error_handler();
}

echo "After the tests\n";
$sma_outside = array();
foreach ( $GLOBALS['sma_wrote_outside'] as $sma_table => $sma_statements ) {
	$sma_outside[] = $sma_table . ' (' . count( $sma_statements ) . '): ' . $sma_statements[0];
}
sma_check( 'Every statement of these tests that writes went to the tables of this plugin or to its own setting (' . number_format( $GLOBALS['sma_writes'] ) . ' looked at)', $GLOBALS['sma_writes'] > 0 && array() === $sma_outside, implode( "\n          ", $sma_outside ) );
sma_check( 'The decisions and hand-written lines from before the tests are back, and nothing of the tests is left', count( $sma_kept_decisions ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec}" ) && count( $sma_kept_manual ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_manual}" ) && $sma_kept_settings === get_option( 'sma_settings', null ) );
$sma_after = sma_existing_data();
$sma_parts = array();
foreach ( $sma_before as $sma_part => $sma_numbers ) {
	if ( $sma_numbers !== $sma_after[ $sma_part ] ) {
		$sma_parts[] = $sma_part . ' (' . $sma_numbers['n'] . ' rows before, ' . $sma_after[ $sma_part ]['n'] . ' after)';
	}
}
sma_check( 'Posts, post settings, terms and term links are exactly as before the tests (other sessions share this database; a difference here with no outside write above is theirs)', array() === $sma_parts, implode( '; ', $sma_parts ) );

echo "\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
