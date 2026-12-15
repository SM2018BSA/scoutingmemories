<?php
/**
 * The collections and sub-collections to examine for the Recommended hierarchy.
 *
 * These are the main cards the owner named and every collection he named under them. The
 * scan examines each one against what the archive holds. It recommends a line only when
 * the public memories support it; the others are shown under "Not enough yet" (with their
 * number) or under "Data that is missing". Nothing here is a fact about the archive: it is
 * the list of questions to ask of it. A historian adds more on the screen.
 *
 * Every line has:
 *   key       its fixed short name (lower-case letters, digits and hyphens)
 *   title     the name a person reads
 *   examine   how it is examined:
 *     'card'          a card that leads to the collections under it. With 'source' it also has memories of its own.
 *     'names'         the councils, camps or lodges that have public memories ('entity_type').
 *     'grouping'      those names in groups ('entity_type', 'group_by': 'state' or 'period').
 *     'terms'         memories that meet conditions on terms they already carry ('conditions'). Needs no new tagging.
 *     'phrases'       a subject named by words ('phrases'). A memory counts when a phrase is in its title or its
 *                     Subject field. Needs an approved subject and a rule. Optional:
 *                       'with'      the memory must name one of these words there too ("newsletter" with "camp")
 *                       'exclude'   words there that rule a memory out
 *                       'patterns'  names written with a number, which no list of words can hold ("Area IIG"):
 *                                   words for a person => a regular expression
 *                     Only words that can mean nothing else are listed. "Section", "unit" and "pack" alone are not:
 *                     the titles they were met in are about other things ("Pioneering Section", "Carry Their Packs").
 *     'series'        an approved subject and the approved subjects under it ('entry_key').
 *     'registry_fact' something only a record of the name could say ('entity_type', 'group_by': the method the
 *                     Discovery plugin would have to list; 'missing': the sentence shown while it does not).
 *   inherit   false when the line does not keep to the memories of the line above it (default true)
 *   children  the lines under it
 *
 * Phrases are written as the scan keeps them: lower case, no punctuation, one space
 * between words. A condition is array( taxonomy, slug, has ); the slug '*' means any term.
 *
 * @package ScoutingMemories\Analysis
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sma_no_status  = 'Too few of the %ss that have memories say in the index whether they are active.';
$sma_has_status = 'The index of names records for each %s whether it is active today.';
$sma_has_years  = 'The index of names records a start year and an end year for each %s.';
// The phrases of the one subject "Awards and Recognition", used by the council line and the lodge line.
$sma_awards     = array( 'award', 'awards', 'recognition', 'silver beaver', 'recognition dinner', 'founders award', 'founder s award', 'distinguished service award' ); // Not "vigil": the Vigil is an honour of its own and a common word in lodge names.
$sma_no_mergers = 'The site does not record which %s merged, or when.';

return array(

	array(
		'key'      => 'council-district-troop',
		'title'    => 'Council, District and Troop Memories',
		'examine'  => 'card',
		'children' => array(
			array(
				'key'         => 'council-memories',
				'title'       => 'Council Memories',
				'examine'     => 'names',
				'entity_type' => 'council',
				'children'    => array(
					array(
						'key'         => 'councils-by-state',
						'title'       => 'Councils by State',
						'examine'     => 'grouping',
						'entity_type' => 'council',
						'group_by'    => 'state',
					),
					array(
						'key'         => 'councils-by-period',
						'title'       => 'Councils by Historical Period',
						'examine'     => 'registry_fact',
						'entity_type' => 'council',
						'group_by'    => 'period',
						'held'        => sprintf( $sma_has_years, 'council' ),
						'missing'     => 'Too few councils that have memories carry a start year or an end year in the index.',
					),
					array(
						'key'         => 'active-former-councils',
						'title'       => 'Active and Former Councils',
						'examine'     => 'registry_fact',
						'entity_type' => 'council',
						'group_by'    => 'active_status',
						'held'        => sprintf( $sma_has_status, 'council' ),
						'missing'     => sprintf( $sma_no_status, 'council' ),
					),
					array(
						'key'     => 'council-mergers',
						'title'   => 'Council Mergers',
						'examine' => 'phrases',
						'phrases' => array( 'merge', 'merger', 'mergers', 'merged', 'consolidation', 'consolidated' ),
						'with'    => array( 'council', 'councils' ), // Without it, a merger of lodges was counted here.
						'missing' => sprintf( $sma_no_mergers, 'councils' ),
					),
					array(
						'key'     => 'council-awards',
						'title'   => 'Council Awards and Recognition',
						'examine' => 'phrases',
						// One subject for all awards; this line lists it where a council is named.
						'entry_key'  => 'awards-and-recognition',
						'entry_name' => 'Awards and Recognition',
						'domain'     => 'awards',
						'phrases'    => $sma_awards,
						'conditions' => array(
							array( 'council', '*', true ),
						),
					),
				),
			),
			array(
				'key'     => 'district-memories',
				'title'   => 'District Memories',
				'examine' => 'phrases',
				'phrases' => array( 'district', 'districts' ),
				'missing' => 'The site has no list of districts.',
			),
			array(
				'key'     => 'troop-unit-memories',
				'title'   => 'Troop and Unit Memories',
				'examine' => 'phrases',
				'phrases' => array( 'troop', 'troops', 'explorer post', 'explorer posts', 'cub pack', 'cub packs', 'sea scout ship', 'venturing crew', 'venture crew' ),
				'exclude' => array( 'troop sites' ), // A poster about activities at a jamboree or camp, not about a troop.
				'patterns' => array(
					'a pack, post, crew, ship or den with its number' => '\\b(?:pack|post|crew|ship|den)\\s+#?\\d{1,4}\\b',
				),
				'missing' => 'The site has no list of troops, packs or other units.',
			),
			array(
				'key'     => 'camporees-local-events',
				'title'   => 'Camporees and Local Events',
				'examine' => 'phrases',
				'phrases' => array( 'camporee', 'camporees', 'campree', 'klondike derby', 'scout show', 'scout circus', 'scout o rama', 'jamborette', 'field day', 'rally' ),
			),
		),
	),

	array(
		'key'      => 'order-of-the-arrow',
		'title'    => 'Order of the Arrow',
		'examine'  => 'card',
		'children' => array(
			array(
				'key'         => 'lodge-memories',
				'title'       => 'Lodge Memories',
				'examine'     => 'names',
				'entity_type' => 'lodge',
			),
			array(
				'key'        => 'lodge-histories-mergers',
				'title'      => 'Lodge Histories and Mergers',
				'examine'    => 'phrases',
				'phrases'    => array( 'lodge history', 'history of the lodge', 'lodge histories', 'lodge merger', 'merge', 'merger', 'mergers', 'merged' ),
				'with'       => array( 'lodge', 'lodges' ), // Without it, a merger of councils was counted here.
				'patterns'   => array(
					'the history of a lodge by its name' => '\\bhistory\\s+of\\s+(?:\\S+\\s+){1,6}lodge\\b|\\blodge\\s+(?:#?\\d+\\s+)?history\\b',
				),
				'conditions' => array(
					array( 'lodge', '*', true ),
				),
				'missing'    => sprintf( $sma_no_mergers, 'lodges' ),
			),
			array(
				'key'        => 'chapters',
				'title'      => 'Chapters',
				'examine'    => 'phrases',
				'phrases'    => array( 'chapter', 'chapters' ),
				'conditions' => array(
					array( 'lodge', '*', true ),
				),
				'missing'    => 'The site has no list of chapters.',
			),
			array(
				'key'        => 'sections-regions',
				'title'      => 'Sections and Regions',
				'examine'    => 'phrases',
				'phrases'    => array( 'section chief', 'section chiefs', 'section officers', 'section conclave' ),
				'patterns'   => array(
					'a section or an area with its number' => '\\b(?:section|area)\\s+(?:(?:\\d{1,2}|[ivx]{1,4})(?:-?[a-z])?|[a-z]{1,2}-?\\d{1,2}[a-z]?)\\b',
					'a region with its number'             => '\\bregion\\s+(?:\\d{1,2}|[ivx]{1,4}|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve)\\b',
					'the number of a section alone'        => '\\b(?:(?:ne|se|nc|sc|sr|w|c|e|g)-\\d{1,2}[a-z]|ne-\\d{1,2}|i{2,3}-?[a-h])\\b',
				),
				'conditions' => array(
					array( 'lodge', '*', true ),
				),
				'missing'    => 'The site has no list of Order of the Arrow sections or regions.',
			),
			array(
				'key'     => 'conclaves',
				'title'   => 'Conclaves',
				'examine' => 'phrases',
				'phrases' => array( 'conclave', 'conclaves', 'section conclave', 'area conclave', 'pow wow' ),
			),
			array(
				'key'     => 'national-conferences',
				'title'   => 'National Conferences',
				'examine' => 'phrases',
				'phrases' => array( 'noac', 'national order of the arrow conference', 'national conference', 'national conferences', 'national meeting' ),
			),
			array(
				'key'        => 'oa-awards',
				'title'      => 'Order of the Arrow Awards and Recognition',
				'examine'    => 'phrases',
				// The same subject as "Council Awards and Recognition", listed where a lodge is named.
				'entry_key'  => 'awards-and-recognition',
				'entry_name' => 'Awards and Recognition',
				'domain'     => 'awards',
				'phrases'    => $sma_awards,
				'conditions' => array(
					array( 'lodge', '*', true ),
				),
			),
			array(
				'key'        => 'oa-insignia',
				'title'      => 'Insignia and Memorabilia',
				'examine'    => 'terms',
				'conditions' => array(
					array( 'lodge', '*', true ),
					array( 'category', 'memorabilia', true ),
				),
				'inherit'    => false,
			),
		),
	),

	array(
		'key'      => 'summer-camp',
		'title'    => 'Summer Camp Memories',
		'examine'  => 'card',
		'children' => array(
			array(
				'key'         => 'camps-by-state',
				'title'       => 'Camps by State',
				'examine'     => 'grouping',
				'entity_type' => 'camp',
				'group_by'    => 'state',
			),
			array(
				'key'         => 'active-historical-camps',
				'title'       => 'Active and Historical Scout Camps',
				'examine'     => 'registry_fact',
				'entity_type' => 'camp',
				'group_by'    => 'active_status',
				'held'        => sprintf( $sma_has_status, 'camp' ),
				'missing'     => sprintf( $sma_no_status, 'camp' ),
			),
			array(
				'key'        => 'camp-staff',
				'title'      => 'Camp Staff Memories',
				'examine'    => 'phrases',
				'phrases'    => array( 'staff', 'camp staff', 'staff photo', 'staff reunion' ),
				'conditions' => array(
					array( 'camp', '*', true ),
				),
			),
			array(
				'key'        => 'camp-traditions',
				'title'      => 'Camp Traditions',
				'examine'    => 'phrases',
				'phrases'    => array( 'camp tradition', 'camp traditions', 'ceremony', 'ceremonies', 'campfire', 'campfires', 'camp song', 'camp songs' ),
				// An award ceremony, a conclave contest and a ceremony of the Order of the Arrow are no tradition of a camp.
				'exclude'    => array( 'award', 'awards', 'recognition', 'conclave', 'conclaves', 'order of the arrow', 'brotherhood', 'ordeal', 'pre-ordeal', 'preordeal', 'vigil' ),
				'conditions' => array(
					array( 'camp', '*', true ),
				),
			),
			array(
				'key'        => 'camp-publications',
				'title'      => 'Camp Publications',
				'examine'    => 'phrases',
				// Not "camp guide": the six titles that hold it are portraits of guides on a camp's staff.
				'phrases'    => array( 'newsletter', 'newsletters', 'yearbook', 'yearbooks', 'leaders guide', 'brochure', 'brochures', 'handbook', 'handbooks', 'program guide' ),
				'with'       => array( 'camp', 'camps' ), // A lodge's newsletter is no publication of a camp.
				'conditions' => array(
					array( 'camp', '*', true ),
				),
			),
			array(
				'key'        => 'camp-memorabilia',
				'title'      => 'Camp Memorabilia',
				'examine'    => 'terms',
				'conditions' => array(
					array( 'camp', '*', true ),
					array( 'category', 'memorabilia', true ),
				),
				'inherit'    => false,
			),
		),
	),

	array(
		'key'       => 'national-jamborees',
		'title'     => 'National Jamborees',
		'examine'   => 'series',
		'entry_key' => 'national-jamborees',
	),
);
