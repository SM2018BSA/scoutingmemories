<?php
/**
 * Tests on a real site: the Card Discovery Laboratory (decisions, sending on, everyday
 * words), the "already known" marks, the unknown terminology report and the shared menu.
 *
 * Run (from the site's folder):
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/laboratory.php
 *
 * It runs three quick scans (about half a minute in all). The Taxonomy plugin and the
 * Discovery plugin are NOT touched: for this one process, two stand-ins made in this file
 * answer on the hooks "sm_taxonomy_api" and "sm_discovery_api", so every hand-off can be
 * tried (on, off, refused) without writing anything outside this plugin's own tables. The
 * hand-off to the real Taxonomy plugin is tried once, apart, by tests/taxonomy-handoff.php.
 *
 * The decisions and everyday words that were there before are put back when the tests end.
 */

use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Schema;
use ScoutingMemories\Analysis\Presentation\Admin\ArchiveAnalysisScreen;
use ScoutingMemories\Analysis\Presentation\Admin\LaboratoryScreen;
use ScoutingMemories\Analysis\Presentation\Admin\Menu;
use ScoutingMemories\Analysis\Presentation\Admin\SettingsView;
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

/** Stands in for the Taxonomy plugin's API (shared contract 6.1) in this process only. */
final class Sma_Stand_In_Taxonomy {
	/** @var array<string,array<string,mixed>> */
	public array $entries = array();
	/** @var array<string,array<string,mixed>> */
	public array $rules = array();
	/** @var array<int,array{0:string,1:array<string,mixed>}> */
	public array $calls = array();
	/** Put before every key it hands out, to show the key it answers with is the one used afterwards. */
	public string $prefix = 'dict-';
	/** @var array<string,string> A proposed key => the key of the entry that already holds its name (contract 6.1, version 1.2.0). */
	public array $held = array();
	/** @var array<string,bool> Proposed keys refused with "conflict" and no key, as a Taxonomy plugin before 1.2.0 answers. */
	public array $refused = array();
	/** @var array<string,string> A proposed key => why its entry is refused as "invalid". */
	public array $invalid = array();
	/** While true, nobody may add a rule, as the dictionary answers a person without that right. */
	public bool $no_rules = false;

	public function contract_version(): string {
		return '1.2.0';
	}
	public function vocabulary( array $args = array() ): array {
		$status = (string) ( $args['status'] ?? '' );
		$found  = array_values( array_filter( $this->entries, static fn( array $entry ): bool => '' === $status || $status === $entry['status'] ) );
		return array_slice( $found, (int) ( $args['offset'] ?? 0 ), (int) ( $args['limit'] ?? 100 ) );
	}
	public function find_entry( string $entry_key ): ?array {
		return $this->entries[ $entry_key ] ?? null;
	}
	public function propose_entry( array $entry ): array {
		$this->calls[] = array( 'propose_entry', $entry );
		$key           = $this->prefix . (string) $entry['entry_key'];
		// As the dictionary does: an entry names a domain, and some entries it will not take.
		if ( '' === (string) ( $entry['domain'] ?? '' ) || isset( $this->invalid[ (string) $entry['entry_key'] ] ) ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'invalid', 'message' => $this->invalid[ (string) $entry['entry_key'] ] ?? 'Choose one of the listed domains.' ) ) );
		}
		if ( isset( $this->held[ (string) $entry['entry_key'] ] ) ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'conflict', 'message' => 'Another entry holds this name already.' ) ), 'entry_key' => $this->held[ (string) $entry['entry_key'] ] );
		}
		if ( isset( $this->entries[ $key ] ) || isset( $this->refused[ (string) $entry['entry_key'] ] ) ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'conflict', 'message' => 'There is such an entry already.' ) ) );
		}
		$entry['entry_key']    = $key;
		$this->entries[ $key ] = $entry;
		return array( 'ok' => true, 'errors' => array(), 'entry_key' => $key );
	}
	public function propose_rule( array $rule ): array {
		$this->calls[] = array( 'propose_rule', $rule );
		if ( $this->no_rules ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'not_allowed', 'message' => 'You may not change classification rules.' ) ) );
		}
		if ( ! isset( $this->entries[ (string) $rule['entry_key'] ] ) ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'not_found', 'message' => 'No such entry.' ) ) );
		}
		if ( 0 !== strpos( (string) $rule['rule_key'], (string) $rule['entry_key'] . '/' ) ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'invalid', 'message' => 'A rule key begins with the key of its subject.' ) ) );
		}
		$this->rules[ (string) $rule['rule_key'] ] = $rule;
		return array( 'ok' => true, 'errors' => array(), 'rule_key' => (string) $rule['rule_key'] );
	}
}

/** Stands in for the Discovery plugin's API (shared contract 6.2) in this process only. */
final class Sma_Stand_In_Discovery {
	/** @var array<int,array<string,mixed>> */
	public array $drafts = array();
	public int $next     = 9001;
	/** When above 0: the collection Discovery says is there already ("conflict"). */
	public int $there    = 0;
	/** @var array<int,array{taxonomy:string,slug:string}> The subjects Discovery says it left out of the draft (contract 6.2, version 1.2.0). */
	public array $skip   = array();

	public function contract_version(): string {
		return '1.2.0';
	}
	public function collections( array $args = array() ): array {
		return array();
	}
	public function public_count( array $source, string $category_slug = '' ): int {
		return 0;
	}
	public function create_draft_collection( array $recommendation ): array {
		if ( $this->there > 0 ) {
			return array( 'ok' => false, 'errors' => array( array( 'code' => 'conflict', 'message' => 'A collection for this card is there already.' ) ), 'collection_id' => $this->there, 'edit_url' => 'https://example.test/edit/' . $this->there );
		}
		$id                  = $this->next++;
		$this->drafts[ $id ] = $recommendation;
		$answer              = array( 'ok' => true, 'errors' => array(), 'collection_id' => $id, 'edit_url' => 'https://example.test/edit/' . $id );
		if ( $this->skip ) {
			$answer['skipped_terms'] = $this->skip;
		}
		return $answer;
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

function sma_quick_scan(): int {
	$services = new Services();
	$answer   = $services->scans()->start( ScanStage::MODE_METADATA, 0 );
	for ( $step = 0; $step < 5000 && ( $answer['ok'] ?? false ) && RunRepository::RUNNING === $answer['run']['status']; $step++ ) {
		$answer = $services->scans()->step();
	}
	return RunRepository::COMPLETED === ( $answer['run']['status'] ?? '' ) ? (int) $answer['run']['run_id'] : 0;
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

$sma_t_dec  = Schema::table( 'decisions' );
$sma_t_word = Schema::table( 'everyday_words' );
$sma_t_rec  = Schema::table( 'recommendations' );
$sma_t_term = Schema::table( 'terms' );

// What people decided before the tests is set aside and put back at the end.
$sma_kept_decisions = (array) $wpdb->get_results( "SELECT * FROM {$sma_t_dec}", ARRAY_A );
$sma_kept_words     = (array) $wpdb->get_results( "SELECT * FROM {$sma_t_word}", ARRAY_A );
$wpdb->query( "DELETE FROM {$sma_t_dec}" );
$wpdb->query( "DELETE FROM {$sma_t_word}" );

$sma_taxonomy  = new Sma_Stand_In_Taxonomy();
$sma_discovery = new Sma_Stand_In_Discovery();
$GLOBALS['sma_taxonomy_on']  = true;
$GLOBALS['sma_discovery_on'] = false;
add_filter( 'sm_taxonomy_api', static fn() => $GLOBALS['sma_taxonomy_on'] ? $sma_taxonomy : null, 9999 );
add_filter( 'sm_discovery_api', static fn() => $GLOBALS['sma_discovery_on'] ? $sma_discovery : null, 9999 );

$sma_announced = array();
add_action(
	'sm_analysis_recommendation_decided',
	static function ( $recommendation, $decision ) use ( &$sma_announced ): void {
		$sma_announced[] = array( $recommendation, $decision );
	},
	10,
	2
);

try {
	echo "Schema 4 and contract 1.3.0\n";
	sma_check( 'All twelve tables are there', Schema::is_complete() && 12 === count( Schema::row_counts() ) );
	sma_check( 'What was sent on keeps a note: the column sent_note is in both tables', 'sent_note' === $wpdb->get_var( "SHOW COLUMNS FROM {$sma_t_rec} LIKE 'sent_note'" ) && 'sent_note' === $wpdb->get_var( "SHOW COLUMNS FROM {$sma_t_dec} LIKE 'sent_note'" ) );
	sma_check( 'The plugin reports contract 1.3.0', '1.3.0' === ( apply_filters( 'sm_hds_contract_versions', array() )['scouting-memories-analysis'] ?? '' ) );

	echo "What the archive already knows (a quick scan, with one approved subject standing in)\n";
	// One approved subject, as the Taxonomy plugin would hold it once a historian approved it.
	$sma_taxonomy->entries['jamboree'] = array(
		'schema'         => 'sm-hds/dictionary-entry/1',
		'entry_key'      => 'jamboree',
		'canonical_name' => 'Jamboree',
		'aliases'        => array( 'National Jamboree' ),
		'ocr_variants'   => array( 'Jamboroe' ),
		'status'         => 'approved',
	);
	$sma_run_1 = sma_quick_scan();
	sma_check( 'The scan finishes', $sma_run_1 > 0 );
	$sma_services = new Services();
	$sma_run      = $sma_runs->find( $sma_run_1 );
	$sma_term     = static fn( string $phrase ): ?array => $sma_services->term_queries()->find( $sma_run_1, $phrase );

	sma_check( 'The approved subject\'s name is marked: "jamboree"', 'jamboree' === ( $sma_term( 'jamboree' )['matched_entry_key'] ?? '' ) );
	sma_check( 'Its other name is marked: "national jamboree"', 'jamboree' === ( $sma_term( 'national jamboree' )['matched_entry_key'] ?? '' ) );
	$sma_plural = $sma_term( 'jamborees' );
	sma_check( 'Its plural, typed by people, is marked too: "jamborees"', null === $sma_plural || 'jamboree' === $sma_plural['matched_entry_key'], 'jamborees is known as: ' . wp_json_encode( $sma_plural ) );
	echo '          "jamborees" is ' . ( $sma_plural ? 'a phrase of this scan' : 'not a phrase of this scan (nothing to mark)' ) . "\n";

	$sma_marks = array();
	foreach ( (array) $wpdb->get_results( "SELECT known_as, COUNT(*) n FROM {$sma_t_term} WHERE run_id = {$sma_run_1} GROUP BY known_as" ) as $sma_row ) {
		$sma_marks[ (string) $sma_row->known_as ] = (int) $sma_row->n;
	}
	sma_check( 'Phrases that are names in the index are marked', ( $sma_marks['index'] ?? 0 ) > 0 );
	sma_check( 'Phrases that are everyday words are marked', ( $sma_marks['general'] ?? 0 ) > 0 );
	printf( "          %d names in the index, %d everyday words, %d not marked\n", $sma_marks['index'] ?? 0, $sma_marks['general'] ?? 0, $sma_marks[''] ?? 0 );
	$sma_general = '';
	foreach ( array_keys( \ScoutingMemories\Analysis\Config::general_words() ) as $sma_word ) {
		if ( $sma_term( (string) $sma_word ) ) {
			$sma_general = (string) $sma_word;
			break;
		}
	}
	sma_check( 'A word of config/general-words.php is marked as an everyday word ("' . $sma_general . '")', '' !== $sma_general && in_array( $sma_term( $sma_general )['known_as'], array( 'general', 'index' ), true ) );
	$sma_state = ''; // A lodge that memories are filed under and that people also typed.
	foreach ( $sma_services->existing_terms()->names( array( 'lodge' ) ) as $sma_lodge ) {
		$sma_name = \ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory::normalizer()->phrase( \ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex::readable( $sma_lodge['name'] ) );
		if ( '' !== $sma_name && $sma_term( $sma_name ) ) {
			$sma_state = $sma_name;
			break;
		}
	}
	sma_check( 'A lodge that memories are filed under is marked as a name in the index ("' . $sma_state . '")', '' !== $sma_state && 'index' === $sma_term( $sma_state )['known_as'] );

	$sma_unknown = $sma_services->reports()->get( 'unknown-terminology' );
	sma_check( 'The report "Unknown terminology" is there', null !== $sma_unknown && 'Unknown terminology' === $sma_unknown->title() );
	$sma_page  = $sma_unknown->page( $sma_run, array( 'limit' => 500 ) );
	$sma_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_term} WHERE run_id = {$sma_run_1} AND matched_entry_key = '' AND known_as = '' AND (in_title + in_subject) >= 2" );
	sma_check( 'It lists exactly the typed phrases nothing covers (' . $sma_count . ')', $sma_count > 0 && $sma_count === $sma_page['total'] );
	$sma_listed = array_map( static fn( array $row ): string => (string) $row['phrase']['text'], $sma_page['rows'] );
	sma_check( 'It leaves out the approved subject, the everyday word and the lodge', ! in_array( 'jamboree', $sma_listed, true ) && ! in_array( $sma_general, $sma_listed, true ) && ! in_array( $sma_state, $sma_listed, true ) );
	$sma_detail = $sma_services->reports()->phrase_detail()->by_phrase( $sma_run, 'Jamboree' );
	sma_check( 'The page of one phrase says what it is already known as', 'Approved subject: jamboree' === ( $sma_detail['known_as'] ?? '' ) );

	echo "Recommendations (contract 5.5 and 5.6, version 1.2.0)\n";
	$sma_cards    = $sma_services->recommendations()->page( $sma_run_1, array( 'type' => 'discovery_card', 'limit' => 500 ) )['rows'];
	$sma_by_id    = array_column( $sma_cards, null, 'recommendation_id' );
	$sma_by_key   = array_column( $sma_cards, null, 'subject_key' );
	$sma_nested   = array_values( array_filter( $sma_cards, static fn( array $card ): bool => (int) ( $card['proposal']['parent_recommendation_id'] ?? 0 ) > 0 ) );
	$sma_parents  = true;
	$sma_inside   = 0;
	foreach ( $sma_cards as $sma_card ) {
		$sma_parent_phrase = (string) ( $sma_card['details']['parent_phrase'] ?? '' );
		$sma_parent_id     = (int) ( $sma_card['proposal']['parent_recommendation_id'] ?? -1 );
		if ( '' !== $sma_parent_phrase ) {
			++$sma_inside;
		}
		$sma_parents = $sma_parents && $sma_parent_id >= 0 && ( 0 === $sma_parent_id || ( isset( $sma_by_id[ $sma_parent_id ] ) && (string) ( $sma_by_id[ $sma_parent_id ]['details']['phrase'] ?? '' ) === $sma_parent_phrase ) );
	}
	sma_check( 'Every card proposal carries parent_recommendation_id: 0, or the card of the subject it sits inside', $sma_parents && count( $sma_cards ) > 0 );
	sma_check( 'Cards inside another recommended card name that card (' . count( $sma_nested ) . ' of ' . $sma_inside . ' inside a wider subject)', count( $sma_nested ) > 0 );
	$sma_shapes  = true;
	$sma_by_term = 0;
	foreach ( $sma_cards as $sma_card ) {
		foreach ( (array) $sma_card['signals']['overlap'] as $sma_one ) {
			$sma_keys = array_keys( (array) $sma_one );
			if ( array( 'taxonomy', 'slug', 'shared_documents' ) === $sma_keys ) {
				++$sma_by_term;
			} elseif ( array( 'collection_id', 'shared_documents' ) !== $sma_keys ) {
				$sma_shapes = false;
			}
		}
	}
	sma_check( 'Every overlap entry is { collection_id, shared_documents } or { taxonomy, slug, shared_documents } (' . $sma_by_term . ' by term)', $sma_shapes && $sma_by_term > 0 );
	$sma_api = apply_filters( 'sm_analysis_api', null );
	$sma_one = $sma_api->recommendations( array( 'type' => 'discovery_card', 'limit' => 1 ) )[0] ?? array();
	sma_check( 'The API hands out exactly the entries of contract 5.5', array( 'schema', 'recommendation_id', 'run_id', 'type', 'title', 'score', 'signals', 'evidence', 'proposal', 'status', 'origin', 'missing_data' ) === array_keys( $sma_one ) );
	sma_check( 'A card proposal has exactly the entries of contract 5.6', array( 'schema', 'title', 'description', 'placement', 'parent_collection_id', 'parent_recommendation_id', 'collection_type', 'source', 'show_categories', 'expected_public_count' ) === array_keys( (array) ( $sma_one['proposal'] ?? array() ) ) );

	// The candidates the tests decide: each is used for one thing.
	$sma_of = static fn( string $key ): array => array_column( $sma_services->recommendations()->of_candidates( $sma_run_1, array( $key ) )[ $key ] ?? array(), null, 'type' );
	$sma_jamboree = $sma_of( 'jamboree' );
	$sma_term_rec = null; // A narrower subject whose wider subject is recommended as a subject and is not in the dictionary.
	foreach ( $sma_services->recommendations()->page( $sma_run_1, array( 'type' => 'taxonomy_term', 'limit' => 500 ) )['rows'] as $sma_row ) {
		$sma_parent_key = (string) ( $sma_row['proposal']['parent_entry_key'] ?? '' );
		if ( '' !== $sma_parent_key && 'jamboree' !== $sma_parent_key && isset( $sma_of( $sma_parent_key )['subject'] ) ) {
			$sma_term_rec = $sma_row;
			break;
		}
	}
	$sma_term_two = null; // A second narrower subject, inside another wider subject that has a subject and a rule.
	foreach ( $sma_services->recommendations()->page( $sma_run_1, array( 'type' => 'taxonomy_term', 'limit' => 500 ) )['rows'] as $sma_row ) {
		$sma_parent_key = (string) ( $sma_row['proposal']['parent_entry_key'] ?? '' );
		if ( '' !== $sma_parent_key && ! in_array( $sma_parent_key, array( 'jamboree', (string) ( $sma_term_rec['proposal']['parent_entry_key'] ?? '' ), (string) ( $sma_term_rec['subject_key'] ?? '' ) ), true ) && (string) $sma_row['subject_key'] !== (string) ( $sma_term_rec['proposal']['parent_entry_key'] ?? '' ) && isset( $sma_of( $sma_parent_key )['subject'], $sma_of( $sma_parent_key )['classification_rule'] ) ) {
			$sma_term_two = $sma_row;
			break;
		}
	}
	$sma_used  = array( 'jamboree', (string) ( $sma_term_rec['subject_key'] ?? '' ), (string) ( $sma_term_rec['proposal']['parent_entry_key'] ?? '' ), (string) ( $sma_term_two['subject_key'] ?? '' ), (string) ( $sma_term_two['proposal']['parent_entry_key'] ?? '' ) );
	$sma_term_three = null; // A third narrower subject, with a rule, inside yet another wider subject.
	foreach ( $sma_services->recommendations()->page( $sma_run_1, array( 'type' => 'taxonomy_term', 'limit' => 500 ) )['rows'] as $sma_row ) {
		$sma_parent_key = (string) ( $sma_row['proposal']['parent_entry_key'] ?? '' );
		if ( '' !== $sma_parent_key && ! in_array( $sma_parent_key, $sma_used, true ) && ! in_array( (string) $sma_row['subject_key'], $sma_used, true ) && isset( $sma_of( $sma_parent_key )['subject'], $sma_of( (string) $sma_row['subject_key'] )['classification_rule'] ) ) {
			$sma_term_three = $sma_row;
			break;
		}
	}
	$sma_used[] = (string) ( $sma_term_three['subject_key'] ?? '' );
	$sma_used[] = (string) ( $sma_term_three['proposal']['parent_entry_key'] ?? '' );
	// The cards the tests below make a draft collection of as "the card another card sits inside".
	$sma_mothers = array( (int) ( $sma_nested[0]['proposal']['parent_recommendation_id'] ?? 0 ), (int) ( $sma_nested[1]['proposal']['parent_recommendation_id'] ?? 0 ) );
	$sma_plain   = array(); // Seven more candidates, each with a subject, a rule and a card.
	foreach ( $sma_cards as $sma_card ) {
		$sma_key = (string) $sma_card['subject_key'];
		$sma_all = $sma_of( $sma_key );
		if ( ! in_array( $sma_key, $sma_used, true ) && ! in_array( (int) $sma_card['recommendation_id'], $sma_mothers, true ) && isset( $sma_all['subject'], $sma_all['classification_rule'], $sma_all['discovery_card'] ) && 0 === (int) $sma_card['proposal']['parent_recommendation_id'] && ! $sma_taxonomy->find_entry( $sma_key ) ) {
			$sma_plain[] = $sma_all;
			if ( 7 === count( $sma_plain ) ) {
				break;
			}
		}
	}
	sma_check( 'The scan has the candidates the tests need', isset( $sma_jamboree['subject'], $sma_jamboree['discovery_card'] ) && null !== $sma_term_rec && null !== $sma_term_two && null !== $sma_term_three && 7 === count( $sma_plain ) );
	list( $sma_first, $sma_second, $sma_third, $sma_fourth, $sma_fifth, $sma_sixth, $sma_seventh ) = $sma_plain;

	echo "Who may do what in the Laboratory\n";
	do_action( 'rest_api_init' );
	$sma_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
	$sma_as     = static function ( string $who ) use ( $sma_admins ): void {
		wp_set_current_user( 0 );
		if ( 'administrator' === $who ) {
			wp_set_current_user( (int) ( $sma_admins[0] ?? 0 ) );
		} elseif ( '' !== $who ) {
			$GLOBALS['current_user'] = sma_person( $who );
		}
	};
	$sma_rule_id = (int) $sma_first['classification_rule']['recommendation_id'];
	$sma_as( '' );
	sma_check( 'Signed out: the Laboratory is refused', in_array( sma_call( 'GET', '/laboratory' )->get_status(), array( 401, 403 ), true ) && in_array( sma_call( 'GET', '/candidates' )->get_status(), array( 401, 403 ), true ) );
	sma_check( 'Signed out: a decision is refused', in_array( sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'approved' ) )->get_status(), array( 401, 403 ), true ) );
	$sma_as( 'editor' );
	$sma_refused = static fn( WP_REST_Response $response ): bool => in_array( $response->get_status(), array( 401, 403 ), true );
	sma_check( 'An Editor: reading and deciding are refused', $sma_refused( sma_call( 'GET', '/laboratory' ) ) && $sma_refused( sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'rejected' ) ) ) && $sma_refused( sma_call( 'POST', '/everyday-words', array( 'recommendation_id' => $sma_rule_id ) ) ) );
	sma_check( 'Nothing was decided by the refused requests', 'new' === $sma_services->recommendations()->get( $sma_rule_id )['status'] && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec}" ) && array() === $sma_announced );

	echo "Reading the Laboratory (as a Historian)\n";
	$sma_as( 'historian' );
	$sma_data = sma_call( 'GET', '/laboratory' )->get_data();
	sma_check( 'The frame: the scan, the counts, the states and the two other plugins', true === $sma_data['ok'] && true === $sma_data['may_decide'] && $sma_run_1 === $sma_data['overview']['run']['run_id'] && array( 'open', 'approved', 'rejected', 'everyday', 'all' ) === array_keys( $sma_data['overview']['counts'] ) && count( $sma_cards ) === $sma_data['overview']['counts']['all'] && $sma_data['overview']['counts']['all'] === $sma_data['overview']['counts']['open'] );
	sma_check( 'It says Taxonomy is ready and Discovery is not switched on', true === $sma_data['overview']['taxonomy']['ready'] && false === $sma_data['overview']['discovery']['ready'] && false !== strpos( $sma_data['overview']['discovery']['message'], 'is not switched on' ) );
	$sma_list = sma_call( 'GET', '/candidates', array( 'per_page' => 10 ) )->get_data();
	sma_check( 'The list: ten candidates, highest score first, each with its suggestions', true === $sma_list['ok'] && 10 === count( $sma_list['rows'] ) && count( $sma_cards ) === $sma_list['total'] && $sma_list['rows'][0]['score'] >= $sma_list['rows'][9]['score'] && count( $sma_list['rows'][0]['suggestions'] ) >= 2 );
	$sma_search = sma_call( 'GET', '/candidates', array( 'search' => 'jamboree', 'show' => 'all' ) )->get_data();
	sma_check( 'Search finds "Jamboree"', $sma_search['total'] >= 1 && in_array( 'Jamboree', array_column( $sma_search['rows'], 'title' ), true ) );
	$sma_jam_card = (int) $sma_jamboree['discovery_card']['recommendation_id'];
	$sma_one      = sma_call( 'GET', "/candidates/{$sma_jam_card}" )->get_data()['candidate'] ?? array();
	sma_check( 'One candidate: its score in parts, its phrases and what is suggested for it', 'Jamboree' === ( $sma_one['title'] ?? '' ) && count( $sma_one['score_parts'] ) >= 3 && count( $sma_one['phrases'] ) >= 1 && count( $sma_one['suggestions'] ) >= 2 && 'jamboree' === $sma_one['approved_subject'] );
	sma_check( 'Its preview: a title, how many public memories, and how many of each kind', 'Jamboree' === $sma_one['preview']['title'] && $sma_one['preview']['expected_count'] >= 40 && count( $sma_one['preview']['kinds'] ) >= 2 && $sma_one['preview']['kinds'][0]['count'] > 0 && null === $sma_one['preview']['listed_now'] );
	$sma_jam_line = array_column( (array) ( $sma_one['suggestions'] ?? array() ), null, 'type' )['discovery_card'] ?? array();
	sma_check( 'The preview and the stored card carry no card text: a historian writes it', '' === ( $sma_one['preview']['description'] ?? null ) && '' === ( $sma_jam_line['proposal']['description'] ?? null ), wp_json_encode( array( $sma_one['preview']['description'] ?? null, $sma_jam_line['proposal']['description'] ?? null ) ) );
	sma_check( 'The finding is shown on the card line as its reason, and only the card line has one', 1 === preg_match( '/^[\d,]+ public memor(y names|ies name) "Jamboree" in the title or the Subject field\. [\d,]+ more repeats? it in their description or PDF text\.$/', (string) ( $sma_jam_line['reason'] ?? '' ) ) && array( '' ) === array_values( array_unique( array_column( array_filter( (array) ( $sma_one['suggestions'] ?? array() ), static fn( array $line ): bool => 'discovery_card' !== $line['type'] ), 'reason' ) ) ), wp_json_encode( array_column( (array) ( $sma_one['suggestions'] ?? array() ), 'reason', 'type' ) ) );
	$sma_memories = sma_call( 'GET', "/candidates/{$sma_jam_card}/memories" )->get_data();
	sma_check( 'Its memories, twenty to a page, those that name it first', true === $sma_memories['ok'] && 20 === count( $sma_memories['rows'] ) && $sma_memories['total'] >= 40 && true === $sma_memories['rows'][0]['named'] && '' !== $sma_memories['rows'][0]['title'] );
	sma_check( 'A candidate that is not there answers "not_found"', 404 === sma_call( 'GET', '/candidates/999999999' )->get_status() );

	echo "Deciding (as a Historian)\n";
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'maybe' ) );
	sma_check( 'An unknown decision is refused as "invalid"', 400 === $sma_response->get_status() && 'invalid' === $sma_response->get_data()['errors'][0]['code'] );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'rejected' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'Rejecting a rule: it is rejected, and nothing is sent', 200 === $sma_response->get_status() && 'rejected' === $sma_data['suggestion']['status'] && 'Rejected' === $sma_data['suggestion']['status_label'] && null === $sma_data['sending'] && array() === $sma_taxonomy->calls );
	sma_check( 'The action sm_analysis_recommendation_decided fired once, with the recommendation (5.5) and "rejected"', 1 === count( $sma_announced ) && 'rejected' === $sma_announced[0][1] && array( 'schema', 'recommendation_id', 'run_id', 'type', 'title', 'score', 'signals', 'evidence', 'proposal', 'status', 'origin', 'missing_data' ) === array_keys( $sma_announced[0][0] ) && $sma_rule_id === $sma_announced[0][0]['recommendation_id'] && 'rejected' === $sma_announced[0][0]['status'] );
	sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'rejected' ) );
	sma_check( 'Rejecting it again changes nothing and is not announced again', 1 === count( $sma_announced ) );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'new' ) );
	sma_check( 'Taking the decision back: not decided again, forgotten, and not announced', 'new' === $sma_response->get_data()['suggestion']['status'] && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec}" ) && 1 === count( $sma_announced ) );

	echo "Sending a subject and a rule to the historical dictionary\n";
	$sma_subject_id = (int) $sma_first['subject']['recommendation_id'];
	$sma_first_key  = (string) $sma_first['subject']['subject_key'];
	$sma_response   = sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'approved' ) );
	$sma_data       = $sma_response->get_data();
	sma_check( 'Approving a rule before its subject: it stays "Approved", nothing is sent, and the answer says to approve the subject first', 200 === $sma_response->get_status() && 'approved' === $sma_data['suggestion']['status'] && false === $sma_data['sending']['ok'] && 'conflict' === $sma_data['sending']['errors'][0]['code'] && false !== strpos( $sma_data['sending']['errors'][0]['message'], 'Approve the subject first' ) && array() === $sma_taxonomy->calls );

	$GLOBALS['sma_taxonomy_on'] = false;
	$sma_response               = sma_call( 'POST', "/recommendations/{$sma_subject_id}/decision", array( 'decision' => 'approved' ) );
	$sma_data                   = $sma_response->get_data();
	sma_check( 'Approving a subject while Taxonomy is off: it stays "Approved" and the answer says "not switched on"', 200 === $sma_response->get_status() && 'approved' === $sma_data['suggestion']['status'] && false === $sma_data['sending']['ok'] && 'Scouting Memories Taxonomy is not switched on.' === $sma_data['sending']['errors'][0]['message'] );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_subject_id}/send" );
	sma_check( 'Sending it while Taxonomy is off is refused the same way', 404 === $sma_response->get_status() && 'approved' === $sma_response->get_data()['suggestion']['status'] );
	$GLOBALS['sma_taxonomy_on'] = true;

	$sma_response = sma_call( 'POST', "/recommendations/{$sma_subject_id}/send" );
	$sma_data     = $sma_response->get_data();
	$sma_sent     = $sma_taxonomy->calls[0][1] ?? array();
	sma_check( 'Sending it once Taxonomy is on: propose_entry is called once, with a candidate entry of contract 5.2', 200 === $sma_response->get_status() && 1 === count( $sma_taxonomy->calls ) && 'propose_entry' === $sma_taxonomy->calls[0][0] && array( 'schema', 'entry_key', 'domain', 'canonical_name', 'parent_entry_key', 'aliases', 'ocr_variants', 'supporting_terms', 'exclusion_terms', 'date_start', 'date_end', 'places', 'source_refs', 'verification_status', 'status', 'taxonomy', 'term_slug' ) === array_keys( $sma_sent ) && 'candidate' === $sma_sent['status'] && 'unverified' === $sma_sent['verification_status'] && $sma_first_key === $sma_sent['entry_key'] );
	sma_check( 'The recommendation is "Sent on", with the key the dictionary answered', 'sent' === $sma_data['suggestion']['status'] && 'entry:dict-' . $sma_first_key === $sma_data['suggestion']['sent_ref'] && false !== strpos( $sma_data['suggestion']['sent_to'], 'dict-' . $sma_first_key ) );
	sma_call( 'POST', "/recommendations/{$sma_subject_id}/send" );
	sma_check( 'Sending it again sends nothing twice', 1 === count( $sma_taxonomy->calls ) );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_subject_id}/decision", array( 'decision' => 'rejected' ) );
	sma_check( 'What was sent on can no longer be changed here ("conflict")', 409 === $sma_response->get_status() && 'sent' === $sma_services->recommendations()->get( $sma_subject_id )['status'] );

	$sma_response = sma_call( 'POST', "/recommendations/{$sma_rule_id}/send" );
	$sma_data     = $sma_response->get_data();
	$sma_sent     = $sma_taxonomy->calls[1][1] ?? array();
	sma_check( 'Now the rule goes: propose_rule is called once with a draft rule of contract 5.3, for the key the dictionary gave', 200 === $sma_response->get_status() && 2 === count( $sma_taxonomy->calls ) && 'propose_rule' === $sma_taxonomy->calls[1][0] && array( 'schema', 'rule_key', 'entry_key', 'version', 'status', 'auto_apply', 'conditions', 'scoring', 'review' ) === array_keys( $sma_sent ) && 'draft' === $sma_sent['status'] && false === $sma_sent['auto_apply'] && 'always' === $sma_sent['review'] && 'dict-' . $sma_first_key === $sma_sent['entry_key'] && 'sent' === $sma_data['suggestion']['status'] && 0 === strpos( $sma_data['suggestion']['sent_ref'], 'rule:' ) );

	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_jamboree['subject']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'A subject that is in the dictionary already is marked "Sent on" without adding it again', 'sent' === $sma_data['suggestion']['status'] && 'entry:jamboree' === $sma_data['suggestion']['sent_ref'] && true === $sma_data['sending']['already_there'] && 2 === count( $sma_taxonomy->calls ) );

	$sma_term_id    = (int) $sma_term_rec['recommendation_id'];
	$sma_parent_key = (string) $sma_term_rec['proposal']['parent_entry_key'];
	$sma_response   = sma_call( 'POST', "/recommendations/{$sma_term_id}/decision", array( 'decision' => 'approved' ) );
	$sma_data       = $sma_response->get_data();
	sma_check( 'A narrower subject before its wider one: it stays "Approved" and the answer says which to approve first', 'approved' === $sma_data['suggestion']['status'] && false === $sma_data['sending']['ok'] && 'conflict' === $sma_data['sending']['errors'][0]['code'] && false !== strpos( $sma_data['sending']['errors'][0]['message'], $sma_parent_key ) && 2 === count( $sma_taxonomy->calls ) );
	$sma_data = sma_call( 'POST', '/recommendations/' . (int) $sma_of( $sma_parent_key )['subject']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) )->get_data();
	sma_check( 'Approving the wider subject sends it at once', 'sent' === $sma_data['suggestion']['status'] && true === $sma_data['sending']['ok'] && 3 === count( $sma_taxonomy->calls ) );
	$sma_data = sma_call( 'POST', "/recommendations/{$sma_term_id}/send" )->get_data();
	sma_check( 'Then the narrower one goes, inside the key the dictionary gave the wider one', 'sent' === $sma_data['suggestion']['status'] && 4 === count( $sma_taxonomy->calls ) && 'dict-' . $sma_parent_key === $sma_taxonomy->calls[3][1]['parent_entry_key'] );
	sma_check( 'Every approval was announced once: five in all, each "approved"', 6 === count( $sma_announced ) && array( 'approved' ) === array_values( array_unique( array_column( array_slice( $sma_announced, 1 ), 1 ) ) ) );

	echo "A discovery card and its draft collection\n";
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_jam_card}/decision", array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'Approving a card only marks it "Approved": nothing is made', 200 === $sma_response->get_status() && 'approved' === $sma_data['suggestion']['status'] && null === $sma_data['sending'] && array() === $sma_discovery->drafts );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_jam_card}/send" );
	$sma_data     = $sma_response->get_data();
	sma_check( 'While Discovery does not answer, "Create draft discovery collection" is refused: "not switched on"', 404 === $sma_response->get_status() && 'Scouting Memories Discovery is not switched on.' === $sma_data['errors'][0]['message'] && 'approved' === $sma_data['suggestion']['status'] );

	$GLOBALS['sma_discovery_on'] = true;
	sma_check( 'When Discovery answers, the Laboratory says it is ready', true === sma_call( 'GET', '/laboratory' )->get_data()['overview']['discovery']['ready'] );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_jam_card}/send" );
	$sma_data     = $sma_response->get_data();
	sma_check( 'Then it makes one draft collection from the card (contract 5.6) and remembers its number', 200 === $sma_response->get_status() && 1 === count( $sma_discovery->drafts ) && 'sm-hds/collection-recommendation/1' === $sma_discovery->drafts[9001]['schema'] && 'Jamboree' === $sma_discovery->drafts[9001]['title'] && 'sent' === $sma_data['suggestion']['status'] && 'collection:9001' === $sma_data['suggestion']['sent_ref'] && 'https://example.test/edit/9001' === $sma_data['sending']['edit_url'] );
	sma_check( 'The draft is asked for with no card text: no made-up sentence and no finding', '' === ( $sma_discovery->drafts[9001]['description'] ?? null ), (string) ( $sma_discovery->drafts[9001]['description'] ?? '' ) );
	sma_check( 'The card line still gives the finding as its reason after it was sent', false !== strpos( (string) ( $sma_data['suggestion']['reason'] ?? '' ), 'public memor' ) && false !== strpos( (string) ( $sma_data['suggestion']['reason'] ?? '' ), '"Jamboree" in the title or the Subject field.' ), (string) ( $sma_data['suggestion']['reason'] ?? '' ) );
	sma_call( 'POST', "/recommendations/{$sma_jam_card}/send" );
	sma_check( 'Asking again makes no second draft', 1 === count( $sma_discovery->drafts ) );
	$sma_child  = $sma_nested[0] ?? array();
	$sma_child  = isset( $sma_child['recommendation_id'] ) && (int) $sma_child['proposal']['parent_recommendation_id'] === $sma_jam_card ? ( $sma_nested[1] ?? $sma_child ) : $sma_child;
	$sma_mother = (int) ( $sma_child['proposal']['parent_recommendation_id'] ?? 0 );
	if ( $sma_mother !== $sma_jam_card ) {
		sma_call( 'POST', "/recommendations/{$sma_mother}/decision", array( 'decision' => 'approved' ) );
		sma_call( 'POST', "/recommendations/{$sma_mother}/send" );
	}
	$sma_mother_ref = (string) ( $sma_services->recommendations()->get( $sma_mother )['sent_ref'] ?? '' );
	sma_call( 'POST', '/recommendations/' . (int) $sma_child['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data  = sma_call( 'POST', '/recommendations/' . (int) $sma_child['recommendation_id'] . '/send' )->get_data();
	$sma_draft = $sma_discovery->drafts[ (int) substr( (string) $sma_data['suggestion']['sent_ref'], 11 ) ] ?? array();
	sma_check( 'A card inside another card asks for its draft inside that card\'s draft collection', 0 === strpos( $sma_mother_ref, 'collection:' ) && (int) substr( $sma_mother_ref, 11 ) === (int) ( $sma_draft['parent_collection_id'] ?? 0 ) );
	$sma_taken = array( $sma_jam_card, $sma_mother, (int) ( $sma_child['recommendation_id'] ?? 0 ), (int) $sma_second['discovery_card']['recommendation_id'], (int) $sma_third['discovery_card']['recommendation_id'], (int) $sma_fourth['discovery_card']['recommendation_id'], (int) $sma_fifth['discovery_card']['recommendation_id'], (int) $sma_sixth['discovery_card']['recommendation_id'], (int) $sma_seventh['discovery_card']['recommendation_id'] );
	$sma_spare = 0;
	foreach ( $sma_cards as $sma_one ) {
		if ( 0 === (int) ( $sma_one['proposal']['parent_recommendation_id'] ?? 0 ) && ! in_array( (int) $sma_one['recommendation_id'], $sma_taken, true ) ) {
			$sma_spare = (int) $sma_one['recommendation_id'];
		}
	}
	$sma_made             = count( $sma_discovery->drafts );
	$sma_discovery->there = 9500;
	sma_call( 'POST', "/recommendations/{$sma_spare}/decision", array( 'decision' => 'approved' ) );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_spare}/send" );
	$sma_data     = $sma_response->get_data();
	sma_check( 'When Discovery answers "conflict" with the number of a collection that is there already, the card remembers that one and nothing is made', $sma_spare > 0 && 200 === $sma_response->get_status() && true === ( $sma_data['sending']['ok'] ?? false ) && true === ( $sma_data['sending']['already_there'] ?? false ) && 'https://example.test/edit/9500' === ( $sma_data['sending']['edit_url'] ?? '' ) && 'sent' === $sma_data['suggestion']['status'] && 'collection:9500' === $sma_data['suggestion']['sent_ref'] && count( $sma_discovery->drafts ) === $sma_made );
	$sma_discovery->there = 0;
	$GLOBALS['sma_discovery_on'] = false;

	echo "A name the dictionary already holds under another key (contract 6.1, version 1.2.0)\n";
	$sma_held_key = (string) $sma_term_two['proposal']['parent_entry_key'];
	$sma_held     = $sma_of( $sma_held_key );
	$sma_held_as  = 'held-' . $sma_held_key;
	$sma_taxonomy->entries[ $sma_held_as ] = array(
		'schema'         => 'sm-hds/dictionary-entry/1',
		'entry_key'      => $sma_held_as,
		'canonical_name' => 'Held Name',
		'status'         => 'candidate',
	);
	$sma_taxonomy->held[ $sma_held_key ] = $sma_held_as;
	$sma_calls    = count( $sma_taxonomy->calls );
	$sma_entries  = count( $sma_taxonomy->entries );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_held['subject']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'Taxonomy answers "conflict" with the key of the entry that holds the name: the subject is "Sent on" with that key, and nothing is added', 200 === $sma_response->get_status() && 'sent' === $sma_data['suggestion']['status'] && 'entry:' . $sma_held_as === $sma_data['suggestion']['sent_ref'] && true === ( $sma_data['sending']['ok'] ?? false ) && true === ( $sma_data['sending']['already_there'] ?? false ) && $sma_held_as === ( $sma_data['sending']['held_under'] ?? '' ) && $sma_calls + 1 === count( $sma_taxonomy->calls ) && $sma_entries === count( $sma_taxonomy->entries ) );
	sma_check( 'The page says plainly that the dictionary holds it already, and under which entry', 'The historical dictionary already holds this name, in the entry "Held Name" (key ' . $sma_held_as . '). That entry is used from here on: for the rule and for the narrower subjects.' === $sma_data['suggestion']['sent_to'], (string) $sma_data['suggestion']['sent_to'] );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_held['classification_rule']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	$sma_sent     = end( $sma_taxonomy->calls );
	sma_check( 'Its rule goes to that entry: entry_key is the dictionary\'s key and the rule key begins with it', 'sent' === $sma_data['suggestion']['status'] && 'propose_rule' === $sma_sent[0] && $sma_held_as === $sma_sent[1]['entry_key'] && 0 === strpos( (string) $sma_sent[1]['rule_key'], $sma_held_as . '/' ) && 'rule:' . $sma_sent[1]['rule_key'] === $sma_data['suggestion']['sent_ref'] && isset( $sma_taxonomy->rules[ (string) $sma_sent[1]['rule_key'] ] ), wp_json_encode( $sma_data['sending'] ?? null ) );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_term_two['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	$sma_sent     = end( $sma_taxonomy->calls );
	sma_check( 'A narrower subject goes inside that entry: parent_entry_key is the dictionary\'s key', 'sent' === $sma_data['suggestion']['status'] && 'propose_entry' === $sma_sent[0] && $sma_held_as === $sma_sent[1]['parent_entry_key'] && (string) $sma_term_two['subject_key'] === $sma_sent[1]['entry_key'], wp_json_encode( $sma_data['sending'] ?? null ) );
	$sma_old_key  = (string) $sma_fourth['subject']['subject_key'];
	$sma_taxonomy->refused[ $sma_old_key ] = true;
	$sma_entries  = count( $sma_taxonomy->entries );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_fourth['subject']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'A "conflict" with no key (a Taxonomy plugin before 1.2.0) stays a refusal: "Approved", not sent, and the answer is shown', 200 === $sma_response->get_status() && 'approved' === $sma_data['suggestion']['status'] && '' === $sma_data['suggestion']['sent_ref'] && false === $sma_data['sending']['ok'] && 'conflict' === $sma_data['sending']['errors'][0]['code'] && ! isset( $sma_data['sending']['held_under'] ) && $sma_entries === count( $sma_taxonomy->entries ) );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_fourth['classification_rule']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	sma_check( 'Its rule is then held back as before: "Approve the subject first"', 'approved' === $sma_response->get_data()['suggestion']['status'] && false !== strpos( (string) ( $sma_response->get_data()['sending']['errors'][0]['message'] ?? '' ), 'Approve the subject first' ) );

	echo "The dictionary will not take what was sent: said as a fault, in words for this page\n";
	unset( $sma_taxonomy->refused[ $sma_old_key ] );
	$sma_taxonomy->invalid[ $sma_old_key ] = 'Choose one of the listed domains.';
	$sma_response                          = sma_call( 'POST', '/recommendations/' . (int) $sma_fourth['subject']['recommendation_id'] . '/send' );
	$sma_data                              = $sma_response->get_data();
	$sma_fault                             = sprintf( 'The historical dictionary did not take the subject "%s" as this plugin wrote it. That is a fault to report, not something you can put right on this page. Its answer was: Choose one of the listed domains.', (string) $sma_fourth['subject']['title'] );
	sma_check( 'The answer names the subject, says it is a fault to report, and then what the dictionary said', false === $sma_data['sending']['ok'] && 'invalid' === $sma_data['sending']['errors'][0]['code'] && $sma_fault === $sma_data['sending']['errors'][0]['message'], (string) ( $sma_data['sending']['errors'][0]['message'] ?? '' ) );
	sma_check( 'It stays "Approved" and not sent, and nothing was added', 'approved' === $sma_data['suggestion']['status'] && '' === $sma_data['suggestion']['sent_ref'] && $sma_entries === count( $sma_taxonomy->entries ) );
	unset( $sma_taxonomy->invalid[ $sma_old_key ] );

	echo "The dictionary does not let this person add a rule: its words, and what happens next\n";
	$sma_taxonomy->entries[ $sma_old_key ] = array( 'entry_key' => $sma_old_key, 'status' => 'candidate', 'canonical_name' => (string) $sma_fourth['subject']['title'], 'aliases' => array() );
	$sma_taxonomy->no_rules                = true;
	$sma_response                          = sma_call( 'POST', '/recommendations/' . (int) $sma_fourth['classification_rule']['recommendation_id'] . '/send' );
	$sma_data                              = $sma_response->get_data();
	sma_check( 'The answer keeps the dictionary\'s words and adds that the line stays approved and who can send it on', 'not_allowed' === ( $sma_data['sending']['errors'][0]['code'] ?? '' ) && 'You may not change classification rules. It stays approved here. A person who may do that can open this candidate and send it on from this line.' === $sma_data['sending']['errors'][0]['message'] && 'approved' === $sma_data['suggestion']['status'] && '' === $sma_data['suggestion']['sent_ref'], wp_json_encode( $sma_data['sending'] ?? null ) );
	$sma_taxonomy->no_rules = false;
	unset( $sma_taxonomy->entries[ $sma_old_key ] );
	$sma_taxonomy->refused[ $sma_old_key ] = true;

	echo "Every entry sent names a domain\n";
	$sma_domains = array();
	foreach ( $sma_taxonomy->calls as $sma_one ) {
		if ( 'propose_entry' === $sma_one[0] ) {
			$sma_domains[] = (string) ( $sma_one[1]['domain'] ?? '' );
		}
	}
	sma_check( 'No entry reached the dictionary with an empty domain, and one that fits no hint named the general domain', $sma_domains && ! in_array( '', $sma_domains, true ) && in_array( \ScoutingMemories\Analysis\Config::general_domain(), $sma_domains, true ) && '' !== \ScoutingMemories\Analysis\Config::general_domain(), wp_json_encode( array_count_values( $sma_domains ) ) );

	echo "A narrower subject the dictionary already holds: asked before its wider subject is asked for\n";
	$sma_three_key    = (string) $sma_term_three['subject_key'];
	$sma_three_parent = (string) $sma_term_three['proposal']['parent_entry_key'];
	$sma_three_wider  = (int) $sma_of( $sma_three_parent )['subject']['recommendation_id'];
	$sma_three_as     = 'holder-of-' . $sma_three_key;
	// Another entry has this subject's name as one of its other names, in other capitals.
	$sma_taxonomy->entries[ $sma_three_as ] = array(
		'schema'         => 'sm-hds/dictionary-entry/1',
		'entry_key'      => $sma_three_as,
		'canonical_name' => 'Holder Entry',
		'aliases'        => array( strtoupper( (string) $sma_term_three['proposal']['canonical_name'] ) ),
		'status'         => 'candidate',
	);
	$sma_calls    = count( $sma_taxonomy->calls );
	$sma_entries  = count( $sma_taxonomy->entries );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_term_three['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	sma_check( 'Its wider subject is not in the dictionary, yet it is "Sent on" at once under the entry that holds its name: nothing is proposed and nothing is added', null === $sma_taxonomy->find_entry( $sma_three_parent ) && null === $sma_taxonomy->find_entry( 'dict-' . $sma_three_parent ) && 200 === $sma_response->get_status() && 'sent' === $sma_data['suggestion']['status'] && 'entry:' . $sma_three_as === $sma_data['suggestion']['sent_ref'] && true === ( $sma_data['sending']['ok'] ?? false ) && true === ( $sma_data['sending']['already_there'] ?? false ) && $sma_three_as === ( $sma_data['sending']['held_under'] ?? '' ) && $sma_calls === count( $sma_taxonomy->calls ) && $sma_entries === count( $sma_taxonomy->entries ), wp_json_encode( $sma_data['sending'] ?? null ) );
	sma_check( 'The page names the entry, and the wider subject was not asked for: it is still not decided', 'The historical dictionary already holds this name, in the entry "Holder Entry" (key ' . $sma_three_as . '). That entry is used from here on: for the rule and for the narrower subjects.' === $sma_data['suggestion']['sent_to'] && 'new' === $sma_services->recommendations()->get( $sma_three_wider )['status'], (string) $sma_data['suggestion']['sent_to'] );
	$sma_response = sma_call( 'POST', '/recommendations/' . (int) $sma_of( $sma_three_key )['classification_rule']['recommendation_id'] . '/decision', array( 'decision' => 'approved' ) );
	$sma_data     = $sma_response->get_data();
	$sma_sent     = end( $sma_taxonomy->calls );
	sma_check( 'Its rule passes the order check and goes to that entry', 'sent' === $sma_data['suggestion']['status'] && $sma_calls + 1 === count( $sma_taxonomy->calls ) && 'propose_rule' === $sma_sent[0] && $sma_three_as === $sma_sent[1]['entry_key'] && 0 === strpos( (string) $sma_sent[1]['rule_key'], $sma_three_as . '/' ), wp_json_encode( $sma_data['sending'] ?? null ) );

	echo "A draft collection made without its subject (contract 6.2, version 1.2.0)\n";
	$GLOBALS['sma_discovery_on'] = true;
	$sma_skip_card = (int) $sma_fifth['discovery_card']['recommendation_id'];
	$sma_skip_key  = (string) $sma_fifth['discovery_card']['subject_key'];
	$sma_skipped   = array_values( (array) $sma_fifth['discovery_card']['proposal']['source']['terms'] );
	$sma_discovery->skip = $sma_skipped;
	sma_call( 'POST', "/recommendations/{$sma_skip_card}/decision", array( 'decision' => 'approved' ) );
	$sma_response = sma_call( 'POST', "/recommendations/{$sma_skip_card}/send" );
	$sma_data     = $sma_response->get_data();
	$sma_discovery->skip = array();
	$sma_skip_ref = (string) ( $sma_data['suggestion']['sent_ref'] ?? '' );
	sma_check( 'Discovery answers with skipped_terms: the draft is made and remembered, and the answer names the subjects left out', 200 === $sma_response->get_status() && 1 === count( $sma_skipped ) && 'sent' === $sma_data['suggestion']['status'] && 0 === strpos( $sma_skip_ref, 'collection:' ) && $sma_skipped === ( $sma_data['sending']['skipped_terms'] ?? null ), wp_json_encode( $sma_data['sending'] ?? null ) );
	sma_check( 'The line says what is still to do: the subject that was left out, and to pick one in the draft', $sma_skipped === $sma_data['suggestion']['left_out'] && false !== strpos( (string) $sma_data['suggestion']['notice'], 'was made without its subject "' . $sma_skipped[0]['slug'] . '"' ) && false !== strpos( (string) $sma_data['suggestion']['notice'], 'Open the draft collection and pick a subject there.' ), (string) $sma_data['suggestion']['notice'] );
	$sma_one = array_column( sma_call( 'GET', "/candidates/{$sma_jam_card}" )->get_data()['candidate']['suggestions'] ?? array(), null, 'type' );
	sma_check( 'A draft made with its subject has nothing still to do', 'sent' === ( $sma_one['discovery_card']['status'] ?? '' ) && '' === ( $sma_one['discovery_card']['notice'] ?? 'x' ) && array() === ( $sma_one['discovery_card']['left_out'] ?? null ) );
	$GLOBALS['sma_discovery_on'] = false;

	// For the next scan: two approved subjects that already cover a candidate each, one of
	// them with an approved subject under it.
	$sma_wide_key = (string) $sma_sixth['discovery_card']['subject_key'];
	$sma_lone_key = (string) $sma_seventh['discovery_card']['subject_key'];
	$sma_taxonomy->entries['sma-wide-subject'] = array(
		'schema'           => 'sm-hds/dictionary-entry/1',
		'entry_key'        => 'sma-wide-subject',
		'canonical_name'   => 'Stand-in Wide Subject',
		'parent_entry_key' => '',
		'aliases'          => array( (string) $sma_sixth['discovery_card']['details']['phrase'] ),
		'ocr_variants'     => array(),
		'status'           => 'approved',
	);
	$sma_taxonomy->entries['sma-wide-subject-1950'] = array(
		'schema'           => 'sm-hds/dictionary-entry/1',
		'entry_key'        => 'sma-wide-subject-1950',
		'canonical_name'   => 'Stand-in Wide Subject 1950',
		'parent_entry_key' => 'sma-wide-subject',
		'aliases'          => array(),
		'ocr_variants'     => array(),
		'status'           => 'approved',
	);
	$sma_taxonomy->entries['sma-lone-subject'] = array(
		'schema'           => 'sm-hds/dictionary-entry/1',
		'entry_key'        => 'sma-lone-subject',
		'canonical_name'   => 'Stand-in Lone Subject',
		'parent_entry_key' => '',
		'aliases'          => array( (string) $sma_seventh['discovery_card']['details']['phrase'] ),
		'ocr_variants'     => array(),
		'status'           => 'approved',
	);

	echo "Everyday words\n";
	$sma_word_card = (int) $sma_second['discovery_card']['recommendation_id'];
	$sma_word_key  = (string) $sma_second['discovery_card']['subject_key'];
	$sma_phrase    = (string) $sma_second['discovery_card']['details']['phrase'];
	sma_call( 'POST', '/recommendations/' . (int) $sma_third['discovery_card']['recommendation_id'] . '/decision', array( 'decision' => 'rejected' ) );
	$sma_response = sma_call( 'POST', '/everyday-words', array( 'recommendation_id' => $sma_word_card ) );
	sma_check( 'A Historian sets a candidate aside as an everyday word ("' . $sma_phrase . '")', 200 === $sma_response->get_status() && $sma_phrase === $sma_response->get_data()['phrase'] && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_word}" ) );
	$sma_open  = sma_call( 'GET', '/candidates', array( 'per_page' => 100, 'search' => (string) $sma_second['discovery_card']['title'] ) )->get_data();
	$sma_aside = sma_call( 'GET', '/candidates', array( 'show' => 'everyday' ) )->get_data();
	sma_check( 'It leaves the list at once and is found under "Everyday words"', ! in_array( $sma_word_card, array_column( $sma_open['rows'], 'recommendation_id' ), true ) && array( $sma_word_card ) === array_column( $sma_aside['rows'], 'recommendation_id' ) && true === $sma_aside['rows'][0]['everyday'] );
	$sma_words = sma_call( 'GET', '/everyday-words' )->get_data()['words'];
	sma_check( 'The list of everyday words names it', 1 === count( $sma_words ) && $sma_phrase === $sma_words[0]['phrase'] );
	$sma_counts = sma_call( 'GET', '/laboratory' )->get_data()['overview']['counts'];
	sma_check( 'The counts follow: one everyday word, some approved, the rest open', 1 === $sma_counts['everyday'] && $sma_counts['approved'] >= 4 && $sma_counts['open'] < $sma_counts['all'] && count( $sma_cards ) === $sma_counts['all'] );

	echo "The next scan\n";
	$sma_run_2    = sma_quick_scan();
	$sma_services = new Services();
	$sma_now      = static fn( string $key ): array => array_column( $sma_services->recommendations()->of_candidates( $sma_run_2, array( $key ) )[ $key ] ?? array(), null, 'type' );
	$sma_again    = $sma_now( $sma_first_key );
	sma_check( 'Decisions stay: what was sent on is still "Sent on", with where it went', $sma_run_2 > $sma_run_1 && 'sent' === ( $sma_again['subject']['status'] ?? '' ) && 'entry:dict-' . $sma_first_key === $sma_again['subject']['sent_ref'] && 'sent' === ( $sma_again['classification_rule']['status'] ?? '' ) && 'new' === ( $sma_again['discovery_card']['status'] ?? '' ) );
	sma_check( 'What was rejected is still rejected, and the sent card is still sent', 'rejected' === ( $sma_now( (string) $sma_third['discovery_card']['subject_key'] )['discovery_card']['status'] ?? '' ) && 'collection:9001' === ( $sma_now( 'jamboree' )['discovery_card']['sent_ref'] ?? '' ) );
	sma_check( 'The everyday word is no candidate any more, and its phrase is marked as an everyday word', array() === $sma_now( $sma_word_key ) && 'general' === ( $sma_services->term_queries()->find( $sma_run_2, $sma_phrase )['known_as'] ?? '' ) );
	sma_check( 'A recommendation of the older scan can no longer be decided ("not_found")', 404 === sma_call( 'POST', "/recommendations/{$sma_rule_id}/decision", array( 'decision' => 'rejected' ) )->get_status() );
	echo "After the next scan: what was sent keeps its note (contract 1.2.0)\n";
	$sma_again = $sma_now( $sma_held_key );
	$sma_shown = array_column( sma_call( 'GET', '/candidates/' . (int) ( $sma_again['discovery_card']['recommendation_id'] ?? 0 ) )->get_data()['candidate']['suggestions'] ?? array(), null, 'type' );
	sma_check( 'The subject the dictionary held already is still "Sent on" with the dictionary\'s key, and the page still says so', 'entry:' . $sma_held_as === ( $sma_again['subject']['sent_ref'] ?? '' ) && false !== strpos( (string) ( $sma_shown['subject']['sent_to'] ?? '' ), 'already holds this name, in the entry "Held Name" (key ' . $sma_held_as . ')' ) );
	$sma_again = $sma_now( $sma_skip_key );
	$sma_shown = array_column( sma_call( 'GET', '/candidates/' . (int) ( $sma_again['discovery_card']['recommendation_id'] ?? 0 ) )->get_data()['candidate']['suggestions'] ?? array(), null, 'type' );
	sma_check( 'The draft made without its subject still says what is to do', $sma_skip_ref === ( $sma_again['discovery_card']['sent_ref'] ?? '' ) && $sma_skipped === ( $sma_shown['discovery_card']['left_out'] ?? null ) && false !== strpos( (string) ( $sma_shown['discovery_card']['notice'] ?? '' ), 'pick a subject there' ) );

	echo "A candidate an approved subject already covers (contract 5.6, version 1.2.0)\n";
	$sma_wide      = $sma_now( $sma_wide_key );
	$sma_lone      = $sma_now( $sma_lone_key );
	$sma_wide_subj = $sma_wide['subject'] ?? $sma_wide['taxonomy_term'] ?? array();
	sma_check( 'Its subject and its rule carry the approved subject\'s key, not a key of their own', 'sma-wide-subject' !== $sma_wide_key && 'sma-wide-subject' === ( $sma_wide_subj['proposal']['entry_key'] ?? '' ) && 'Stand-in Wide Subject' === ( $sma_wide_subj['proposal']['canonical_name'] ?? '' ) && 'sma-wide-subject' === ( $sma_wide['classification_rule']['proposal']['entry_key'] ?? '' ) && 0 === strpos( (string) ( $sma_wide['classification_rule']['proposal']['rule_key'] ?? '' ), 'sma-wide-subject/' ), wp_json_encode( array( $sma_wide_subj['proposal'] ?? null, $sma_wide['classification_rule']['proposal']['rule_key'] ?? null ) ) );
	$sma_fed_by = array( array( 'taxonomy' => 'sm_subject', 'slug' => 'sma-wide-subject' ) );
	sma_check( 'Its card is fed by that subject\'s own term, and lists subjects because approved subjects sit under it', $sma_fed_by === ( $sma_wide['discovery_card']['proposal']['source']['terms'] ?? null ) && 'taxonomy_term_directory' === ( $sma_wide['discovery_card']['proposal']['collection_type'] ?? '' ), wp_json_encode( $sma_wide['discovery_card']['proposal'] ?? null ) );
	sma_check( 'An approved subject with none under it gives a plain collection of its own term', array( array( 'taxonomy' => 'sm_subject', 'slug' => 'sma-lone-subject' ) ) === ( $sma_lone['discovery_card']['proposal']['source']['terms'] ?? null ) && 'taxonomy_collection' === ( $sma_lone['discovery_card']['proposal']['collection_type'] ?? '' ), wp_json_encode( $sma_lone['discovery_card']['proposal'] ?? null ) );
	$sma_one   = sma_call( 'GET', '/candidates/' . (int) ( $sma_wide['discovery_card']['recommendation_id'] ?? 0 ) )->get_data()['candidate'] ?? array();
	$sma_shown = array_column( $sma_one['suggestions'] ?? array(), null, 'type' );
	sma_check( 'The Laboratory names the approved subject on each of its lines', 'sma-wide-subject' === ( $sma_one['approved_subject'] ?? '' ) && 0 === strpos( (string) ( $sma_shown[ (string) ( $sma_wide_subj['type'] ?? '' ) ]['summary'] ?? '' ), 'The approved subject "Stand-in Wide Subject" (key sma-wide-subject) already covers this phrase.' ) && false !== strpos( (string) ( $sma_shown['classification_rule']['summary'] ?? '' ), 'The subject is the approved subject "Stand-in Wide Subject" (key sma-wide-subject).' ) && false !== strpos( (string) ( $sma_shown['discovery_card']['summary'] ?? '' ), 'fed by the approved subject "Stand-in Wide Subject" (key sma-wide-subject), as a list of the subjects under it' ) );
	$sma_calls = count( $sma_taxonomy->calls );
	$sma_data  = sma_call( 'POST', '/recommendations/' . (int) ( $sma_wide_subj['recommendation_id'] ?? 0 ) . '/decision', array( 'decision' => 'approved' ) )->get_data();
	sma_check( 'Approving its subject adds nothing: "Sent on" with the approved subject\'s key, and the page says so', 'sent' === ( $sma_data['suggestion']['status'] ?? '' ) && 'entry:sma-wide-subject' === ( $sma_data['suggestion']['sent_ref'] ?? '' ) && true === ( $sma_data['sending']['already_there'] ?? false ) && $sma_calls === count( $sma_taxonomy->calls ) && 'The historical dictionary already holds it as the approved subject "Stand-in Wide Subject" (key sma-wide-subject).' === ( $sma_data['suggestion']['sent_to'] ?? '' ) );
	$sma_data  = sma_call( 'POST', '/recommendations/' . (int) ( $sma_wide['classification_rule']['recommendation_id'] ?? 0 ) . '/decision', array( 'decision' => 'approved' ) )->get_data();
	$sma_sent  = end( $sma_taxonomy->calls );
	sma_check( 'Its rule is sent for the approved subject', 'sent' === ( $sma_data['suggestion']['status'] ?? '' ) && $sma_calls + 1 === count( $sma_taxonomy->calls ) && 'propose_rule' === $sma_sent[0] && 'sma-wide-subject' === $sma_sent[1]['entry_key'] && 0 === strpos( (string) $sma_sent[1]['rule_key'], 'sma-wide-subject/' ), wp_json_encode( $sma_data['sending'] ?? null ) );
	$sma_response = sma_call( 'POST', '/everyday-words/put-back', array( 'phrase' => $sma_phrase ) );
	sma_check( 'Putting the word back takes it off the list', 200 === $sma_response->get_status() && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_word}" ) && 404 === sma_call( 'POST', '/everyday-words/put-back', array( 'phrase' => $sma_phrase ) )->get_status() );
	$sma_run_3    = sma_quick_scan();
	$sma_services = new Services();
	sma_check( 'After the next scan it is a candidate again', $sma_run_3 > $sma_run_2 && isset( array_column( $sma_services->recommendations()->of_candidates( $sma_run_3, array( $sma_word_key ) )[ $sma_word_key ] ?? array(), null, 'type' )['discovery_card'] ) );

	echo "With the ticked: several candidates in one go\n";
	$sma_was_on                  = array( $GLOBALS['sma_taxonomy_on'], $GLOBALS['sma_discovery_on'] );
	$GLOBALS['sma_taxonomy_on']  = true;
	$GLOBALS['sma_discovery_on'] = true;
	$sma_as( 'subscriber' );
	sma_check( 'A person without the right may not use it', in_array( sma_call( 'POST', '/candidates/ticked', array( 'ids' => array( 1 ), 'action' => 'reject' ) )->get_status(), array( 401, 403 ), true ) && in_array( sma_call( 'POST', '/everyday-words/put-back-ticked', array( 'phrases' => array( 'x' ) ) )->get_status(), array( 401, 403 ), true ) );
	$sma_as( 'historian' );
	$sma_said  = static fn( WP_REST_Response $response ): string => (string) ( $response->get_data()['errors'][0]['message'] ?? '' );
	$sma_tick  = static fn( array $ids, string $action ): array => (array) sma_call( 'POST', '/candidates/ticked', array( 'ids' => $ids, 'action' => $action ) )->get_data();
	$sma_count = static fn(): int => (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'decisions' ) );
	sma_check( 'Nothing ticked is refused in plain words', 'Tick at least one candidate first.' === $sma_said( sma_call( 'POST', '/candidates/ticked', array( 'ids' => array(), 'action' => 'reject' ) ) ) );
	sma_check( 'More than 25 are refused, with how many were ticked', 'At most 25 candidates at a time. 26 were ticked.' === $sma_said( sma_call( 'POST', '/candidates/ticked', array( 'ids' => range( 1, 26 ), 'action' => 'reject' ) ) ) );
	sma_check( 'Anything but approve, reject, take back or set aside is refused', 0 === strpos( $sma_said( sma_call( 'POST', '/candidates/ticked', array( 'ids' => array( 1 ), 'action' => 'remove' ) ) ), 'The ticked candidates can be approved, rejected, taken back or set aside' ) );

	$sma_rows  = (array) sma_call( 'GET', '/candidates', array( 'per_page' => 100 ) )->get_data()['rows'];
	$sma_fresh = static fn( array $row, string $first ): bool => array( $first, 'classification_rule', 'discovery_card' ) === array_column( $row['suggestions'], 'type' ) && array( 'new' ) === array_values( array_unique( array_column( $row['suggestions'], 'status' ) ) ) && ! $row['everyday'];
	// A narrower candidate and the wider one it sits inside, both not decided.
	$sma_pair = array();
	foreach ( $sma_rows as $sma_row ) {
		if ( '' === $sma_row['inside'] || ! $sma_fresh( $sma_row, 'taxonomy_term' ) ) {
			continue;
		}
		$sma_above_id = (int) ( sma_call( 'GET', '/candidates/' . (int) $sma_row['recommendation_id'] )->get_data()['candidate']['inside_id'] ?? 0 );
		foreach ( $sma_rows as $sma_above ) {
			if ( $sma_above_id === (int) $sma_above['recommendation_id'] && '' === $sma_above['inside'] && $sma_fresh( $sma_above, 'subject' ) ) {
				$sma_pair = array( (int) $sma_row['recommendation_id'], $sma_above_id );
				break 2;
			}
		}
	}
	$sma_ids = array();
	foreach ( $sma_rows as $sma_row ) {
		if ( count( $sma_ids ) < 3 && '' === $sma_row['inside'] && $sma_fresh( $sma_row, 'subject' ) && ! in_array( (int) $sma_row['recommendation_id'], $sma_pair, true ) ) {
			$sma_ids[] = (int) $sma_row['recommendation_id'];
		}
	}
	$sma_before = $sma_count();
	$sma_data   = $sma_tick( $sma_ids, 'reject' );
	sma_check( '"Reject all" for three ticked candidates rejects each of their nine suggestions', 3 === count( $sma_ids ) && true === $sma_data['ok'] && 3 === $sma_data['candidates'] && 9 === $sma_data['changed'] && 0 === $sma_data['left'] && $sma_before + 9 === $sma_count(), wp_json_encode( $sma_data ) );
	$sma_data = $sma_tick( $sma_ids, 'reject' );
	sma_check( 'Pressed again it changes nothing, and counts the nine as decided before', 0 === $sma_data['changed'] && 9 === $sma_data['left'], wp_json_encode( $sma_data ) );
	$sma_calls = count( $sma_taxonomy->calls );
	$sma_data  = $sma_tick( $sma_ids, 'approve' );
	sma_check( '"Approve all" leaves rejected suggestions as they are and sends nothing', 0 === $sma_data['changed'] && 9 === $sma_data['left'] && 0 === $sma_data['sent'] && $sma_calls === count( $sma_taxonomy->calls ), wp_json_encode( $sma_data ) );
	$sma_data = $sma_tick( $sma_ids, 'take_back' );
	sma_check( '"Take decisions back" sets the nine back to not decided', 9 === $sma_data['changed'] && 0 === $sma_data['left'] && $sma_before === $sma_count(), wp_json_encode( $sma_data ) );

	sma_check( 'This scan has a narrower candidate and its wider one, both not decided', 2 === count( $sma_pair ) );
	if ( $sma_pair ) {
		$sma_data = $sma_tick( array( $sma_pair[0] ), 'approve' );
		sma_check( '"Approve all" for the narrower one alone: approved, but its subject and rule wait, and the answer says why', 3 === $sma_data['changed'] && 0 === $sma_data['sent'] && 2 === $sma_data['waiting'] && false !== strpos( (string) ( $sma_data['reasons'][0]['message'] ?? '' ), 'Approve that one first' ) && $sma_calls === count( $sma_taxonomy->calls ), wp_json_encode( $sma_data ) );
		$sma_data = $sma_tick( array( $sma_pair[0] ), 'take_back' );
		sma_check( 'Its three approvals can be taken back, because nothing was sent', 3 === $sma_data['changed'] && $sma_before === $sma_count(), wp_json_encode( $sma_data ) );
		$sma_drafts = count( $sma_discovery->drafts );
		$sma_data   = $sma_tick( $sma_pair, 'approve' );
		$sma_new    = array_slice( $sma_taxonomy->calls, $sma_calls );
		sma_check( 'Ticked with its wider one (the narrower one first): the wider subject is sent first, so both subjects and both rules reach the dictionary', 2 === $sma_data['candidates'] && 6 === $sma_data['changed'] && 4 === $sma_data['sent'] && 0 === $sma_data['waiting'] && array( 'propose_entry', 'propose_rule', 'propose_entry', 'propose_rule' ) === array_column( $sma_new, 0 ) && '' === (string) ( $sma_new[0][1]['parent_entry_key'] ?? '' ) && '' !== (string) ( $sma_new[2][1]['parent_entry_key'] ?? '' ), wp_json_encode( array( $sma_data, array_column( $sma_new, 0 ) ) ) );
		sma_check( 'The two cards are only marked as approved: no draft collection is made', $sma_drafts === count( $sma_discovery->drafts ) );
		$sma_data = $sma_tick( array( $sma_pair[1] ), 'take_back' );
		sma_check( '"Take decisions back" takes the card\'s approval back and leaves the two that were sent on', 1 === $sma_data['changed'] && 2 === $sma_data['left'], wp_json_encode( $sma_data ) );
	}

	$sma_data  = $sma_tick( array_slice( $sma_ids, 0, 2 ), 'set_aside' );
	$sma_words = array_map( 'strval', (array) $wpdb->get_col( "SELECT phrase FROM {$sma_t_word}" ) );
	sma_check( '"Set aside as everyday words" for two ticked candidates sets both aside', 2 === $sma_data['changed'] && 2 === count( $sma_words ), wp_json_encode( $sma_data ) );
	sma_check( 'No word ticked, and more than 25 words, are refused in plain words', 'Tick at least one word first.' === $sma_said( sma_call( 'POST', '/everyday-words/put-back-ticked', array( 'phrases' => array() ) ) ) && 'At most 25 words at a time. 26 were ticked.' === $sma_said( sma_call( 'POST', '/everyday-words/put-back-ticked', array( 'phrases' => array_map( 'strval', range( 1, 26 ) ) ) ) ) );
	$sma_data = (array) sma_call( 'POST', '/everyday-words/put-back-ticked', array( 'phrases' => $sma_words ) )->get_data();
	sma_check( '"Put the ticked back" puts both back', 2 === ( $sma_data['changed'] ?? 0 ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_word}" ), wp_json_encode( $sma_data ) );
	list( $GLOBALS['sma_taxonomy_on'], $GLOBALS['sma_discovery_on'] ) = $sma_was_on;

	echo "The shared menu (contract section 14) and the pages\n";
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$sma_as( 'administrator' );
	$sma_globals = array( $GLOBALS['menu'] ?? null, $GLOBALS['submenu'] ?? null, $GLOBALS['admin_page_hooks'] ?? null, $GLOBALS['_registered_pages'] ?? null, $GLOBALS['_parent_pages'] ?? null );
	$GLOBALS['menu']             = array();
	$GLOBALS['submenu']          = array();
	$GLOBALS['admin_page_hooks'] = array();
	$sma_menu                    = new Menu( new ArchiveAnalysisScreen( $sma_services ), new LaboratoryScreen() );
	$sma_menu->add();
	$sma_menu->add_shared_pages();
	$sma_top   = $GLOBALS['menu'][27] ?? array();
	$sma_pages = array_column( $GLOBALS['submenu']['scouting-memories'] ?? array(), 1, 2 );
	sma_check( 'With no shared menu yet: "Scouting Memories" is added at position 27 for people who may edit posts', 'Scouting Memories' === ( $sma_top[0] ?? '' ) && 'edit_posts' === ( $sma_top[1] ?? '' ) && 'scouting-memories' === ( $sma_top[2] ?? '' ) );
	sma_check(
		'Its pages: Dashboard, Archive Analysis, Card Discovery Laboratory, Diagnostics, Settings, each with its right',
		array(
			'scouting-memories'             => 'edit_posts',
			'sma-archive-analysis'          => 'sma_view_reports',
			'sma-laboratory'                => 'sma_view_reports',
			'scouting-memories-diagnostics' => 'edit_posts',
			'scouting-memories-settings'    => 'manage_options',
		) === $sma_pages,
		wp_json_encode( $sma_pages )
	);
	// Another plugin was first: it added the menu and the three shared pages.
	$GLOBALS['menu']             = array( 27 => array( 'Scouting Memories', 'edit_posts', 'scouting-memories' ) );
	$GLOBALS['admin_page_hooks'] = array( 'scouting-memories' => 'scouting-memories' );
	$GLOBALS['submenu']          = array(
		'scouting-memories' => array(
			array( 'Dashboard', 'edit_posts', 'scouting-memories' ),
			array( 'Diagnostics', 'edit_posts', 'scouting-memories-diagnostics' ),
			array( 'Settings', 'manage_options', 'scouting-memories-settings' ),
		),
	);
	$sma_menu->add();
	$sma_menu->add_shared_pages();
	$sma_slugs = array_column( $GLOBALS['submenu']['scouting-memories'], 2 );
	sma_check( 'With the shared menu there already: only this plugin\'s two pages are added, nothing twice', 1 === count( $GLOBALS['menu'] ) && array( 'scouting-memories', 'scouting-memories-diagnostics', 'scouting-memories-settings', 'sma-archive-analysis', 'sma-laboratory' ) === $sma_slugs, wp_json_encode( $sma_slugs ) );
	list( $GLOBALS['menu'], $GLOBALS['submenu'], $GLOBALS['admin_page_hooks'], $GLOBALS['_registered_pages'], $GLOBALS['_parent_pages'] ) = $sma_globals;

	$sma_settings = new SettingsView( $sma_services );
	$sma_print    = static function ( callable $what ): string {
		ob_start();
		$what();
		return (string) ob_get_clean();
	};
	$sma_html = $sma_print( array( $sma_settings, 'shared_checks' ) );
	sma_check( 'Diagnostics: this plugin prints its own section with its checks', false !== strpos( $sma_html, '<h2>Archive Analysis</h2>' ) && false !== strpos( $sma_html, 'All twelve are there.' ) && false !== strpos( $sma_html, 'shared contract 1.3.0' ) && false !== strpos( $sma_html, 'Scouting Memories Discovery is not switched on. The button is not offered.' ) );
	$sma_html = $sma_print( array( $sma_settings, 'shared_settings' ) );
	sma_check( 'Settings: this plugin prints its own form with its own Save button', false !== strpos( $sma_html, 'name="batch_size"' ) && false !== strpos( $sma_html, 'name="sma_from" value="shared"' ) && false !== strpos( $sma_html, 'value="' . SettingsView::ACTION . '"' ) );
	$sma_as( 'subscriber' );
	sma_check( 'A person without the rights gets neither section', '' === $sma_print( array( $sma_settings, 'shared_checks' ) ) && '' === $sma_print( array( $sma_settings, 'shared_settings' ) ) );
	$sma_as( 'historian' );
	sma_check( 'A Historian gets the checks, and no settings form', '' !== $sma_print( array( $sma_settings, 'shared_checks' ) ) && '' === $sma_print( array( $sma_settings, 'shared_settings' ) ) );
	$sma_html = $sma_print( array( new LaboratoryScreen(), 'render' ) );
	sma_check( 'The page Card Discovery Laboratory draws its frame', false !== strpos( $sma_html, '<h1>Card Discovery Laboratory</h1>' ) && false !== strpos( $sma_html, 'id="sma-laboratory"' ) );
	sma_check( 'Its script and style sheet are in the plugin', is_readable( SMA_DIR . 'assets/admin/laboratory.js' ) && is_readable( SMA_DIR . 'assets/admin/laboratory.css' ) && false === strpos( $sma_html, 'is missing' ) );
} finally {
	// Leave nothing of the tests: no decision, no everyday word, every recommendation "not decided".
	wp_set_current_user( 0 );
	$wpdb->query( "DELETE FROM {$sma_t_dec}" );
	$wpdb->query( "DELETE FROM {$sma_t_word}" );
	$wpdb->query( "UPDATE {$sma_t_rec} SET status = 'new', decided_by = 0, decided_at = NULL, sent_ref = '', sent_note = ''" );
	foreach ( $sma_kept_decisions as $sma_row ) {
		$wpdb->insert( $sma_t_dec, $sma_row );
	}
	foreach ( $sma_kept_words as $sma_row ) {
		$wpdb->insert( $sma_t_word, $sma_row );
	}
	$sma_latest = $sma_runs->latest_with_status( RunRepository::COMPLETED );
	if ( $sma_latest ) {
		( new Services() )->recommendations()->apply_decisions( (int) $sma_latest['id'] );
	}
	restore_error_handler();
}

echo "After the tests\n";
$sma_outside = array();
foreach ( $GLOBALS['sma_wrote_outside'] as $sma_table => $sma_statements ) {
	$sma_outside[] = $sma_table . ' (' . count( $sma_statements ) . '): ' . $sma_statements[0];
}
sma_check( 'Every statement of these tests that writes went to the tables of this plugin (' . number_format( $GLOBALS['sma_writes'] ) . ' looked at)', $GLOBALS['sma_writes'] > 0 && array() === $sma_outside, implode( "\n          ", $sma_outside ) );
sma_check( 'The decisions and everyday words from before the tests are back, and nothing of the tests is left', count( $sma_kept_decisions ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_dec}" ) && count( $sma_kept_words ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sma_t_word}" ) );

echo "\n";
if ( $GLOBALS['sma_failed'] ) {
	echo count( $GLOBALS['sma_failed'] ) . ' of ' . $GLOBALS['sma_checks'] . " checks FAILED:\n  " . implode( "\n  ", $GLOBALS['sma_failed'] ) . "\n";
	exit( 1 );
}
echo 'All ' . $GLOBALS['sma_checks'] . " checks passed.\n";
