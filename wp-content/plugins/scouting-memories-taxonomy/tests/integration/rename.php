<?php
/**
 * An entry is renamed: its key, its subject's slug, its rules, its filed memory and Discovery's
 * count stay. Works with entries and one memory of its own and leaves the site as it found it.
 *
 * ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/rename.php
 */
require_once __DIR__ . '/fixture.php';
$fixture = new SmtTestFixture();
if ( ! SmtTestFixture::may_run( 'rename.php' ) ) { return; }
$fixture->sweep();
$before = SmtTestFixture::picture();
$names  = static fn(): array => array_map( static fn( $e ): string => $e->entry_key . '=' . $e->canonical_name, array_filter( \ScoutingMemories\Taxonomy\Plugin::services()->entries()->find_all(), static fn( $e ): bool => 0 !== strpos( $e->entry_key, 'smt-test-' ) ) );
$real   = $names();
$s      = \ScoutingMemories\Taxonomy\Plugin::services();
$d      = $s->dictionary();
$pass   = 0;
$fail   = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$pass, &$fail ): void {
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
};
$as      = static fn( string $login ) => wp_set_current_user( '' === $login ? 0 : (int) get_user_by( 'login', $login )->ID );
$entry   = static fn( string $key ) => $s->entries()->find_by_key( $key );
$says    = static fn( array $answer ): string => (string) ( $answer['errors'][0]['message'] ?? '' );
$key     = 'smt-test-rename';
$propose = static fn( string $k, string $name, array $more = array() ) => $d->propose( $more + array( 'entry_key' => $k, 'canonical_name' => $name, 'domain' => 'general' ) );

$propose( $key, 'Quillbrook Regatta', array( 'aliases' => array( 'Quillbrook Boat Day' ) ) );
$propose( 'smt-test-rename-under', 'Quillbrook Canoe Race', array( 'parent_entry_key' => $key ) );
$propose( 'smt-test-rename-other', 'Quillbrook Bonfire', array( 'aliases' => array( 'Quillbrook Great Fire' ) ) );

// ---- A candidate, as a historian.
$as( 'smtest_historian' );
$r = $d->rename( $key, '  Quillbrook   Lake Regatta ' );
$check( 'a historian renames a candidate; spaces are tidied; the old name is kept as another name', $r['ok'] && 'Quillbrook Lake Regatta' === $entry( $key )->canonical_name && in_array( 'Quillbrook Regatta', $entry( $key )->aliases, true ) && in_array( 'Quillbrook Boat Day', $entry( $key )->aliases, true ) && true === $r['kept'], array( $r, $entry( $key ) ) );
$check( 'it stays a candidate, with its key and no subject', 'candidate' === $entry( $key )->status && 0 === $entry( $key )->term_id && false === get_term_by( 'slug', $key, 'sm_subject' ) );
global $wpdb;
$by = (int) $wpdb->get_var( $wpdb->prepare( "SELECT created_by FROM {$wpdb->prefix}smt_entry_terms WHERE entry_id = %d AND value = 'Quillbrook Regatta'", $entry( $key )->id ) );
$check( 'the kept name is written down with who added it', get_current_user_id() === $by, $by );

// ---- Refusals: each leaves the entry as it was.
$was = $entry( $key )->to_array();
$r   = $d->rename( $key, "  \t " );
$check( 'an empty name is refused', ! $r['ok'] && 'The entry needs a name.' === $says( $r ), $r );
$r   = $d->rename( $key, 'quillbrook BONFIRE' );
$check( 'a name another entry has is refused, in the known sentence', ! $r['ok'] && 'Nothing was changed: the dictionary already has an entry named "Quillbrook Bonfire" (key smt-test-rename-other). Use that entry.' === $says( $r ) && 'smt-test-rename-other' === $r['entry_key'], $r );
$r   = $d->rename( $key, 'Quillbrook Great Fire' );
$check( 'another name of another entry is refused too', ! $r['ok'] && 'Nothing was changed: "Quillbrook Great Fire" is already another name of the entry "Quillbrook Bonfire" (key smt-test-rename-other). Use that entry.' === $says( $r ), $r );
$r   = $d->rename( $key, 'Quillbrook Lake Regatta' );
$check( 'the name it has already is refused', ! $r['ok'] && 'The entry already has that name.' === $says( $r ), $r );
$r   = $d->rename( $key, str_repeat( 'a', 191 ) );
$check( 'a name of 191 characters is refused', ! $r['ok'] && false !== strpos( $says( $r ), '190 characters at most' ), $r );
$r   = $d->rename( 'smt-test-nobody', 'Quillbrook Nothing' );
$check( 'an entry that is not there is refused', ! $r['ok'], $r );
foreach ( array( '', 'smtest_subscriber' ) as $login ) {
	$as( $login );
	$r = $d->rename( $key, 'Quillbrook Not Allowed' );
	$check( 'refused to ' . ( $login ?: 'a visitor' ), ! $r['ok'] && 'not_allowed' === $r['errors'][0]['code'], $r );
}
$check( 'after every refusal the entry is as it was', $was === $entry( $key )->to_array() );

// ---- An approved entry with rules, a filed memory and a Discovery count.
$as( 'smtest_admin' );
$d->approve( $key );
$d->approve( 'smt-test-rename-under' );
$s->rule_service()->make_usual( $key );
$s->rule_service()->validate( $key . '/names' );
$memory = $fixture->filed_memory( 'the Quillbrook Lake Regatta of 1955', $key );
$term   = get_term_by( 'slug', $key, 'sm_subject' );
$under  = get_term_by( 'slug', 'smt-test-rename-under', 'sm_subject' );
$state  = static fn(): array => array(
	'term'      => (int) get_term_by( 'slug', $key, 'sm_subject' )->term_id,
	'links'     => wp_get_object_terms( $memory, 'sm_subject', array( 'fields' => 'ids' ) ),
	'discovery' => SmtTestFixture::discovery_count( $key ),
	'under'     => (int) get_term_by( 'slug', 'smt-test-rename-under', 'sm_subject' )->parent,
	'rules'     => array_map( static fn( $rule ): string => $rule->rule_key . ' ' . $rule->version . ' ' . $rule->status, array_values( array_filter( $s->rules()->current(), static fn( $rule ): bool => $key === $rule->entry_key ) ) ),
	'log'       => count( $s->log()->batches( 200 ) ),
);
$then   = $state();
$check( 'before: one memory is filed and Discovery counts one', $memory > 0 && 1 === $then['discovery'] && array( (int) $term->term_id ) === $then['links'] && (int) $term->term_id === $then['under'], $then );

$as( 'smtest_historian' );
$r = $d->rename( $key, 'Quillbrook Sailing & Rowing Regatta', false );
clean_term_cache( (int) $term->term_id, 'sm_subject' );
$new = get_term_by( 'slug', $key, 'sm_subject' );
$check( 'an approved entry is renamed, and its subject with it', $r['ok'] && 'Quillbrook Sailing & Rowing Regatta' === $entry( $key )->canonical_name && $new instanceof WP_Term && 'Quillbrook Sailing & Rowing Regatta' === html_entity_decode( $new->name ), array( $r, $new ) );
$check( 'with the tick taken off, the old name is not kept; the others are', false === $r['kept'] && ! in_array( 'Quillbrook Lake Regatta', $entry( $key )->aliases, true ) && in_array( 'Quillbrook Regatta', $entry( $key )->aliases, true ), $entry( $key )->aliases );
$check( 'the key, the slug, the filed memory, Discovery\'s count, the subject under it, the rules and the log stay', $then === $state() && 'approved' === $entry( $key )->status, array( $then, $state() ) );
$free = $propose( 'smt-test-rename-free', 'Quillbrook Lake Regatta' );
$check( 'the name that was not kept is free for another entry', $free['ok'], $free );

$r = $d->rename( $key, 'Quillbrook Regatta' );
$check( 'it can take one of its own other names; that name is then not also another name', $r['ok'] && ! in_array( 'Quillbrook Regatta', $entry( $key )->aliases, true ) && in_array( 'Quillbrook Sailing & Rowing Regatta', $entry( $key )->aliases, true ), $entry( $key )->aliases );
$r = $d->rename( $key, 'QUILLBROOK Regatta' );
$check( 'only the capitals changed: no second copy of the name is kept', $r['ok'] && false === $r['kept'] && ! in_array( 'quillbrook regatta', array_map( 'mb_strtolower', $entry( $key )->aliases ), true ), $entry( $key )->aliases );
$check( 'after all of that the filed memory and the count still stand', $then === $state(), $state() );

$as( 'smtest_admin' );
$d->deprecate( 'smt-test-rename-under' );
$r = $d->rename( 'smt-test-rename-under', 'Quillbrook Paddle Race' );
$check( 'a deprecated entry is not renamed', ! $r['ok'] && 'Quillbrook Canoe Race' === $entry( 'smt-test-rename-under' )->canonical_name, $r );

$fixture->remove();
$check( 'end: the names of the real entries are untouched', $real === $names() );
$check( 'end: the site is as it was found', SmtTestFixture::picture() === $before );
echo "\n$pass passed, $fail failed\n" . ( $fail ? "$fail CHECKS FAILED\n" : "ALL CHECKS PASSED\n" );
