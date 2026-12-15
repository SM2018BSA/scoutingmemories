<?php
/**
 * Brings the National Jamborees example on the test website in step with
 * config/national-jamborees.php, for entries and rules that were entered from an older
 * version of that file.
 *
 * It changes only this plugin's own tables, and only what is still untouched by a historian:
 *   - an example entry that is still a CANDIDATE and UNVERIFIED loses the two numbered names
 *     ("Sixth National Jamboree", "6th National Jamboree"), which the rule <entry>/names now
 *     looks for with a pattern, and gets the example's current notes under Sources. Names a
 *     person added stay;
 *   - an example rule that is still a DRAFT and differs is saved as a new draft version;
 *   - an example rule that is missing is added as a draft.
 * Nothing is approved, verified or validated.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/update-example.php
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Plugin;

$s       = Plugin::services();
$example = Config::national_jamborees();
$counts  = array(
	'entries changed'  => 0,
	'entries left'     => 0,
	'rules re-saved'   => 0,
	'rules added'      => 0,
	'rules left'       => 0,
	'problems'         => 0,
);

$numbered = '/^(?:first|second|third|fourth|fifth|sixth|seventh|eighth|ninth|tenth|eleventh|twelfth|thirteenth|fourteenth|fifteenth|sixteenth|seventeenth|eighteenth|nineteenth|twentieth|twenty-first|\d+(?:st|nd|rd|th)) National Jamboree$/i';

foreach ( $example['entries'] as $wanted ) {
	$now = $s->entries()->find_by_key( $wanted['entry_key'] );
	if ( ! $now || Entry::CANDIDATE !== $now->status || Entry::UNVERIFIED !== $now->verification_status ) {
		++$counts['entries left'];
		continue;
	}
	$names = array_values( array_filter( $now->aliases, static fn( string $name ): bool => in_array( $name, (array) ( $wanted['aliases'] ?? array() ), true ) || ! preg_match( $numbered, $name ) ) );
	if ( $names === $now->aliases && $now->source_refs === (array) $wanted['source_refs'] ) {
		++$counts['entries left'];
		continue;
	}
	$answer = $s->dictionary()->correct(
		$wanted['entry_key'],
		array(
			'aliases'     => $names,
			'source_refs' => (array) $wanted['source_refs'],
		)
	);
	++$counts[ $answer['ok'] ? 'entries changed' : 'problems' ];
	if ( ! $answer['ok'] ) {
		echo 'PROBLEM ' . $wanted['entry_key'] . ': ' . wp_json_encode( $answer['errors'] ) . "\n";
	}
}

foreach ( $example['rules'] as $wanted ) {
	$now = $s->rules()->find_current( $wanted['rule_key'] );
	$new = Rule::from_array( $wanted, Config::default_scoring() );
	if ( ! $now ) {
		$answer = $s->rule_service()->propose( $wanted );
		++$counts[ $answer['ok'] ? 'rules added' : 'problems' ];
	} elseif ( Rule::DRAFT === $now->status && ( $now->conditions !== $new->conditions || $now->scoring !== $new->scoring || $now->review !== $new->review ) ) {
		$answer = $s->rule_service()->save( $wanted );
		++$counts[ $answer['ok'] ? 'rules re-saved' : 'problems' ];
	} else {
		$answer = array( 'ok' => true );
		++$counts['rules left'];
	}
	if ( ! $answer['ok'] ) {
		echo 'PROBLEM ' . $wanted['rule_key'] . ': ' . wp_json_encode( $answer['errors'] ) . "\n";
	}
}

foreach ( $counts as $what => $number ) {
	echo "{$what}: {$number}\n";
}
