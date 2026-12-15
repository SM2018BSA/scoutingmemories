<?php
/**
 * Check on the test website: every entry and rule now in the dictionary passes the validators
 * (so none is too long to keep), and the longest value in each of the plugin's tables.
 *
 * It only reads.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/check-stored-lengths.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\EntryValidator;
use ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator;
use ScoutingMemories\Taxonomy\Plugin;

global $wpdb;
$s   = Plugin::services();
$bad = 0;
foreach ( $s->entries()->find_all() as $entry ) {
	foreach ( EntryValidator::errors( $entry, array_keys( Config::domains() ) ) as $error ) {
		echo "FAIL  entry {$entry->entry_key}: {$error}\n";
		++$bad;
	}
}
foreach ( $s->rules()->current() as $rule ) {
	foreach ( RuleValidator::errors( $rule ) as $error ) {
		echo "FAIL  rule {$rule->rule_key}: {$error}\n";
		++$bad;
	}
}
$longest = array(
	'entries'        => 'GREATEST(CHAR_LENGTH(places), CHAR_LENGTH(source_refs))',
	'rules'          => 'CHAR_LENGTH(definition)',
	'jobs'           => 'CHAR_LENGTH(scope) + CHAR_LENGTH(COALESCE(failed_posts, \'\'))',
	'results'        => 'CHAR_LENGTH(evidence)',
);
foreach ( $longest as $table => $what ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed names from the list above.
	$most = (int) $wpdb->get_var( "SELECT MAX({$what}) FROM {$wpdb->prefix}smt_{$table}" );
	echo ( $most < 12000 ? 'PASS  ' : 'FAIL  ' ) . "longest stored value in wp_smt_{$table}: {$most} characters\n";
	$bad += $most < 12000 ? 0 : 1;
}
echo $bad ? "\n{$bad} CHECKS FAILED\n" : "\nALL CHECKS PASSED\n";
