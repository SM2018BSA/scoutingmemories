<?php
/**
 * What rename.mjs asks the test website outside the browser: throwaway entries and one filed
 * memory of its own, where they stand, and their removal. The renaming itself is clicked.
 *
 *   setup | state | clean
 *
 * ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/browser/rename-helper.php state
 */

use ScoutingMemories\Taxonomy\Plugin;

require dirname( __DIR__ ) . '/integration/fixture.php';

$say = static function ( array $answer ): void {
	echo wp_json_encode( $answer ) . "\n";
};
if ( ! SmtTestFixture::may_run( 'rename-helper.php' ) ) {
	return;
}
$s       = Plugin::services();
$fixture = new SmtTestFixture();
$command = (string) ( $args[0] ?? '' );
$option  = 'smt_test_rename';
$note    = (array) get_option( $option, array() );
$keys    = array( 'smt-test-r-approved', 'smt-test-r-candidate', 'smt-test-r-other' );
$real    = static fn(): string => md5( (string) wp_json_encode( array_map( static fn( $e ): array => $e->to_array(), array_values( array_filter( $s->entries()->find_all(), static fn( $e ): bool => 0 !== strpos( $e->entry_key, 'smt-test-' ) ) ) ) ) );
$clean   = static function () use ( $fixture, $note ): void {
	$fixture->own_job( (int) ( $note['job'] ?? 0 ) );
	$fixture->batch( (string) ( $note['batch'] ?? '' ) );
	$fixture->remove();
};

if ( 'setup' === $command ) {
	$clean();
	$picture = SmtTestFixture::picture();
	$was     = $real();
	foreach ( array( 'Quillbrook Regatta', 'Quillbrook Canoe Race', 'Quillbrook Bonfire' ) as $i => $name ) {
		$s->dictionary()->propose( array( 'entry_key' => $keys[ $i ], 'canonical_name' => $name, 'domain' => 'general' ) );
	}
	$s->dictionary()->approve( $keys[0] );
	$s->rule_service()->make_usual( $keys[0] );
	$s->rule_service()->validate( $keys[0] . '/names' );
	$memory = $fixture->filed_memory( 'the Quillbrook Regatta of 1955', $keys[0] );
	$jobs   = $s->jobs()->find_all( array(), 1 );
	update_option( $option, array( 'picture' => $picture, 'real' => $was, 'memory' => $memory, 'job' => (int) $jobs[0]['job_id'], 'batch' => (string) $s->log()->batches( 1 )[0]['batch_id'] ), false );
	$say( array( 'memory' => $memory ) );
} elseif ( 'state' === $command ) {
	$of    = static fn( string $key ): array => array_intersect_key( (array) $s->entries()->find_by_key( $key )?->to_array(), array_flip( array( 'canonical_name', 'aliases', 'status' ) ) );
	$term  = get_term_by( 'slug', $keys[0], 'sm_subject' );
	$say(
		array(
			'approved'  => $of( $keys[0] ),
			'candidate' => $of( $keys[1] ),
			'stays'     => array(
				'term'      => $term ? (int) $term->term_id : 0,
				'filed'     => wp_get_object_terms( (int) ( $note['memory'] ?? 0 ), 'sm_subject', array( 'fields' => 'slugs' ) ),
				'discovery' => SmtTestFixture::discovery_count( $keys[0] ),
				'rules'     => array_map( static fn( $r ): string => $r->rule_key . ' ' . $r->version . ' ' . $r->status, array_values( array_filter( $s->rules()->current(), static fn( $r ): bool => $keys[0] === $r->entry_key ) ) ),
			),
			'term_name' => $term ? html_entity_decode( $term->name ) : '',
		)
	);
} elseif ( 'clean' === $command ) {
	$clean();
	delete_option( $option );
	$say( array( 'as_found' => SmtTestFixture::picture() === ( $note['picture'] ?? null ), 'real_entries_same' => $real() === ( $note['real'] ?? '' ) ) );
}
