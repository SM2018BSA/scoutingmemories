<?php
/**
 * What this plugin reads from the rest of the site, named once.
 *
 * Nothing here is created or renamed by the plugin: the categories, the taxonomies and the
 * index records already exist. Everything is found by its slug at run time, never by a
 * hard-coded id, so the same file works on every copy of the site.
 *
 * @package ScoutingMemories\Discovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(

	// The six archival categories: the WordPress category's slug => the name visitors read.
	// The database names stay as they are ("Movies", "Museums"); only the label differs.
	'archival_categories' => array(
		'history'      => 'History',
		'photographs'  => 'Photographs',
		'movies'       => 'Video',
		'oral-history' => 'Oral History',
		'memorabilia'  => 'Memorabilia',
		'museums'      => 'Scout Museums',
	),

	// The index records a list can show. The key is also the name of the taxonomy that the
	// memories are tagged with (a memory's tag is the record's slug, spelled the same).
	'entity_types'        => array(
		'lodge'   => array(
			'one'  => 'lodge',
			'many' => 'lodges',
		),
		'camp'    => array(
			'one'  => 'camp',
			'many' => 'camps',
		),
		'council' => array(
			'one'  => 'council',
			'many' => 'councils',
		),
		// A state's memories carry its two-letter code, or its entry number, in the taxonomy "state".
		'state'   => array(
			'one'  => 'state',
			'many' => 'states',
		),
	),

	// Taxonomies a "memories from chosen categories" collection may never pick from: the
	// indexing ones are reached through the lists above, where they get readable names.
	'reserved_taxonomies' => array( 'state', 'council', 'camp', 'lodge', 'start_date', 'end_date', 'post_format' ),

	// The taxonomy of approved historical subjects. The Scouting Memories Taxonomy plugin
	// registers it and files memories under it; this plugin only reads it. It is not public
	// by itself, so it is named here to be offered beside the categories. When the Taxonomy
	// plugin is switched off the taxonomy does not exist and is simply not offered.
	'subject_taxonomy'    => 'sm_subject',

	// The directories of subjects in the General Index. Each one lists the approved subjects
	// whose field (the Taxonomy plugin's "domain") is one of these. A directory is shown only
	// when the site holds at least one such subject.
	'subject_directories' => array(
		'event'   => array(
			'one'     => 'event',
			'many'    => 'events',
			'title'   => 'Events',
			'domains' => array( 'national-jamborees', 'world-jamborees', 'camporees', 'local-events' ),
		),
		'award'   => array(
			'one'     => 'award',
			'many'    => 'awards',
			'title'   => 'Awards',
			'domains' => array( 'awards', 'advancement', 'merit-badges' ),
		),
		'program' => array(
			'one'     => 'historical program',
			'many'    => 'historical programs',
			'title'   => 'Historical Programs',
			'domains' => array( 'programs', 'adult-training', 'order-of-the-arrow', 'high-adventure' ),
		),
	),

	// A taxonomy with more terms than this is not listed in a picker: the picker asks for a
	// few letters and shows the names that match.
	'max_terms_in_picker' => 300,

	// The most names one search in a picker shows for a taxonomy that size.
	'picker_search_limit' => 50,

	// The roles that may make and change collections. Checked by role, like the rest of the
	// site: on this site a second role can switch a capability off for an administrator.
	'manager_roles'       => array( 'administrator' ),
);
