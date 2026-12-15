<?php
/**
 * The corrections of 2026-12-14 to the words and rules of four topical subjects, done once with
 * the plugin's own services as the administrator test login: section and area numbers however
 * they are written, units by their number, the national conference with words between, and
 * "Campree". Each line says what was answered. Run again, it changes nothing.
 *
 *   ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/browser/corrective-numbers.php
 */

$s   = \ScoutingMemories\Taxonomy\Plugin::services();
$say = static function ( string $what, array $answer ): void {
	echo $what, ': ', $answer['ok'] ? 'done' : \ScoutingMemories\Taxonomy\Application\Answer::first_message( $answer ), "\n";
};

foreach ( array(
	array( 'troop-and-unit-memories', 'alias', 'Cub Scout Pack' ),
	array( 'troop-and-unit-memories', 'alias', 'Venture Crew' ),
	array( 'national-conferences', 'alias', 'National Order of the Arrow Conference' ),
	array( 'camporees-and-local-events', 'ocr_variant', 'Campree' ),
) as $word ) {
	$say( $word[0] . ', ' . $word[1] . ' "' . $word[2] . '"', $s->dictionary()->add_word( ...$word ) );
}

$title_or_subject = static fn( string $type, array $patterns ): array => array_map(
	static fn( string $field ): array => array( 'type' => $type, 'field' => $field, 'value' => $patterns ),
	array( 'title', 'subject' )
);
$number = '\s+(?:No\.?\s*|#\s*)?(?!(?:18|19|20)\d\d\b)\d{1,4}\b';
$rules  = array(
	// Written out with the word before it, a section, area or region is sure enough anywhere. The
	// Roman numbers and letters must be capitals: "area in" is not Area I-N. A number standing
	// alone (IIG, II-B, NE-6) is looked for only in the title and the Subject field.
	'sections-and-regions/numbered'    => array(
		'any'  => array_merge(
			array(
				array(
					'type'  => 'regex',
					'field' => 'any',
					'value' => array(
						'\bRegion\s+(?:\d{1,2}|(?-i:[IVX]{1,4})|One|Two|Three|Four|Five|Six|Seven|Eight|Nine|Ten|Eleven|Twelve)\b',
						'\bSection\s+(?-i:[A-Z]{1,2}-?\d{1,2}[A-Z]?|[IVX]{1,4}-?[A-Z]|\d{1,2}-?[A-Z])\b',
						'\bArea\s+(?-i:[IVX]{1,4}-?[A-Z]|\d{1,2}-?[A-Z])\b',
						'(?-i:\b(?:NE|SR|C|W|E|G)-\d{1,2}[A-Z]\b)',
					),
				),
			),
			$title_or_subject(
				'regex',
				array(
					'(?-i:\b(?:(?:II|III|IV|VII|VIII|IX|XII)-?|(?:I|V|VI|X|XI)-)[A-H]\b)',
					'(?-i:\b(?:NE|SE|NC|SC|SR|NW|SW)-\d[A-Z]?\b)',
					'\bAreas?\s+\d{1,2}\s*(?:&|and|,)\s*\d{1,2}\b',
					'\b(?:Section|Area)\s+(?-i:[IVX]{1,4}|\d{1,2})\s+(?:Conclave|Conference|Fellowship)\b',
				)
			)
		),
		'none' => array(),
	),
	// "Post 113" in a text is as often the American Legion's; in a title it is a unit, unless the
	// title or the Subject field names another body's post. A year is not a unit's number.
	'troop-and-unit-memories/numbered' => array(
		'any'  => $title_or_subject(
			'regex',
			array(
				'(?<!Trading )(?<!Legion )(?<!VFW )(?<!V\.F\.W\. )(?<!Wars )(?<!Army )(?<!Command )\bPosts?' . $number,
				'\b(?:Packs?|Crews?|Dens?|Scout Ships?|Explorer Ships?)' . $number,
			)
		),
		'none' => $title_or_subject( 'phrase', array( 'American Legion', 'VFW', 'V.F.W.', 'Veterans of Foreign Wars', 'Trading Post', 'Army Post', 'Post Office' ) ),
	),
	// "National Order of the Arrow Conference": up to six words between.
	'national-conferences/words-between' => array(
		'any'  => $title_or_subject( 'regex', array( '\bNational\s+(?:[\w.\'&-]+\s+){1,6}Conferences?\b' ) ),
		'none' => array(),
	),
);
foreach ( $rules as $rule_key => $conditions ) {
	$wanted = array( 'all' => array() ) + $conditions;
	$known  = $s->rules()->find_current( $rule_key );
	if ( $known && $known->conditions['any'] === $wanted['any'] && $known->conditions['none'] === $wanted['none'] ) {
		echo $rule_key, ": already so\n";
		continue;
	}
	$entry_key = strstr( $rule_key, '/', true );
	$data      = get_object_vars( $known ?? $s->rules()->find_current( $entry_key . '/names' ) );
	unset( $data['id'], $data['version'], $data['status'] );
	$data['rule_key']   = $rule_key;
	$data['conditions'] = $wanted;
	$say( $rule_key . ', saved', $s->rule_service()->save( $data ) );
	$say( $rule_key . ', validated', $s->rule_service()->validate( $rule_key ) );
}
