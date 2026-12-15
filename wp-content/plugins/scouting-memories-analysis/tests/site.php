<?php
/**
 * Tests on a real site: the scan, the reports, the API, the rights and the screen.
 *
 * Run (from the site's folder):
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/site.php            quick scans (under a minute)
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/site.php full       full scans (about fifteen minutes)
 *
 * The Card Discovery Laboratory has its own tests: tests/laboratory.php.
 *
 * It runs two scans: one from start to end, and one that is stopped part-way, has a step
 * "die" on it, and is then let go on by fresh code, as a new page load would. The two must
 * end with the same numbers. It writes only to this plugin's own tables. It will not start
 * while a scan is waiting part-way, because starting a scan cancels the one that waits.
 */

use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Capabilities;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Sql;
use ScoutingMemories\Analysis\Presentation\Admin\ArchiveAnalysisScreen;
use ScoutingMemories\Analysis\Presentation\Admin\CsvExport;
use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! defined( 'SMA_VERSION' ) ) {
	echo "Scouting Memories Analysis is switched off. Switch it on first.\n";
	exit( 1 );
}

// The file runs inside a function of WP-CLI, so what the helper functions share is kept in $GLOBALS.
$GLOBALS['sma_checks'] = 0;
$GLOBALS['sma_failed'] = array();

function sma_check( string $what, bool $is, string $detail = '' ): void {
	++$GLOBALS['sma_checks'];
	echo ( $is ? '  ok      ' : '  FAILED  ' ) . $what . ( ! $is && '' !== $detail ? "\n          " . $detail : '' ) . "\n";
	if ( ! $is ) {
		$GLOBALS['sma_failed'][] = $what;
	}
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
		'user settings' => $wpdb->get_row( "SELECT COUNT(*) n, SUM(CRC32(CONCAT_WS('|',umeta_id,user_id,meta_key,CRC32(IFNULL(meta_value,''))))) c FROM {$wpdb->usermeta} WHERE meta_key NOT IN ('session_tokens')", ARRAY_A ),
	);
}

/**
 * Which parts differ, and which kinds of post were changed since a moment. This plugin
 * writes no post at all, so a changed post is the work of a person or of another plugin
 * (three sessions share this test database); the line says of which kind it is.
 */
function sma_what_changed( array $before, array $after, string $since_gmt ): string {
	global $wpdb;
	$parts = array();
	foreach ( $before as $part => $numbers ) {
		if ( $numbers !== ( $after[ $part ] ?? null ) ) {
			$parts[] = $part . ' (' . $numbers['n'] . ' rows before, ' . ( $after[ $part ]['n'] ?? '?' ) . ' after)';
		}
	}
	$kinds = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_type, COUNT(*) n FROM {$wpdb->posts} WHERE post_modified_gmt >= %s GROUP BY post_type", $since_gmt ) ) as $row ) {
		$kinds[] = $row->n . ' of the kind "' . $row->post_type . '"';
	}
	return 'Differs: ' . implode( '; ', $parts ) . '. Posts changed since the tests began: ' . ( $kinds ? implode( ', ', $kinds ) : 'none' ) . '.';
}

/** Everything a scan stored, in numbers that do not depend on row numbers. */
function sma_totals( int $run_id ): array {
	global $wpdb;
	$t = Schema::table( 'terms' );
	$p = Schema::table( 'term_documents' );
	$d = Schema::table( 'documents' );
	$v = Schema::table( 'subject_values' );
	$c = Schema::table( 'cooccurrence' );
	$r = Schema::table( 'recommendations' );
	return array(
		'phrases'           => $wpdb->get_row( "SELECT COUNT(*) n, SUM(document_frequency) memories, SUM(public_document_frequency) public_memories, SUM(total_frequency) times, SUM(in_title) titles, SUM(in_subject) subject, SUM(in_ocr) pdf, SUM(passing_documents) passing, SUM(typed) typed, SUM(CRC32(CONCAT_WS('|',term,document_frequency,public_document_frequency,total_frequency,best_tfidf,in_title,in_subject,in_ocr,passing_documents,matched_entry_key,known_as))) c FROM {$t} WHERE run_id = {$run_id}", ARRAY_A ),
		'phrase_memories'   => $wpdb->get_row( "SELECT COUNT(*) n, SUM(td.frequency) times, SUM(CRC32(CONCAT_WS('|',t.term,td.post_id,td.frequency,td.fields))) c FROM {$p} td JOIN {$t} t ON t.id = td.term_id WHERE t.run_id = {$run_id}", ARRAY_A ),
		'memories'          => $wpdb->get_row( "SELECT COUNT(*) n, SUM(is_public) public_memories, SUM(tokens) words, SUM(has_ocr) with_pdf, SUM(CRC32(CONCAT_WS('|',post_id,content_hash,is_public,tokens,has_subject,has_ocr,coverage,disagreements))) c FROM {$d} WHERE run_id = {$run_id}", ARRAY_A ),
		'subject_values'    => $wpdb->get_row( "SELECT COUNT(*) n, SUM(documents) memories, SUM(CRC32(CONCAT_WS('|',raw_value,normalized_value,documents,public_documents))) c FROM {$v} WHERE run_id = {$run_id}", ARRAY_A ),
		'found_together'    => $wpdb->get_row( "SELECT COUNT(*) n, SUM(x.documents) memories, SUM(CRC32(CONCAT_WS('|',LEAST(a.term,b.term),GREATEST(a.term,b.term),x.documents))) c FROM {$c} x JOIN {$t} a ON a.id = x.term_a JOIN {$t} b ON b.id = x.term_b WHERE x.run_id = {$run_id}", ARRAY_A ),
		'recommendations'   => $wpdb->get_row( "SELECT COUNT(*) n, SUM(score) score, SUM(CRC32(CONCAT_WS('|',type,subject_key,title,score,signals,evidence))) c FROM {$r} WHERE run_id = {$run_id}", ARRAY_A ),
	);
}

/** Lets a scan go on until it is finished. @return array<string,mixed> The last answer. */
function sma_finish( Services $services, int $max_steps = 100000 ): array {
	$answer = array();
	for ( $step = 0; $step < $max_steps; $step++ ) {
		$answer = $services->scans()->step();
		if ( ! $answer['ok'] || RunRepository::RUNNING !== $answer['run']['status'] ) {
			break;
		}
	}
	return $answer;
}

set_error_handler(
	static function ( int $number, string $message, string $file, int $line ): bool {
		if ( false !== strpos( $file, 'scouting-memories-analysis' ) ) {
			sma_check( 'No PHP warning from the plugin', false, "{$message} in {$file}:{$line}" );
		}
		return false;
	}
);

$sma_mode = 'full' === ( $args[0] ?? '' ) ? ScanStage::MODE_FULL : ScanStage::MODE_METADATA;
$sma_runs = new RunRepository();
if ( $sma_runs->latest_with_status( RunRepository::RUNNING ) ) {
	echo "A scan is waiting part-way. Let it finish (wp sm-analysis scan) or cancel it (wp sm-analysis cancel), then run the tests again.\n";
	exit( 1 );
}

// Every statement this process sends that writes anything, and to which table. Three
// sessions share the test database, so a count of "what existed" can differ because of
// somebody else; what THIS process wrote is known for certain.
$GLOBALS['sma_writes']       = 0;
$GLOBALS['sma_wrote_outside'] = array();
add_filter(
	'query',
	static function ( $statement ) {
		global $wpdb;
		if ( preg_match( '/^\s*(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE|DELETE\s+(?:\w+\s+)?FROM|(?:ALTER|CREATE|DROP|TRUNCATE|RENAME)\s+TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)\s+`?(\w+)/i', (string) $statement, $found ) ) {
			++$GLOBALS['sma_writes'];
			if ( 0 !== strpos( $found[1], $wpdb->prefix . 'sma_' ) ) {
				$GLOBALS['sma_wrote_outside'][ $found[1] ][] = substr( preg_replace( '/\s+/', ' ', (string) $statement ), 0, 160 );
			}
		}
		return $statement;
	}
);

$sma_before    = sma_existing_data();
$sma_began_gmt = gmdate( 'Y-m-d H:i:s' );
$sma_completed = array();
add_action(
	'sm_analysis_run_completed',
	static function ( $run_id ) use ( &$sma_completed ): void {
		$sma_completed[] = (int) $run_id;
	}
);

echo "Tables and contract\n";
sma_check( 'All twelve tables are there', Schema::is_complete() && 12 === count( Schema::row_counts() ) );
sma_check( 'The plugin reports contract 1.3.0', '1.3.0' === ( apply_filters( 'sm_hds_contract_versions', array() )['scouting-memories-analysis'] ?? '' ) );

echo "Scan A: from start to end ({$sma_mode})\n";
$sma_a      = new Services();
$sma_start  = microtime( true );
$sma_answer = $sma_a->scans()->start( $sma_mode, 0 );
sma_check( 'A scan starts', $sma_answer['ok'] && RunRepository::RUNNING === $sma_answer['run']['status'] );
$sma_run_a  = (int) $sma_answer['run']['run_id'];
$sma_answer = sma_finish( $sma_a );
sma_check( 'It finishes', ( $sma_answer['ok'] ?? false ) && RunRepository::COMPLETED === $sma_answer['run']['status'], wp_json_encode( $sma_answer['errors'] ?? array() ) );
sma_check( 'The action sm_analysis_run_completed fired once, with the scan number', array( $sma_run_a ) === $sma_completed );
$sma_totals_a = sma_totals( $sma_run_a );
printf( "          %d memories, %d phrases, %d recommendations, %.0f seconds\n", $sma_totals_a['memories']['n'], $sma_totals_a['phrases']['n'], $sma_totals_a['recommendations']['n'], microtime( true ) - $sma_start );

echo "Scan B: stopped part-way, a step dies, then fresh code lets it go on\n";
$sma_b      = new Services();
$sma_answer = $sma_b->scans()->start( $sma_mode, 0 );
$sma_run_b  = (int) $sma_answer['run']['run_id'];
sma_finish( $sma_b, 7 );
$sma_part = $sma_runs->find( $sma_run_b );
sma_check( 'After seven steps it waits part-way', RunRepository::RUNNING === $sma_part['status'] && $sma_part['cursor_post_id'] > 0 );

// A step that is still running (or that died without letting go) holds the scan.
$sma_runs->take( $sma_run_b, 300 );
$sma_answer = ( new Services() )->scans()->step();
sma_check( 'While one step holds the scan, a second step is refused as "busy"', ! $sma_answer['ok'] && 'busy' === $sma_answer['errors'][0]['code'] );
sma_check( 'The refused step changed nothing', $sma_part['cursor_post_id'] === $sma_runs->find( $sma_run_b )['cursor_post_id'] );
$sma_runs->release( $sma_run_b ); // The hold ends by itself after its time; the test does not wait for that.

// A step that fails half-way is undone as a whole.
$sma_documents = Schema::table( 'documents' );
global $wpdb;
$sma_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_documents} WHERE run_id = {$sma_run_b}" );
Sql::begin();
$wpdb->query( "DELETE FROM {$sma_documents} WHERE run_id = {$sma_run_b}" );
Sql::roll_back();
sma_check( 'A step that is rolled back leaves the scan as it was', $sma_rows === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_documents} WHERE run_id = {$sma_run_b}" ) && $sma_rows > 0 );

// Go on a few steps at a time, each time with freshly built code, as separate page loads do.
do {
	$sma_answer = sma_finish( new Services(), 11 );
} while ( ( $sma_answer['ok'] ?? false ) && RunRepository::RUNNING === $sma_answer['run']['status'] );
sma_check( 'It finishes', ( $sma_answer['ok'] ?? false ) && RunRepository::COMPLETED === $sma_answer['run']['status'], wp_json_encode( $sma_answer['errors'] ?? array() ) );
$sma_totals_b = sma_totals( $sma_run_b );
foreach ( $sma_totals_a as $sma_name => $sma_numbers ) {
	sma_check( "Same totals after stopping and going on: {$sma_name}", $sma_numbers === $sma_totals_b[ $sma_name ], wp_json_encode( $sma_numbers ) . ' / ' . wp_json_encode( $sma_totals_b[ $sma_name ] ) );
}
sma_check( 'No SQL statement was longer than 16,000 characters', Sql::$longest > 0 && Sql::$longest < 16000, 'longest: ' . Sql::$longest );
echo '          longest statement: ' . Sql::$longest . " characters\n";

echo "Housekeeping\n";
$sma_table = Schema::table( 'runs' );
sma_check( 'At most three finished scans are kept', (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_table} WHERE status = 'completed'" ) <= 3 );
sma_check( 'No cancelled scan is left', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_table} WHERE status = 'cancelled'" ) );
sma_check( 'No rows are left of scans that are gone', 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'documents' ) . " WHERE run_id NOT IN ( SELECT id FROM {$sma_table} )" ) && 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'terms' ) . " WHERE run_id NOT IN ( SELECT id FROM {$sma_table} )" ) );

echo "Only memories the public may see are counted\n";
$sma_services = new Services();
$sma_run      = $sma_runs->find( $sma_run_b );
$sma_restrict = esc_sql( \ScoutingMemories\Analysis\Config::meta_key( 'restriction' ) );
$sma_public   = "p.post_type = 'post' AND p.post_status = 'publish' AND p.post_password = '' AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '{$sma_restrict}' AND m.meta_value <> '' )";
sma_check( 'The scan counts as public exactly the published memories with no password and no role limit', (int) $sma_run['public_documents'] === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$sma_public}" ) );
sma_check( 'It read more memories than the public may see (drafts and the like are read, not counted)', $sma_run['documents'] > $sma_run['public_documents'] );

$sma_reader = new ReflectionMethod( $sma_services->reader(), 'record' );
$sma_reader->setAccessible( true );
$sma_post   = (object) array( 'ID' => 999999999, 'post_title' => 'Jamboree', 'post_excerpt' => '', 'post_content' => '', 'post_status' => 'publish', 'post_password' => '' );
sma_check( 'A published memory is public', true === $sma_reader->invoke( $sma_services->reader(), $sma_post, array(), array(), array() )->document->is_public );
sma_check( 'The same memory limited to a role is not public', false === $sma_reader->invoke( $sma_services->reader(), $sma_post, array( \ScoutingMemories\Analysis\Config::meta_key( 'restriction' ) => array( 'historian' ) ), array(), array() )->document->is_public );

$sma_cards   = $sma_services->recommendations()->page( $sma_run_b, array( 'type' => 'discovery_card', 'limit' => 500 ) );
$sma_samples = array();
foreach ( $sma_cards['rows'] as $sma_card ) {
	$sma_samples = array_merge( $sma_samples, (array) $sma_card['evidence']['sample_post_ids'] );
}
$sma_samples = array_values( array_unique( array_map( 'intval', $sma_samples ) ) );
$sma_hidden  = 0;
foreach ( array_chunk( $sma_samples, 500 ) as $sma_piece ) {
	$sma_hidden += count( $sma_piece ) - (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.ID IN (" . implode( ',', $sma_piece ) . ") AND {$sma_public}" );
}
sma_check( 'Every sample memory of every candidate is one the public may see (' . count( $sma_samples ) . ' checked)', $sma_samples && 0 === $sma_hidden );

$sma_p = Schema::table( 'term_documents' );
$sma_d = Schema::table( 'documents' );
$sma_wrong = 0;
foreach ( array_slice( $sma_cards['rows'], 0, 40 ) as $sma_card ) {
	if ( ! empty( $sma_card['details']['other_spellings'] ) ) {
		continue; // A plural counted with it: its memories are two phrases' memories together.
	}
	$sma_term   = (int) $sma_card['details']['term_id'];
	$sma_counts = $wpdb->get_row( "SELECT SUM(d.is_public) public_memories, SUM(d.is_public AND (td.fields & 9) <> 0) named FROM {$sma_p} td JOIN {$sma_d} d ON d.run_id = {$sma_run_b} AND d.post_id = td.post_id WHERE td.term_id = {$sma_term}", ARRAY_A );
	if ( (int) $sma_counts['named'] !== (int) $sma_card['signals']['primary_documents'] || (int) $sma_counts['public_memories'] !== (int) $sma_card['signals']['primary_documents'] + (int) $sma_card['signals']['secondary_documents'] ) {
		++$sma_wrong;
	}
}
sma_check( 'A candidate\'s counts are its public memories only (the first 40 counted again by hand)', 0 === $sma_wrong );

echo "The API (shared contract 6.3) and recommendations (5.5)\n";
$sma_api = apply_filters( 'sm_analysis_api', null );
sma_check( 'apply_filters( \'sm_analysis_api\', null ) gives the API', is_object( $sma_api ) && method_exists( $sma_api, 'contract_version' ) && method_exists( $sma_api, 'latest_run' ) && method_exists( $sma_api, 'recommendations' ) );
sma_check( 'contract_version() is 1.3.0', '1.3.0' === $sma_api->contract_version() );
$sma_latest = $sma_api->latest_run();
sma_check( 'latest_run() has run_id, status, finished_at, documents, public_documents', array( 'run_id', 'status', 'finished_at', 'documents', 'public_documents' ) === array_keys( (array) $sma_latest ) && $sma_run_b === $sma_latest['run_id'] && 'completed' === $sma_latest['status'] );
$sma_shape = true;
$sma_types = array();
foreach ( array( 'subject', 'taxonomy_term', 'classification_rule', 'discovery_card' ) as $sma_type ) {
	foreach ( $sma_api->recommendations( array( 'type' => $sma_type, 'limit' => 25 ) ) as $sma_one ) {
		$sma_types[ $sma_one['type'] ] = true;
		$sma_shape                     = $sma_shape
			&& array( 'schema', 'recommendation_id', 'run_id', 'type', 'title', 'score', 'signals', 'evidence', 'proposal', 'status', 'origin', 'missing_data' ) === array_keys( $sma_one )
			&& 'sm-hds/recommendation/1' === $sma_one['schema'] && $sma_type === $sma_one['type'] && in_array( $sma_one['status'], array( 'new', 'approved', 'rejected', 'sent' ), true )
			&& is_int( $sma_one['score'] ) && $sma_one['score'] >= 0 && $sma_one['score'] <= 100
			&& array( 'public_documents', 'primary_documents', 'secondary_documents', 'registry_available', 'reliability', 'overlap' ) === array_keys( $sma_one['signals'] )
			&& array( 'terms', 'sample_post_ids' ) === array_keys( $sma_one['evidence'] ) && count( $sma_one['evidence']['sample_post_ids'] ) <= 20
			&& array( 'term', 'document_frequency', 'tfidf' ) === array_keys( $sma_one['evidence']['terms'][0] )
			&& ! empty( $sma_one['proposal']['schema'] );
	}
}
sma_check( 'Every recommendation has exactly the entries of contract 5.5', $sma_shape );
sma_check( 'All four kinds are there: subject, taxonomy_term, classification_rule, discovery_card', 4 === count( $sma_types ) );
$sma_page_1 = $sma_api->recommendations( array( 'limit' => 5 ) );
$sma_page_2 = $sma_api->recommendations( array( 'limit' => 5, 'offset' => 5 ) );
sma_check( 'limit and offset page through them, highest score first', 5 === count( $sma_page_1 ) && 5 === count( $sma_page_2 ) && $sma_page_1[0]['recommendation_id'] !== $sma_page_2[0]['recommendation_id'] && $sma_page_1[0]['score'] >= $sma_page_2[0]['score'] );
$sma_card = $sma_api->recommendations( array( 'type' => 'discovery_card', 'limit' => 1 ) )[0]['proposal'] ?? array();
sma_check( 'A card proposal has exactly the entries of contract 5.6', array( 'schema', 'title', 'description', 'placement', 'parent_collection_id', 'parent_recommendation_id', 'collection_type', 'source', 'show_categories', 'expected_public_count' ) === array_keys( $sma_card ) && 'sm-hds/collection-recommendation/1' === $sma_card['schema'] );
sma_check( 'The scan made no term and no collection', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'sm_collection' AND post_date_gmt >= '" . esc_sql( gmdate( 'Y-m-d H:i:s', (int) $sma_start ) ) . "'" ) );

echo "Rights by role\n";
$sma_role = static function ( string $role ): WP_User {
	$user        = new WP_User();
	$user->roles = array( $role );
	return $user;
};
sma_check( 'Administrator: reports, scans, decisions', $sma_role( 'administrator' )->has_cap( Capabilities::VIEW_REPORTS ) && $sma_role( 'administrator' )->has_cap( Capabilities::RUN_SCANS ) && $sma_role( 'administrator' )->has_cap( Capabilities::DECIDE ) );
sma_check( 'Manager: reports, scans, decisions', $sma_role( 'manager' )->has_cap( Capabilities::VIEW_REPORTS ) && $sma_role( 'manager' )->has_cap( Capabilities::RUN_SCANS ) && $sma_role( 'manager' )->has_cap( Capabilities::DECIDE ) );
sma_check( 'Historian: reports and decisions, no scans', $sma_role( 'historian' )->has_cap( Capabilities::VIEW_REPORTS ) && ! $sma_role( 'historian' )->has_cap( Capabilities::RUN_SCANS ) && $sma_role( 'historian' )->has_cap( Capabilities::DECIDE ) );
sma_check( 'Editor and subscriber: nothing', ! $sma_role( 'editor' )->has_cap( Capabilities::VIEW_REPORTS ) && ! $sma_role( 'subscriber' )->has_cap( Capabilities::VIEW_REPORTS ) && ! $sma_role( 'subscriber' )->has_cap( Capabilities::RUN_SCANS ) );
sma_check( 'No role in the database was given a right', ! isset( get_role( 'administrator' )->capabilities[ Capabilities::VIEW_REPORTS ] ) );

echo "The addresses the screen calls (sm-analysis/v1)\n";
do_action( 'rest_api_init' );
wp_set_current_user( 0 );
sma_check( 'Signed out: refused', in_array( rest_do_request( new WP_REST_Request( 'GET', '/sm-analysis/v1/scan' ) )->get_status(), array( 401, 403 ), true ) );
sma_check( 'Signed out: a step is refused', in_array( rest_do_request( new WP_REST_Request( 'POST', '/sm-analysis/v1/scan/step' ) )->get_status(), array( 401, 403 ), true ) );
$sma_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );
$sma_response = rest_do_request( new WP_REST_Request( 'GET', '/sm-analysis/v1/scan' ) );
sma_check( 'An administrator sees how far the scan is', 200 === $sma_response->get_status() && true === $sma_response->get_data()['ok'] && $sma_run_b === $sma_response->get_data()['run']['run_id'] );
$sma_response = rest_do_request( new WP_REST_Request( 'POST', '/sm-analysis/v1/scan/step' ) );
sma_check( 'A step with no scan waiting answers "not_found" in the shape of contract 5.7', 404 === $sma_response->get_status() && false === $sma_response->get_data()['ok'] && 'not_found' === $sma_response->get_data()['errors'][0]['code'] && '' !== $sma_response->get_data()['errors'][0]['message'] );
$sma_request = new WP_REST_Request( 'POST', '/sm-analysis/v1/scan' );
$sma_request->set_param( 'mode', 'everything' );
sma_check( 'A scan of an unknown kind is refused', 400 === rest_do_request( $sma_request )->get_status() );

// Scan C: a whole scan the way the dashboard page runs it: one request to start, then one
// request for each step until it says "completed".
echo "Scan C: run through the addresses the screen calls ({$sma_mode})\n";
$sma_request = new WP_REST_Request( 'POST', '/sm-analysis/v1/scan' );
$sma_request->set_param( 'mode', $sma_mode );
$sma_response = rest_do_request( $sma_request );
$sma_data     = (array) $sma_response->get_data();
sma_check( 'The screen\'s request starts a scan', 200 === $sma_response->get_status() && true === ( $sma_data['ok'] ?? false ) && RunRepository::RUNNING === ( $sma_data['run']['status'] ?? '' ) );
$sma_run_c      = (int) ( $sma_data['run']['run_id'] ?? 0 );
$sma_steps      = 0;
$sma_slowest    = 0.0;
$sma_most       = 0;
$sma_last_stage = '';
$sma_last_done  = 0;
$sma_per_step   = $sma_services->settings()->batch_size();
$sma_seconds    = $sma_services->settings()->time_limit();
while ( $sma_steps < 2000 && true === ( $sma_data['ok'] ?? false ) && RunRepository::RUNNING === ( $sma_data['run']['status'] ?? '' ) ) {
	$sma_clock    = microtime( true );
	$sma_response = rest_do_request( new WP_REST_Request( 'POST', '/sm-analysis/v1/scan/step' ) );
	$sma_slowest  = max( $sma_slowest, microtime( true ) - $sma_clock );
	$sma_data     = (array) $sma_response->get_data();
	++$sma_steps;
	$sma_stage = (string) ( $sma_data['run']['stage'] ?? '' );
	$sma_done  = (int) ( $sma_data['run']['stage_done'] ?? 0 );
	if ( in_array( $sma_stage, array( 'typed_fields', 'pdf_text' ), true ) && $sma_stage === $sma_last_stage ) {
		$sma_most = max( $sma_most, $sma_done - $sma_last_done );
	}
	$sma_last_stage = $sma_stage;
	$sma_last_done  = $sma_done;
}
sma_check( 'It finishes', RunRepository::COMPLETED === ( $sma_data['run']['status'] ?? '' ), wp_json_encode( $sma_data['errors'] ?? array() ) );
sma_check( "No step read more than {$sma_per_step} memories", $sma_most > 0 && $sma_most <= $sma_per_step, "most: {$sma_most}" );
sma_check( "No step took longer than {$sma_seconds} seconds", $sma_slowest > 0 && $sma_slowest <= $sma_seconds, sprintf( 'slowest: %.1f', $sma_slowest ) );
sma_check( 'It ends with the same totals as scan A', $sma_totals_a === sma_totals( $sma_run_c ) );
printf( "          %d steps, at most %d memories in a step, the slowest step %.1f seconds\n", $sma_steps, $sma_most, $sma_slowest );

echo "The screen and the reports\n";
$sma_screen = new ArchiveAnalysisScreen( $sma_services );
$sma_jam    = $sma_services->reports()->phrase_detail()->by_phrase( $sma_run, 'Jamboree' );
$sma_views  = array(
	'Scan'                => array(),
	'Settings and checks' => array( 'report' => 'settings' ),
	'One phrase'          => array( 'view' => 'phrase', 'id' => (string) ( $sma_jam['term_id'] ?? 0 ) ),
	'One candidate'       => array( 'view' => 'candidate', 'id' => (string) ( $sma_cards['rows'][0]['recommendation_id'] ?? 0 ) ),
);
foreach ( $sma_services->reports()->all() as $sma_report ) {
	$sma_views[ $sma_report->title() ]              = array( 'report' => $sma_report->key() );
	$sma_views[ $sma_report->title() . ', page 2' ] = array( 'report' => $sma_report->key(), 'paged' => '2' );
}
foreach ( $sma_views as $sma_name => $sma_get ) {
	$_GET = array_merge( array( 'page' => ArchiveAnalysisScreen::PAGE ), $sma_get );
	ob_start();
	$sma_screen->render();
	$sma_html = (string) ob_get_clean();
	sma_check( "The page draws: {$sma_name}", strlen( $sma_html ) > 1500 && false !== strpos( $sma_html, '<h1>Archive Analysis</h1>' ) && false === strpos( $sma_html, 'Fatal error' ) );
}
$_GET = array();
sma_check( '"jamboree" is a phrase with its memories', $sma_jam && $sma_jam['public_memories'] >= 40 && count( $sma_jam['memory_rows'] ) >= 40 );
sma_check( '"Jamboree" is a candidate collection', null !== $sma_services->reports()->candidate_detail()->by_title( $sma_run, 'Jamboree' ) );

foreach ( $sma_services->reports()->all() as $sma_report ) {
	$sma_lines = 0;
	$sma_width = true;
	foreach ( CsvExport::lines( $sma_report, $sma_run, array( 'show' => '', 'search' => '', 'limit' => 500, 'offset' => 0 ) ) as $sma_line ) {
		$sma_width = $sma_width && count( $sma_line ) === count( $sma_report->columns() );
		++$sma_lines;
	}
	$sma_total = $sma_report->page( $sma_run, array( 'limit' => 1 ) )['total'];
	sma_check( sprintf( 'CSV of "%s": a heading line and all %d rows', $sma_report->title(), $sma_total ), $sma_width && $sma_lines === 1 + min( $sma_total, CsvExport::MAX_ROWS ) );
}
sma_check( 'A CSV cell that looks like a formula is made plain text', "'=1+1" === CsvExport::safe( '=1+1' ) && '-5' === CsvExport::safe( '-5' ) && 'Camping' === CsvExport::safe( 'Camping' ) );

echo "A candidate's memories\n";
$sma_differ = array();
$sma_plural = 0;
foreach ( array_slice( $sma_cards['rows'], 0, 60 ) as $sma_card ) {
	$sma_phrases = array_map( 'intval', (array) ( $sma_card['details']['term_ids'] ?? array() ) );
	$sma_about   = (int) ( $sma_card['signals']['primary_documents'] ?? 0 ) + (int) ( $sma_card['signals']['secondary_documents'] ?? 0 );
	$sma_listed  = $sma_phrases ? (int) $sma_services->term_queries()->memories_of_any( $sma_run_b, $sma_phrases, 1, 0, true )['total'] : -1;
	$sma_plural += count( $sma_phrases ) > 1 ? 1 : 0;
	if ( $sma_listed !== $sma_about || ! in_array( (int) ( $sma_card['details']['term_id'] ?? 0 ), $sma_phrases, true ) ) {
		$sma_differ[] = $sma_card['title'] . ': ' . $sma_about . ' are about it, ' . $sma_listed . ' are listed';
	}
}
sma_check( 'Each of the first 60 candidates lists as many public memories as it says are about it, a plural counted with its singular', count( $sma_cards['rows'] ) > 0 && array() === $sma_differ, implode( '; ', array_slice( $sma_differ, 0, 5 ) ) );
printf( "          %d of them are a plural and a singular counted as one\n", $sma_plural );

echo "What candidates and lines share with the published collections\n";
$sma_bad    = array();
$sma_member = array();
foreach ( $sma_services->collection_members()->published( $sma_run_b ) as $sma_collection ) {
	$sma_member[ $sma_collection['collection_id'] ] = $sma_collection;
	$sma_count = $sma_services->collections()->visitors_see( $sma_collection['collection_id'] );
	if ( count( $sma_collection['set'] ) !== (int) $sma_count ) {
		$sma_bad[] = $sma_collection['title'] . ' ' . count( $sma_collection['set'] ) . ', visitors ' . wp_json_encode( $sma_count );
	}
}
sma_check( sprintf( 'Both tabs compare with what each of the %d published collections really lists: as many memories as visitors see, conditions, subjects under a subject and names on record included', count( $sma_member ) ), count( $sma_member ) > 0 && array() === $sma_bad, implode( '; ', $sma_bad ) );

// The same by hand: WordPress itself finds the memories of each collection that names terms or conditions.
$sma_by_wp = array();
foreach ( $sma_member as $sma_id => $sma_collection ) {
	if ( '' !== $sma_collection['entity_type'] || ( ! $sma_collection['terms'] && ! $sma_collection['conditions'] ) ) {
		continue;
	}
	$sma_query = array( 'relation' => 'AND' );
	$sma_terms = array( 'relation' => 'all' === $sma_collection['match'] ? 'AND' : 'OR' );
	foreach ( $sma_collection['terms'] as $sma_term ) {
		$sma_terms[] = array( 'taxonomy' => $sma_term['taxonomy'], 'field' => 'slug', 'terms' => $sma_term['slug'] );
	}
	if ( $sma_collection['terms'] ) {
		$sma_query[] = $sma_terms;
	}
	foreach ( $sma_collection['conditions'] as $sma_term ) {
		$sma_query[] = '*' === $sma_term['slug']
			? array( 'taxonomy' => $sma_term['taxonomy'], 'operator' => $sma_term['has'] ? 'EXISTS' : 'NOT EXISTS' )
			: array( 'taxonomy' => $sma_term['taxonomy'], 'field' => 'slug', 'terms' => $sma_term['slug'], 'operator' => $sma_term['has'] ? 'IN' : 'NOT IN' );
	}
	$sma_by_wp[ $sma_id ] = array_intersect_key( array_flip( get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'tax_query' => $sma_query ) ) ), $sma_services->set_resolver()->everything() );
}
$sma_bad   = array();
$sma_stored = $wpdb->get_results( $wpdb->prepare( 'SELECT title, signals, details FROM ' . Schema::table( 'recommendations' ) . " WHERE run_id = %d AND type = 'discovery_card'", $sma_run_b ) );
foreach ( $sma_stored as $sma_stored_card ) {
	$sma_mine = array();
	foreach ( $sma_services->term_queries()->public_memories( $sma_run_b, array_map( 'intval', json_decode( $sma_stored_card->details, true )['term_ids'] ) ) as $sma_some ) {
		$sma_mine += $sma_some;
	}
	$sma_said = array_column( array_filter( json_decode( $sma_stored_card->signals, true )['overlap'], static fn( array $one ): bool => isset( $one['collection_id'] ) ), 'shared_documents', 'collection_id' );
	foreach ( $sma_by_wp as $sma_id => $sma_set ) {
		if ( count( array_intersect_key( $sma_mine, $sma_set ) ) !== (int) ( $sma_said[ $sma_id ] ?? 0 ) ) {
			$sma_bad[] = $sma_stored_card->title . ' / ' . $sma_member[ $sma_id ]['title'];
		}
	}
}
sma_check( sprintf( 'Tab Candidates: what each of the %d candidates shares with %d published collections is what WordPress finds by hand', count( $sma_stored ), count( $sma_by_wp ) ), count( $sma_stored ) > 0 && count( $sma_by_wp ) >= 10 && array() === $sma_bad, implode( '; ', array_slice( $sma_bad, 0, 5 ) ) );

echo "Settings: what may be saved\n";
$sma_set     = $sma_services->settings();
$sma_most    = \ScoutingMemories\Analysis\Infrastructure\WordPress\Settings::fields()['batch_size'][1];
$sma_refused = static fn( string $batch, string $time ): string => $sma_set->refused_field( array( 'batch_size' => $batch, 'time_limit' => $time ) );
sma_check( 'Two whole numbers inside their limits may be saved', '' === $sma_refused( '10', ' 5 ' ) && '' === $sma_refused( (string) $sma_most, '1' ) );
sma_check( 'A number over the limit, 0, a fraction, a word and an empty box are refused, and the first wrong box is named', 'batch_size' === $sma_refused( (string) ( $sma_most + 1 ), '5' ) && 'batch_size' === $sma_refused( '0', '5' ) && 'time_limit' === $sma_refused( '10', '2.5' ) && 'time_limit' === $sma_refused( '10', 'ten' ) && 'batch_size' === $sma_refused( '', '' ) && 'batch_size' === $sma_refused( '-3', '5' ) );
sma_check(
	'The refusal names the box as the screen does, the numbers allowed, and what was typed',
	sprintf( '"Memories read in one step" must be a whole number from 1 to %d. You typed "26".', $sma_most ) === \ScoutingMemories\Analysis\Infrastructure\WordPress\Settings::refusal( 'batch_size', '26' )
		&& 0 === strpos( \ScoutingMemories\Analysis\Infrastructure\WordPress\Settings::refusal( 'time_limit', ' ' ), '"Seconds one step may take" must be a whole number from 1 to ' )
		&& ' The box was empty.' === substr( \ScoutingMemories\Analysis\Infrastructure\WordPress\Settings::refusal( 'time_limit', ' ' ), -19 )
		&& '' === \ScoutingMemories\Analysis\Infrastructure\WordPress\Settings::refusal( 'something_else', '1' )
);

echo "Nothing that already existed has changed\n";
$sma_outside = array();
foreach ( $GLOBALS['sma_wrote_outside'] as $sma_table => $sma_statements ) {
	$sma_outside[] = $sma_table . ' (' . count( $sma_statements ) . '): ' . $sma_statements[0];
}
sma_check( 'Every statement of these tests that writes went to the tables of this plugin (' . number_format( $GLOBALS['sma_writes'] ) . ' looked at)', $GLOBALS['sma_writes'] > 0 && array() === $sma_outside, implode( "
          ", $sma_outside ) );
$sma_after = sma_existing_data();
sma_check( 'Posts, post settings, terms, term links and user settings are exactly as before the tests', $sma_before === $sma_after, $sma_before === $sma_after ? '' : sma_what_changed( $sma_before, $sma_after, $sma_began_gmt ) );

restore_error_handler();
echo "\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
