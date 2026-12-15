<?php
/**
 * A candidate proposed by mistake can be removed, and only such a one. Works with entries of
 * its own (keys beginning smt-test-) and leaves the site as it found it.
 *
 * ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/remove-candidate.php
 */
require_once __DIR__ . '/fixture.php';
$fixture = new SmtTestFixture();
if ( ! SmtTestFixture::may_run( 'remove-candidate.php' ) ) { return; }
$fixture->sweep();
$before = SmtTestFixture::picture();
$s = \ScoutingMemories\Taxonomy\Plugin::services();
$d = $s->dictionary();
$pass = 0; $fail = 0;
$check = static function ( string $what, bool $ok, $shown = null ) use ( &$pass, &$fail ): void {
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
};
$new = static fn( string $key, string $name, string $under = '' ) => $d->propose( array( 'entry_key' => $key, 'canonical_name' => $name, 'domain' => 'general', 'parent_entry_key' => $under, 'aliases' => array( $name . ' Days' ) ) );

$a = $new( 'smt-test-remove', 'Quillbrook Mistake' );
$check( 'an entry is proposed', ! empty( $a['ok'] ), $a );
$again = $new( 'smt-test-remove-two', 'Quillbrook Mistake' );
$check( 'while it is there, its name is refused to another entry', empty( $again['ok'] ) && 'conflict' === ( $again['errors'][0]['code'] ?? '' ), $again );

$child = $new( 'smt-test-remove-child', 'Quillbrook Under', 'smt-test-remove' );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'refused while another entry sits under it', empty( $r['ok'] ), $r );
$r = $d->remove_candidate( 'smt-test-remove-child' );
$check( 'the entry under it is removed', ! empty( $r['ok'] ), $r );

$s->rule_service()->make_usual( 'smt-test-remove' );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'refused while it has a rule', empty( $r['ok'] ), $r );
$entry = $s->entries()->find_by_key( 'smt-test-remove' );
$s->rules()->delete_for_entry( $entry->id );

$d->approve( 'smt-test-remove' );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'refused for an approved entry', empty( $r['ok'] ), $r );
$d->return_to_candidate( 'smt-test-remove' );

wp_set_current_user( 0 );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'refused to a visitor', empty( $r['ok'] ), $r );
wp_set_current_user( get_user_by( 'login', 'smtest_historian' )->ID );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'a historian removes the candidate', ! empty( $r['ok'] ) && null === $s->entries()->find_by_key( 'smt-test-remove' ), $r );
$r = $d->remove_candidate( 'smt-test-remove' );
$check( 'a second time: not found', empty( $r['ok'] ), $r );
wp_set_current_user( get_user_by( 'login', 'smtest_admin' )->ID );
$again = $new( 'smt-test-remove-two', 'Quillbrook Mistake' );
$check( 'its name is free again: a new proposal with it is accepted', ! empty( $again['ok'] ), $again );

// A name or word is taken off an entry.
$new( 'smt-test-words', 'Quillbrook Words' );
$d->add_word( 'smt-test-words', 'alias', 'Quillbrook Lexicon' );
$r = $d->remove_word( 'smt-test-words', 'alias', 'Quillbrook Lexicon' );
$check( 'a name is taken off an entry', ! empty( $r['ok'] ) && ! in_array( 'Quillbrook Lexicon', $s->entries()->find_by_key( 'smt-test-words' )->aliases, true ), $r );
$r = $d->remove_word( 'smt-test-words', 'alias', 'Quillbrook Lexicon' );
$check( 'a second time: no such word', empty( $r['ok'] ), $r );
$free = $new( 'smt-test-words-two', 'Quillbrook Lexicon' );
$check( 'the name taken off is free for another entry', ! empty( $free['ok'] ), $free );
wp_set_current_user( 0 );
$r = $d->remove_word( 'smt-test-words', 'alias', 'Quillbrook Words Days' );
$check( 'refused to a visitor', empty( $r['ok'] ), $r );
wp_set_current_user( get_user_by( 'login', 'smtest_admin' )->ID );

$fixture->remove();
$check( 'end: the site is as it was found', SmtTestFixture::picture() === $before );
echo "\n$pass passed, $fail failed\n" . ( $fail ? "$fail CHECKS FAILED\n" : "ALL CHECKS PASSED\n" );
