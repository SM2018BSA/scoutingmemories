<?php
/**
 * The dictionary's REST routes for the Subjects tab of the My Account page: each one answers a
 * historian (who has the right to change the dictionary) and refuses a subscriber with 403.
 * Works with entries and one memory of its own and leaves the site as it found it.
 *
 * ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/rest-dictionary.php
 */
require_once __DIR__ . '/fixture.php';
$fixture = new SmtTestFixture();
if ( ! SmtTestFixture::may_run( 'rest-dictionary.php' ) ) { return; }
$fixture->sweep();
$before = SmtTestFixture::picture();
$s      = \ScoutingMemories\Taxonomy\Plugin::services();
$pass   = 0;
$fail   = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$pass, &$fail ): void {
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . substr( (string) wp_json_encode( $shown ), 0, 900 ) ) . "\n";
};
$as   = static fn( string $login ) => wp_set_current_user( '' === $login ? 0 : (int) get_user_by( 'login', $login )->ID );
$rest = static function ( string $method, string $path, array $params = array() ): array {
	$request = new WP_REST_Request( $method, '/sm-taxonomy/v1' . $path );
	if ( 'GET' === $method ) {
		$request->set_query_params( $params );
	} else {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
	}
	$response = rest_do_request( $request );
	return array( 'status' => $response->get_status(), 'data' => (array) $response->get_data() );
};
$entry = static fn( string $key ) => $s->entries()->find_by_key( $key );
$k     = 'smt-test-rest';

// Every route, with what it is sent. Each is first tried by a subscriber, then by a historian.
$routes = array(
	array( 'GET', '/entries', array() ),
	array( 'GET', '/entries/' . $k, array() ),
	array( 'POST', '/entries', array( 'canonical_name' => 'Quillbrook Rest Day', 'domain' => 'general', 'aliases' => array( 'Quillbrook Day Off' ), 'entry_key' => $k ) ),
	array( 'POST', '/entries/' . $k . '/rename', array( 'name' => 'Quillbrook Rest Days' ) ),
	array( 'POST', '/entries/' . $k . '/correct', array( 'changes' => array( 'date_start' => '1955' ) ) ),
	array( 'POST', '/entries/' . $k . '/words', array( 'kind' => 'alias', 'value' => 'Quillbrook Holiday' ) ),
	array( 'DELETE', '/entries/' . $k . '/words', array( 'kind' => 'alias', 'value' => 'Quillbrook Holiday' ) ),
	array( 'POST', '/entries/' . $k . '/words/remove', array( 'kind' => 'alias', 'value' => 'Quillbrook Day Off' ) ),
	array( 'POST', '/entries/' . $k . '/verify', array() ),
	array( 'POST', '/entries/' . $k . '/approve', array() ),
	array( 'POST', '/entries/' . $k . '/candidate', array() ),
	array( 'POST', '/entries/' . $k . '/deprecate', array() ),
	array( 'POST', '/entries/' . $k . '/remove', array() ),
	array( 'POST', '/entries/' . $k . '/merge', array( 'into' => $k . '-stays' ) ),
);
foreach ( array( 'smtest_subscriber', '' ) as $login ) {
	$as( $login );
	$refused = array();
	foreach ( $routes as $route ) {
		$got = $rest( ...$route );
		if ( ( '' === $login ? 401 : 403 ) !== $got['status'] ) {
			$refused[] = $route[0] . ' ' . $route[1] . ' ' . $got['status'];
		}
	}
	$check( 'every route refuses ' . ( $login ?: 'a visitor' ) . ' (' . ( '' === $login ? 401 : 403 ) . ') and changes nothing', array() === $refused && null === $entry( $k ), $refused );
}

$as( 'smtest_historian' );
$check( 'the historian has the right to change the dictionary', current_user_can( 'smt_manage_vocabulary' ) && current_user_can( 'smt_review' ) );

// Add.
$got = $rest( ...$routes[2] );
$check( 'POST /entries adds a candidate', 200 === $got['status'] && $got['data']['ok'] && $k === $got['data']['entry_key'] && 'candidate' === $entry( $k )->status && array( 'Quillbrook Day Off' ) === $entry( $k )->aliases, $got );
$got = $rest( 'POST', '/entries', array( 'canonical_name' => 'quillbrook rest day', 'domain' => 'general' ) );
$check( 'a held name is refused with 409 and the known sentence', 409 === $got['status'] && 'Nothing was added: the dictionary already has an entry named "Quillbrook Rest Day" (key smt-test-rest). Use that entry.' === $got['data']['errors'][0]['message'] && $k === $got['data']['entry_key'], $got );
$got = $rest( 'POST', '/entries', array( 'canonical_name' => 'Quillbrook Kindless', 'domain' => 'nothing-such' ) );
$check( 'a kind not in the list is refused with 400', 400 === $got['status'] && 'invalid' === $got['data']['errors'][0]['code'], $got );
$rest( 'POST', '/entries', array( 'canonical_name' => 'Quillbrook Rest Stays', 'domain' => 'general', 'entry_key' => $k . '-stays' ) );

// Read.
$got = $rest( 'GET', '/entries/' . $k );
$one = $got['data']['entry'] ?? array();
$check( 'GET /entries/{key} gives every part of the entry, memories 0, and the kinds', 200 === $got['status'] && 'Quillbrook Rest Day' === $one['canonical_name'] && 0 === $one['memories'] && 'unverified' === $one['verification_status'] && isset( $one['aliases'], $one['ocr_variants'], $one['supporting_terms'], $one['exclusion_terms'], $one['parent_entry_key'], $one['domain'], $one['status'], $one['source_refs'], $got['data']['domains']['general'] ), $got );
$got = $rest( 'GET', '/entries/smt-test-nobody' );
$check( 'an entry that is not there: 404', 404 === $got['status'] && 'not_found' === $got['data']['errors'][0]['code'], $got );
$got = $rest( 'GET', '/entries', array( 'search' => 'smt-test-rest' ) );
$row = $got['data']['entries'][0] ?? array();
$check( 'GET /entries without a state lists candidates and approved entries, with verification, memories and total', 200 === $got['status'] && 2 === $got['data']['total'] && 2 === count( $got['data']['entries'] ) && array_key_exists( 'verification_status', $row ) && array_key_exists( 'memories', $row ) && isset( $got['data']['domains'] ), $got );
$got = $rest( 'GET', '/entries', array( 'search' => 'smt-test-rest', 'limit' => 1, 'offset' => 1 ) );
$check( 'limit and offset page the list; total stays the whole count', 1 === count( $got['data']['entries'] ) && 2 === $got['data']['total'] && $k . '-stays' === $got['data']['entries'][0]['entry_key'], $got );
$got = $rest( 'GET', '/entries', array( 'status' => 'approved', 'search' => 'smt-test-rest' ) );
$check( 'status=approved lists none of the two candidates', 0 === $got['data']['total'], $got );
$got = $rest( 'GET', '/entries', array( 'status' => 'everything' ) );
$check( 'an unknown state is refused with 400', 400 === $got['status'], $got );
$got = $rest( 'GET', '/entries', array( 'domain' => 'camporees', 'search' => 'smt-test-rest' ) );
$check( 'domain narrows the list', 200 === $got['status'] && 0 === $got['data']['total'], $got );
$got = $rest( 'GET', '/entries', array( 'domain' => 'not-a-kind' ) );
$check( 'an unknown kind is refused with 400', 400 === $got['status'], $got );
$got = $rest( 'GET', '/entries', array( 'limit' => 9999 ) );
$check( 'at most 500 entries come at once', count( $got['data']['entries'] ) <= 500, count( $got['data']['entries'] ) );

// Change.
$got = $rest( ...$routes[3] );
$check( 'rename: the new name; the old one kept as another name', 200 === $got['status'] && true === $got['data']['kept'] && 'Quillbrook Rest Days' === $entry( $k )->canonical_name && in_array( 'Quillbrook Rest Day', $entry( $k )->aliases, true ), $got );
$got = $rest( 'POST', '/entries/' . $k . '/rename', array( 'name' => 'Quillbrook Rest Week', 'keep_old' => false ) );
$check( 'rename with keep_old false does not keep it', 200 === $got['status'] && false === $got['data']['kept'] && ! in_array( 'Quillbrook Rest Days', $entry( $k )->aliases, true ), $got );
$got = $rest( 'POST', '/entries/' . $k . '/rename', array( 'name' => ' ' ) );
$check( 'rename to nothing: 400, "The entry needs a name."', 400 === $got['status'] && 'The entry needs a name.' === $got['data']['errors'][0]['message'], $got );
$got = $rest( ...$routes[4] );
$check( 'correct changes what it is given', 200 === $got['status'] && '1955' === $entry( $k )->date_start, $got );
$got = $rest( 'POST', '/entries/' . $k . '/correct', array( 'changes' => array( 'status' => 'approved', 'entry_key' => 'smt-test-other' ) ) );
$check( 'correct does not change the state or the key', 200 === $got['status'] && 'candidate' === $entry( $k )->status && null !== $entry( $k ), $got );
$got = $rest( ...$routes[5] );
$check( 'POST words adds a word', 200 === $got['status'] && in_array( 'Quillbrook Holiday', $entry( $k )->aliases, true ), $got );
$got = $rest( ...$routes[6] );
$check( 'DELETE words takes it away', 200 === $got['status'] && ! in_array( 'Quillbrook Holiday', $entry( $k )->aliases, true ), $got );
$got = $rest( ...$routes[7] );
$check( 'POST words/remove takes one away too', 200 === $got['status'] && ! in_array( 'Quillbrook Day Off', $entry( $k )->aliases, true ), $got );
$got = $rest( ...$routes[6] );
$check( 'a word it does not have: refused', 200 !== $got['status'] && ! $got['data']['ok'], $got );
$got = $rest( ...$routes[8] );
$check( 'verify marks it verified', 200 === $got['status'] && 'verified' === $entry( $k )->verification_status, $got );
$got = $rest( ...$routes[9] );
$check( 'approve makes it a subject', 200 === $got['status'] && 'approved' === $entry( $k )->status && false !== get_term_by( 'slug', $k, 'sm_subject' ), $got );

$got = $rest( ...$routes[10] );
$check( 'candidate returns it to candidate, and its subject goes', 200 === $got['status'] && 'candidate' === $entry( $k )->status && false === get_term_by( 'slug', $k, 'sm_subject' ), $got );
$rest( ...$routes[9] );

// A filed memory: the count follows.
$as( 'smtest_admin' );
$s->rule_service()->make_usual( $k );
$s->rule_service()->validate( $k . '/names' );
$memory = $fixture->filed_memory( 'the Quillbrook Rest Week of 1955', $k );
$as( 'smtest_historian' );
$got = $rest( 'GET', '/entries/' . $k );
$check( 'memories: the one published memory filed under it, as Discovery counts it too', $memory > 0 && 1 === $got['data']['entry']['memories'] && 1 === SmtTestFixture::discovery_count( $k ), $got['data']['entry']['memories'] ?? null );
$got = $rest( 'GET', '/entries', array( 'status' => 'approved', 'search' => $k ) );
$check( 'and in the list', 1 === ( $got['data']['entries'][0]['memories'] ?? null ), $got );

$got = $rest( ...$routes[12] );
$check( 'remove refuses an approved entry', 200 !== $got['status'] && null !== $entry( $k ), $got );
$got = $rest( ...$routes[10] );
$check( 'candidate refuses while a memory is filed under it (409)', 409 === $got['status'] && 'approved' === $entry( $k )->status, $got );
$got = $rest( ...$routes[11] );
$check( 'deprecate deprecates it', 200 === $got['status'] && 'deprecated' === $entry( $k )->status, $got );
$got = $rest( 'GET', '/entries', array( 'status' => 'deprecated', 'search' => 'smt-test-rest' ) );
$check( 'status=deprecated lists it; status=all lists both', 1 === $got['data']['total'] && 2 === $rest( 'GET', '/entries', array( 'status' => 'all', 'search' => 'smt-test-rest' ) )['data']['total'], $got );

$rest( 'POST', '/entries', array( 'canonical_name' => 'Quillbrook Rest Copy', 'domain' => 'general', 'entry_key' => $k . '-copy' ) );
$got = $rest( 'POST', '/entries/' . $k . '-copy/merge', array( 'into' => $k . '-stays' ) );
$check( 'merge folds a candidate into the entry that stays', 200 === $got['status'] && null === $entry( $k . '-copy' ) && in_array( 'Quillbrook Rest Copy', $entry( $k . '-stays' )->aliases, true ), $got );
$rest( 'POST', '/entries', array( 'canonical_name' => 'Quillbrook Rest Mistake', 'domain' => 'general', 'entry_key' => $k . '-mistake' ) );
$got = $rest( 'POST', '/entries/' . $k . '-mistake/remove' );
$check( 'remove takes a candidate away', 200 === $got['status'] && null === $entry( $k . '-mistake' ), $got );

$as( 'smtest_admin' );
$fixture->remove();
$check( 'end: the site is as it was found', SmtTestFixture::picture() === $before );
echo "\n$pass passed, $fail failed\n" . ( $fail ? "$fail CHECKS FAILED\n" : "ALL CHECKS PASSED\n" );
