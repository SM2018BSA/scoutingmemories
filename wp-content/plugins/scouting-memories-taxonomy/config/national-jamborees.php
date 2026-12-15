<?php
/**
 * The worked example: the National Jamborees of the Boy Scouts of America.
 *
 * Everything here is entered as a CANDIDATE entry, NOT VERIFIED, or as a DRAFT rule. A
 * historian checks each fact against a source before approving anything.
 *
 * Where the facts come from: the years, the days and the places are from the Wikipedia
 * page named in $smt_source below, as it stood at the revision named there, read on
 * 2 December 2026. That page is a starting point, not an authority.
 *
 * What is NOT from that page, and so is less sure:
 *   - the numbers ("First", "4th", …) are a plain count of the jamborees that were held;
 *     the page does not number them. They are not kept as names of an entry: the rule
 *     <entry>/names looks for them with a pattern, so that "the lodge's first National
 *     Jamboree" (the lodge's first, not the first) is not taken for the 1937 jamboree;
 *   - 1973: the page gives two sets of days and names only Moraine State Park; that the
 *     other site was Farragut State Park, Idaho, is from general knowledge, not the page;
 *   - 2026: the page gives the days and no place;
 *   - 1985 to 2010 and 2017 to 2023: the place is from the page's introduction, not from
 *     each jamboree's own row.
 *
 * @package ScoutingMemories\Taxonomy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smt_source = 'https://en.wikipedia.org/w/index.php?title=National_Scout_jamboree_(Scouting_America)&oldid=1369794980';

/*
 * year => array( first day, last day, number in the count of jamborees held (0: never held),
 *                place words that support a match, words that rule a match out ).
 */
$smt_jamborees = array(
	1935 => array( '1935-08-21', '1935-08-30', 0, array( 'Washington' ), array() ),
	1937 => array( '1937-06-30', '1937-07-09', 1, array( 'Washington', 'National Mall' ), array( 'Vogelenzang', 'Netherlands', 'Holland' ) ),
	1950 => array( '1950-06-27', '1950-07-06', 2, array( 'Valley Forge' ), array() ),
	1953 => array( '1953-07-17', '1953-07-23', 3, array( 'Irvine Ranch', 'California' ), array() ),
	1957 => array( '1957-07-12', '1957-07-18', 4, array( 'Valley Forge' ), array( 'Jubilee Jamboree', 'Sutton Coldfield', 'England' ) ),
	1960 => array( '1960-07-22', '1960-07-28', 5, array( 'Colorado Springs' ), array() ),
	1964 => array( '1964-07-17', '1964-07-23', 6, array( 'Valley Forge' ), array() ),
	1969 => array( '1969-07-16', '1969-07-22', 7, array( 'Farragut State Park', 'Idaho' ), array() ),
	1973 => array( '1973-08-01', '1973-08-09', 8, array( 'Moraine State Park', 'Farragut State Park' ), array() ),
	1977 => array( '1977-08-03', '1977-08-09', 9, array( 'Moraine State Park' ), array() ),
	1981 => array( '1981-07-29', '1981-08-04', 10, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	1985 => array( '1985-07-24', '1985-07-30', 11, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	1989 => array( '1989-08-03', '1989-08-09', 12, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	1993 => array( '1993-08-04', '1993-08-10', 13, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	1997 => array( '1997-07-28', '1997-08-06', 14, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	2001 => array( '2001-07-23', '2001-08-01', 15, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	2005 => array( '2005-07-25', '2005-08-03', 16, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	2010 => array( '2010-07-26', '2010-08-04', 17, array( 'Fort A.P. Hill', 'Fort AP Hill' ), array() ),
	2013 => array( '2013-07-15', '2013-07-24', 18, array( 'Summit Bechtel Reserve', 'Bechtel Summit' ), array() ),
	2017 => array( '2017-07-19', '2017-07-28', 19, array( 'Summit Bechtel Reserve', 'Bechtel Summit' ), array() ),
	2021 => array( '2021-07-21', '2021-07-30', 0, array(), array() ),
	2023 => array( '2023-07-19', '2023-07-28', 20, array( 'Summit Bechtel Reserve', 'Bechtel Summit' ), array() ),
	2026 => array( '2026-07-22', '2026-07-31', 21, array(), array() ),
);

$smt_number_words = array( 1 => 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth', 'eleventh', 'twelfth', 'thirteenth', 'fourteenth', 'fifteenth', 'sixteenth', 'seventeenth', 'eighteenth', 'nineteenth', 'twentieth', 'twenty[-\\s]first' );
$smt_number_ends  = static fn( int $n ): string => $n . ( 1 === $n % 10 && 11 !== $n ? 'st' : ( 2 === $n % 10 && 12 !== $n ? 'nd' : ( 3 === $n % 10 && 13 !== $n ? 'rd' : 'th' ) ) );

/*
 * The numbered name of a jamboree ("the Sixth National Jamboree", "6th National Jamboree"), as
 * two patterns for the rule <entry>/names.
 *
 * The first pattern does not match when the words belong to somebody: "the lodge's first
 * National Jamboree", "its second National Jamboree", "our first National Jamboree" speak of
 * that lodge's or troop's own first or second, not of the jamboree with that number. The
 * second pattern takes back the owners that do mean the jamboree itself: "the BSA's first
 * National Jamboree", "America's first National Jamboree".
 */
$smt_numbered = static function ( int $n ) use ( $smt_number_words, $smt_number_ends ): array {
	$apostrophe = "['\u{2019}\u{2018}`]";
	$number     = '(?:' . $smt_number_words[ $n ] . '|' . $smt_number_ends( $n ) . ')';
	$name       = $number . '\\s+national\\s+(?:scout\\s+)?jamboree\\b';
	$not_owned  = '(?<!' . $apostrophe . 's\\s)(?<!s' . $apostrophe . '\\s)';
	foreach ( array( 'its', 'our', 'their', 'his', 'her', 'my', 'your' ) as $owner ) {
		$not_owned .= '(?<!\\b' . $owner . '\\s)';
	}
	// "first" also ends "twenty-first".
	$not_owned .= $n < 10 ? '(?<!twenty-)(?<!twenty\\s)' : '';
	$national   = '\\b(?:BSA|B\\.S\\.A\\.|Boy\\s+Scouts\\s+of\\s+America|America|Scouting|nation|country|movement)' . $apostrophe . 's\\s+';

	return array( $not_owned . '\\b' . $name, $national . $name );
};

/* A jamboree of another country or a World Jamboree is not a National Jamboree of the BSA. */
$smt_not_ours = array( 'World Jamboree', 'World Scout Jamboree', 'Pakistan', 'Canadian Jamboree', 'Philippine' );

$smt_entries = array(
	array(
		'entry_key'       => 'national-jamborees',
		'domain'          => 'national-jamborees',
		'canonical_name'  => 'National Jamborees',
		'aliases'         => array( 'National Jamboree', 'National Scout Jamboree', 'National Scout Jamborees' ),
		'exclusion_terms' => $smt_not_ours,
		'date_start'      => '1937',
		'source_refs'     => array( $smt_source ),
	),
);
$smt_rules   = array(
	array(
		'rule_key'   => 'national-jamborees/mentions',
		'entry_key'  => 'national-jamborees',
		'conditions' => array(
			'any' => array(
				array(
					'type'  => 'alias_of_entry',
					'field' => 'any',
					'value' => array(),
				),
			),
		),
		'review'     => 'always',
	),
	// A PDF is sometimes read wrongly ("National Jamborce"). One wrong letter is allowed; what
	// this finds always goes to a historian, and it starts lower than an exact name.
	array(
		'rule_key'   => 'national-jamborees/near-spelling',
		'entry_key'  => 'national-jamborees',
		'conditions' => array(
			'any' => array(
				array(
					'type'      => 'fuzzy',
					'field'     => 'any',
					'value'     => array( 'National Jamboree', 'National Scout Jamboree' ),
					'max_edits' => 1,
				),
			),
		),
		'scoring'    => array( 'base' => 30 ),
		'review'     => 'always',
	),
);

foreach ( $smt_jamborees as $smt_year => list( $smt_first, $smt_last, $smt_number, $smt_places, $smt_out ) ) {
	$smt_key     = 'national-jamboree-' . $smt_year;
	$smt_names   = array( "National Jamboree {$smt_year}", "{$smt_year} National Scout Jamboree", "National Scout Jamboree {$smt_year}", "{$smt_year} Jamboree", "Jamboree {$smt_year}" );
	$smt_sources = array( $smt_source );
	if ( $smt_number ) {
		$smt_sources[] = 'Note: by a count of the jamborees held this is the ' . $smt_number_ends( $smt_number ) . '; the source does not number them. The rule ' . $smt_key . '/names looks for that numbered name.';
	} else {
		$smt_sources[] = 'Note: the source lists this jamboree as cancelled. It was planned and never held.';
	}
	if ( 1973 === $smt_year ) {
		$smt_sources[] = 'Note: the source gives two sets of days (1 to 7 and 3 to 9 August) and names only Moraine State Park. That the other site was Farragut State Park is not from the source.';
	}
	if ( 2026 === $smt_year ) {
		$smt_sources[] = 'Note: the source gives the days and no place.';
	}

	$smt_entries[] = array(
		'entry_key'        => $smt_key,
		'domain'           => 'national-jamborees',
		'canonical_name'   => "{$smt_year} National Jamboree",
		'parent_entry_key' => 'national-jamborees',
		'aliases'          => $smt_names,
		'supporting_terms' => $smt_places,
		'exclusion_terms'  => array_merge( $smt_not_ours, $smt_out ),
		'date_start'       => $smt_first,
		'date_end'         => $smt_last,
		'source_refs'      => $smt_sources,
	);

	// The jamboree is named outright: by one of its names, or by its number.
	$smt_named = array(
		array(
			'type'  => 'alias_of_entry',
			'field' => 'any',
			'value' => array(),
		),
	);
	if ( $smt_number ) {
		$smt_named[] = array(
			'type'  => 'regex',
			'field' => 'any',
			'value' => $smt_numbered( $smt_number ),
		);
	}
	$smt_rules[] = array(
		'rule_key'   => $smt_key . '/names',
		'entry_key'  => $smt_key,
		'conditions' => array( 'any' => $smt_named ),
		'review'     => 'always',
	);
	// The same names with one wrong letter, as a PDF may be read ("1957 National Jamborce").
	// The year must be right. What this finds always goes to a historian.
	$smt_rules[] = array(
		'rule_key'   => $smt_key . '/near-spelling',
		'entry_key'  => $smt_key,
		'conditions' => array(
			'any' => array(
				array(
					'type'      => 'fuzzy',
					'field'     => 'any',
					'value'     => array_merge( array( "{$smt_year} National Jamboree" ), $smt_names ),
					'max_edits' => 1,
				),
			),
		),
		'scoring'    => array( 'base' => 30 ),
		'review'     => 'always',
	);
	// The year stands close to the word "Jamboree" without the two being one phrase. Weaker, so it starts lower.
	$smt_rules[] = array(
		'rule_key'   => $smt_key . '/year-near-jamboree',
		'entry_key'  => $smt_key,
		'conditions' => array(
			'any' => array(
				array(
					'type'     => 'near',
					'field'    => 'any',
					'value'    => array( 'Jamboree' ),
					'with'     => array( (string) $smt_year ),
					'distance' => 8,
				),
			),
		),
		'scoring'    => array( 'base' => 30 ),
		'review'     => 'always',
	);
	// "National Jamboree" is named without a year, and the memory itself is dated to this jamboree's year.
	$smt_rules[] = array(
		'rule_key'   => $smt_key . '/name-and-date',
		'entry_key'  => $smt_key,
		'conditions' => array(
			'all' => array(
				array(
					'type'  => 'alias_of_entry',
					'field' => 'any',
					'value' => array( 'national-jamborees' ),
				),
				array(
					'type' => 'year_between',
					'from' => $smt_year,
					'to'   => $smt_year,
				),
			),
		),
		'review'     => 'always',
	);
}

return array(
	'entries' => $smt_entries,
	'rules'   => $smt_rules,
);
