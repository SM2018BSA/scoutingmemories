<?php
/**
 * Integration check of what other plugins and the screens lean on: the contract's API
 * (6.1), the version filter (section 1), the taxonomy (section 2), the rights (section 8)
 * and the REST routes (section 9).
 *
 * It works beside whatever the test site holds. It makes two candidate entries (smt-test-…),
 * a draft rule, a draft memory and one dry-run job of its own, removes them at its end, and
 * proves that everything else is as it was. It resets nothing.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/contract.php
 *
 * @package ScoutingMemories\Taxonomy
 */

require __DIR__ . '/fixture.php';
if ( ! SmtTestFixture::may_run( 'contract.php' ) ) {
	return;
}

global $wpdb;
$fixture = new SmtTestFixture();
$fixture->sweep();
$before  = SmtTestFixture::picture();
$failed  = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$failed ): void {
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
	$failed += $ok ? 0 : 1;
};
$as     = static function ( string $login ): void {
	wp_set_current_user( $login ? (int) get_user_by( 'login', $login )->ID : 0 );
};
$rest   = static function ( string $method, string $path, array $params = array() ): array {
	$request = new WP_REST_Request( $method, '/sm-taxonomy/v1' . $path );
	if ( 'GET' === $method ) {
		$request->set_query_params( $params );
	} else {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
	}
	$response = rest_do_request( $request );
	return array( $response->get_status(), (array) $response->get_data() );
};

// Other sessions add test entries of their own (keys beginning sma-test-). These checks count the example's only.
$example = static fn( array $rows, string $key ): int => count( array_filter( $rows, static fn( $row ): bool => 0 === strpos( (string) ( $row[ $key ] ?? '' ), 'national-jamboree' ) ) );

// Section 1 and 6.
$versions = apply_filters( 'sm_hds_contract_versions', array() );
$api      = apply_filters( 'sm_taxonomy_api', null );
$check( 'the plugin reports contract 1.3.0', '1.3.0' === ( $versions['scouting-memories-taxonomy'] ?? '' ) && '1.3.0' === SMT_CONTRACT, $versions );
$check( 'sm_taxonomy_api gives an object with the eight methods', is_object( $api ) && ! array_diff( array( 'contract_version', 'vocabulary', 'find_entry', 'build_document', 'classify', 'propose_entry', 'propose_rule', 'enqueue_scan' ), get_class_methods( $api ) ) );
$check( 'contract_version()', '1.3.0' === $api->contract_version() );

// Section 2.
$taxonomy = get_taxonomy( 'sm_subject' );
$check(
	'sm_subject is registered exactly as the contract says',
	$taxonomy && array( 'post' ) === $taxonomy->object_type && $taxonomy->hierarchical && ! $taxonomy->public && ! $taxonomy->publicly_queryable && $taxonomy->show_ui && ! $taxonomy->show_in_menu
		&& $taxonomy->show_admin_column && $taxonomy->show_in_rest && false === $taxonomy->rewrite && false === $taxonomy->query_var
		&& 'smt_manage_vocabulary' === $taxonomy->cap->manage_terms && 'smt_manage_vocabulary' === $taxonomy->cap->edit_terms && 'smt_manage_vocabulary' === $taxonomy->cap->delete_terms && 'smt_apply_classifications' === $taxonomy->cap->assign_terms,
	$taxonomy ? get_object_vars( $taxonomy ) : null
);

// 5.2, 5.1, 5.4.
// A candidate entry of this check's own, with a draft rule, and a second one that no memory names.
$api->propose_entry( array( 'entry_key' => 'smt-test-contract', 'canonical_name' => 'Quillbrook Encampment', 'domain' => 'camp-life', 'date_start' => '1964-07-17', 'date_end' => '1964-07-23' ) );
$api->propose_entry( array( 'entry_key' => 'smt-test-contract-other', 'canonical_name' => 'Quillbrook Regatta', 'domain' => 'local-events' ) );
$api->propose_rule(
	array(
		'rule_key'   => 'smt-test-contract/names',
		'entry_key'  => 'smt-test-contract',
		'conditions' => array( 'any' => array( array( 'type' => 'alias_of_entry', 'field' => 'any', 'value' => array() ) ) ),
	)
);
$entry = $api->find_entry( 'smt-test-contract' );
$check( 'find_entry gives the contract\'s shape', $entry && 'sm-hds/dictionary-entry/1' === $entry['schema'] && 'candidate' === $entry['status'] && 'unverified' === $entry['verification_status'] && '' === $entry['term_slug'] && '1964-07-17' === $entry['date_start'] && ! array_diff( array( 'entry_key', 'domain', 'canonical_name', 'parent_entry_key', 'aliases', 'ocr_variants', 'supporting_terms', 'exclusion_terms', 'date_start', 'date_end', 'places', 'source_refs', 'taxonomy' ), array_keys( $entry ) ), $entry );
$check( 'find_entry of an unknown key is null', null === $api->find_entry( 'no-such-entry' ) );
$check( 'vocabulary() lists approved entries only', array( 'approved' ) === array_values( array_unique( array_column( $api->vocabulary(), 'status' ) ) ) || array() === $api->vocabulary(), array_count_values( array_column( $api->vocabulary(), 'status' ) ) );
$check( 'so a candidate is not in it', ! in_array( 'smt-test-contract', array_column( $api->vocabulary(), 'entry_key' ), true ) );
$narrow = $api->vocabulary( array( 'status' => 'candidate', 'domain' => 'camp-life' ) );
$check( 'vocabulary( domain, status ) narrows', in_array( 'smt-test-contract', array_column( $narrow, 'entry_key' ), true ) && ! in_array( 'smt-test-contract-other', array_column( $narrow, 'entry_key' ), true ) && array( 'camp-life' ) === array_values( array_unique( array_column( $narrow, 'domain' ) ) ) && 1 === count( $api->vocabulary( array( 'status' => 'candidate', 'search' => 'smt-test-contract-other' ) ) ), array_column( $narrow, 'entry_key' ) );
$check( 'the example is in the dictionary: 24 entries', 24 === $example( $api->vocabulary( array( 'status' => array( 'approved', 'candidate' ) ) ), 'entry_key' ) );

$document = $api->build_document( 3599 );
$check( 'build_document gives the contract\'s shape', $document && 'sm-hds/document/1' === $document['schema'] && 3599 === $document['post_id'] && 40 === strlen( $document['content_hash'] ) && is_array( $document['subject'] ) && is_array( $document['terms'] ) && array_key_exists( 'start', $document['years'] ) && is_bool( $document['is_public'] ) && isset( $document['ocr_pages'][0]['page'], $document['ocr_pages'][0]['text'] ), $document ? array_keys( $document ) : null );
$pdf_memory = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id LIMIT 1", '_scouting_pdf_text' ) );
$pages      = (array) ( $api->build_document( $pdf_memory )['ocr_pages'] ?? array() );
$check( 'every page of PDF text carries doc_key, page and text (1.1.0)', $pages && count( $pages ) === count( array_filter( $pages, static fn( $page ): bool => isset( $page['doc_key'], $page['page'], $page['text'] ) && is_string( $page['doc_key'] ) && $page['page'] >= 1 ) ), array( $pdf_memory, count( $pages ) ) );
$check( 'build_document without PDF text leaves ocr_pages out', ! isset( $api->build_document( 3599, false )['ocr_pages'] ) );
$check( 'build_document of something that is not a memory is null', null === $api->build_document( 999999 ) );
$check( 'the same memory gives the same content_hash', $document['content_hash'] === $api->build_document( 3599 )['content_hash'] );

// A draft memory of this check's own that names the candidate entry.
$memory   = $fixture->memory( 'the Quillbrook Encampment of 1964' );
$document = $api->build_document( $memory );
$own      = static fn( array $rows ): array => array_values( array_filter( $rows, static fn( $row ): bool => 0 === strpos( (string) $row['entry_key'], 'smt-test-' ) ) );
$check( 'classify() without drafts finds nothing for a candidate with a draft rule', array() === $own( $api->classify( $document ) ) );
$results = $own( $api->classify( $document, array( 'include_drafts' => true ) ) );
$one     = $results[0] ?? array();
$check( 'classify() with drafts gives results in the contract\'s shape', $one && 'sm-hds/classification-result/1' === $one['schema'] && $memory === $one['post_id'] && 'smt-test-contract' === $one['entry_key'] && 'sm_subject' === $one['taxonomy'] && is_int( $one['score'] ) && in_array( $one['relationship'], array( 'primary', 'secondary', 'incidental', 'ambiguous' ), true ) && true === $one['needs_review'] && $document['content_hash'] === $one['content_hash'] && isset( $one['evidence'][0]['field'], $one['evidence'][0]['offset'], $one['evidence'][0]['length'], $one['evidence'][0]['matched'], $one['evidence'][0]['snippet'] ) && array_key_exists( 'page', $one['evidence'][0] ) && 1 === count( $results ), $results );
$check( 'the evidence points at the words: offset and length cut the match out of the title', mb_strtolower( mb_substr( $document['title'], $one['evidence'][0]['offset'], $one['evidence'][0]['length'] ) ) === mb_strtolower( $one['evidence'][0]['matched'] ), $one['evidence'][0] ?? null );
$check( 'classify( entry_keys ) narrows to those subjects', array() === $api->classify( $document, array( 'include_drafts' => true, 'entry_keys' => array( 'smt-test-contract-other' ) ) ) && 1 === count( $api->classify( $document, array( 'include_drafts' => true, 'entry_keys' => array( 'smt-test-contract' ) ) ) ) );

// Section 8: rights are granted by role and written nowhere.
$role = get_role( 'administrator' );
$check( 'no right is written into a role', ! $role->has_cap( 'smt_review' ) && ! $role->has_cap( 'smt_apply_classifications' ) );
$as( 'smtest_historian' );
$check( 'a historian may review and manage the vocabulary, not rules, the queue or filing', current_user_can( 'smt_review' ) && current_user_can( 'smt_manage_vocabulary' ) && ! current_user_can( 'smt_manage_rules' ) && ! current_user_can( 'smt_run_queue' ) && ! current_user_can( 'smt_apply_classifications' ) );
$check( 'propose_rule is refused for a historian (not_allowed)', 'not_allowed' === $api->propose_rule( array( 'rule_key' => 'national-jamborees/x', 'entry_key' => 'national-jamborees' ) )['errors'][0]['code'] );
$as( 'smtest_subscriber' );
$check( 'a subscriber has none of the rights', ! current_user_can( 'smt_review' ) && ! current_user_can( 'smt_manage_vocabulary' ) );
$check( 'propose_entry is refused for a subscriber (not_allowed)', 'not_allowed' === $api->propose_entry( array( 'canonical_name' => 'X', 'domain' => 'awards' ) )['errors'][0]['code'] );

// Section 9: REST.
$as( '' );
list( $status ) = $rest( 'GET', '/results' );
$check( 'REST: a visitor is refused', in_array( $status, array( 401, 403 ), true ), $status );
$as( 'smtest_subscriber' );
list( $status ) = $rest( 'GET', '/results' );
$check( 'REST: a subscriber is refused', 403 === $status, $status );
$as( 'smtest_historian' );
list( $status, $data ) = $rest( 'GET', '/results', array( 'queue' => 'suggested', 'review_status' => 'pending' ) );
$check( 'REST: a historian reads the review queue', 200 === $status && true === $data['ok'] && isset( $data['items'], $data['total'], $data['counts']['suggested'] ), array( $status, array_keys( $data ) ) );
list( $status ) = $rest( 'POST', '/jobs', array( 'mode' => 'full' ) );
$check( 'REST: a historian may not start a job', 403 === $status, $status );
list( $status ) = $rest( 'GET', '/rules' );
$check( 'REST: a historian may not read the rules screen', 403 === $status, $status );
list( $status, $data ) = $rest( 'GET', '/entries' );
$check( 'REST: the dictionary for choosing a subject', 200 === $status && 24 === $example( $data['entries'], 'entry_key' ), $status );
$as( 'smtest_admin' );
list( $status, $data ) = $rest( 'GET', '/rules' );
$check( 'REST: rules, newest version of each', 200 === $status && 94 === $example( $data['rules'], 'rule_key' ) && isset( $data['scoring']['base'] ), array( $status, count( $data['rules'] ?? array() ) ) );
// A job of this check's own, so that the job routes have one to show whatever else is in the table.
$own = (int) ( $fixture->job( array( 'mode' => 'posts', 'post_ids' => array( 3599 ) ) )['job_id'] ?? 0 );
list( $status, $data ) = $rest( 'GET', '/jobs' );
$mine = array_values( array_filter( (array) ( $data['jobs'] ?? array() ), static fn( $job ): bool => $own === (int) $job['job_id'] ) );
$check( 'REST: jobs, with the dry run this check just made', 200 === $status && $own > 0 && 1 === count( $mine ) && isset( $mine[0]['mode_label'], $mine[0]['found'] ), array( $status, $own ) );
list( $status, $data ) = $rest( 'GET', '/jobs/' . $own . '/results', array( 'per_page' => 5 ) );
$check( 'REST: a job\'s results', 200 === $status && isset( $data['items'] ) && $data['total'] > 0, array( $status, $data['total'] ?? null ) );
list( $status, $data ) = $rest( 'GET', '/jobs/999999' );
$check( 'REST: an unknown job is 404 with the contract\'s error shape', 404 === $status && false === $data['ok'] && 'not_found' === $data['errors'][0]['code'], array( $status, $data ) );
list( $status, $data ) = $rest( 'GET', '/batches' );
$check( 'REST: batches', 200 === $status && is_array( $data['batches'] ), $status );
list( $status, $data ) = $rest( 'GET', '/memories', array( 'search' => 'jamboree' ) );
$check( 'REST: memories to try a rule on', 200 === $status && count( $data['memories'] ) > 0, array( $status, $data ) );
$rule = array(
	'rule_key'   => 'national-jamboree-1964/preview-test',
	'entry_key'  => 'national-jamboree-1964',
	'conditions' => array( 'all' => array( array( 'type' => 'phrase', 'field' => 'title', 'value' => array( 'Valley Forge' ) ), array( 'type' => 'regex', 'field' => 'title', 'value' => array( '19\d4' ) ) ) ),
);
list( $status, $data ) = $rest( 'POST', '/rules/preview', array( 'rule' => $rule, 'post_ids' => array( 3599, 3497, 4340 ) ) );
$check( 'REST: a rule that is not saved can be tried; it kept nothing', 200 === $status && 3 === $data['read'] && 1 === count( $data['results'] ) && 3599 === $data['results'][0]['post_id'] && null === ScoutingMemories\Taxonomy\Plugin::services()->rules()->find_current( 'national-jamboree-1964/preview-test' ), array( $status, $data ) );
list( $status, $data ) = $rest( 'POST', '/rules', array( 'rule' => array( 'rule_key' => 'wrong key', 'entry_key' => 'national-jamboree-1964', 'conditions' => array() ) ) );
$check( 'REST: a rule that is wrong is refused with plain sentences (400 invalid)', 400 === $status && 'invalid' === $data['errors'][0]['code'] && '' !== $data['errors'][0]['message'], array( $status, $data ) );
list( $status, $data ) = $rest( 'POST', '/rules', array( 'rule' => array( 'rule_key' => 'national-jamboree-1964/bad-pattern', 'entry_key' => 'national-jamboree-1964', 'conditions' => array( 'any' => array( array( 'type' => 'regex', 'value' => array( '(unclosed' ) ) ) ) ) ) );
$check( 'REST: a pattern that cannot be read is refused', 400 === $status, array( $status, $data ) );

$fixture->remove();
$after = SmtTestFixture::picture();
$check( 'end: this check\'s entries, rule, memory and job are gone', null === $api->find_entry( 'smt-test-contract' ) && null === get_post( $memory ) && null === ScoutingMemories\Taxonomy\Plugin::services()->jobs()->find( $own ) );
$check( 'end: everything else on the test site is as it was found', $before === $after, array( 'before' => $before, 'after' => $after ) );

echo $failed ? "\n{$failed} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
