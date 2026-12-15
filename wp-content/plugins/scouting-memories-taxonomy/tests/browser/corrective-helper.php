<?php
/**
 * The corrections of 2026-12-13 to the words and rules of three topical subjects, done once with
 * the plugin's own services as the administrator test login. Each line says what was answered.
 *
 *   ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/browser/corrective-helper.php
 */

$s   = \ScoutingMemories\Taxonomy\Plugin::services();
$say = static function ( string $what, array $answer ): void {
	echo $what, ': ', $answer['ok'] ? 'done' : \ScoutingMemories\Taxonomy\Application\Answer::first_message( $answer ), "\n";
};

// Camp Traditions: an Order of the Arrow ceremony held at a camp is not a camp tradition.
foreach ( array( 'Order of the Arrow', 'Brotherhood', 'Ordeal' ) as $word ) {
	$say( 'Camp Traditions, ruling-out word "' . $word . '"', $s->dictionary()->add_word( 'camp-traditions', 'exclusion', $word ) );
}

// Troop and Unit Memories: "troop sites" at an event are places, not a troop.
$say( 'Troop and Unit Memories, ruling-out word "Troop Sites"', $s->dictionary()->add_word( 'troop-and-unit-memories', 'exclusion', 'Troop Sites' ) );

// Camp Publications: "Camp Guide" is also what a member of a camp's staff is called.
$say( 'Camp Publications, other name "Camp Guide" taken away', $s->dictionary()->remove_word( 'camp-publications', 'alias', 'Camp Guide' ) );
$rule = $s->rules()->find_current( 'camp-publications/near-spelling' );
if ( $rule && false !== strpos( (string) wp_json_encode( $rule->conditions ), 'Camp Guide' ) ) {
	$data = get_object_vars( $rule );
	unset( $data['id'], $data['version'], $data['status'] );
	foreach ( $data['conditions']['any'] as &$condition ) {
		if ( 'fuzzy' === $condition['type'] ) {
			$condition['value'] = array_values( array_diff( $condition['value'], array( 'Camp Guide' ) ) );
		}
	}
	unset( $condition );
	$say( 'camp-publications/near-spelling, saved without "Camp Guide"', $s->rule_service()->save( $data ) );
	$say( 'camp-publications/near-spelling, validated', $s->rule_service()->validate( 'camp-publications/near-spelling' ) );
}

// Camp Traditions, the rule "ceremony-at-a-camp": "Rites & ceremonies" in the Subject field of an
// Order of the Arrow paper is a library heading, not a camp tradition. The rule now stands back
// when the title names the Order of the Arrow or one of its ceremonies.
$rule = $s->rules()->find_current( 'camp-traditions/ceremony-at-a-camp' );
$none = array(
	'type'  => 'phrase',
	'field' => 'title',
	'value' => array( 'Order of the Arrow', 'Brotherhood', 'Ordeal', 'Pre-Ordeal', 'Vigil' ),
);
if ( $rule && ! in_array( $none, $rule->conditions['none'], true ) ) {
	$data = get_object_vars( $rule );
	unset( $data['id'], $data['version'], $data['status'] );
	$data['conditions']['none'][] = $none;
	$say( 'camp-traditions/ceremony-at-a-camp, saved with the titles it stands back from', $s->rule_service()->save( $data ) );
	$say( 'camp-traditions/ceremony-at-a-camp, validated', $s->rule_service()->validate( 'camp-traditions/ceremony-at-a-camp' ) );
}
