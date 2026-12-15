<?php
/**
 * What this plugin reads from the rest of the site, and the numbers it works with, named once.
 *
 * Nothing here is created or renamed by the plugin. The taxonomies, the Subject field and the
 * PDF text already exist; the plugin only reads them. Everything is found by name at run
 * time, never by a number, so the same file works on every copy of the site.
 *
 * @package ScoutingMemories\Analysis
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(

	// Who may do what (contract section 11). Checked by role as a page loads; nothing is
	// written to the roles in the database.
	'roles'           => array(
		'sma_view_reports'           => array( 'administrator', 'manager', 'historian' ),
		'sma_run_scans'              => array( 'administrator', 'manager' ),
		'sma_decide_recommendations' => array( 'administrator', 'manager', 'historian' ),
	),

	// One step of a scan reads at most this many memories, or runs this many seconds,
	// whichever comes first (contract section 9). Settings can lower both, never raise them.
	'limits'          => array(
		'batch_size' => 25,
		'time_limit' => 20,
	),

	// A memory is a post of type "post" in one of these states. Only "publish" can be public.
	'post_statuses'   => array( 'publish', 'private', 'pending', 'draft', 'future' ),

	// Where the things a scan reads are kept.
	'meta_keys'       => array(
		'subject'     => 'meta_subject',
		'pdf_text'    => '_scouting_pdf_text',
		'restriction' => '_members_access_role',
	),

	// Words the forms store when a person chose nothing. A setting or a term with one of
	// these names counts as "no value": the memory is not filed under it.
	'no_value_words'  => array( 'none' ),

	// The taxonomies a scan looks at, in report order: name => the words a person reads.
	// The position in this list is the taxonomy's bit in the "filed under" flags, so new
	// ones go at the end. One that does not exist on the site is simply left out.
	'taxonomies'      => array(
		'category'   => 'Category',
		'state'      => 'State',
		'council'    => 'Council',
		'camp'       => 'Camp',
		'lodge'      => 'Lodge',
		'start_date' => 'Start year',
		'end_date'   => 'End year',
		'sm_subject' => 'Subject (approved terms)',
	),

	// Which of those are places, and which are years.
	'place_kinds'     => array( 'state', 'council', 'camp', 'lodge' ),
	'year_taxonomies' => array(
		'start' => 'start_date',
		'end'   => 'end_date',
	),

	// The six archival categories, by address word. A phrase with one of these names is a
	// kind of memory, not a subject.
	'category_names'  => array( 'history', 'photographs', 'movies', 'video', 'oral history', 'memorabilia', 'museums', 'scout museums' ),

	// How text is counted.
	'analysis'        => array(
		'max_words'                  => 4,    // Phrases are 1 to 4 words.
		'min_word_length'            => 3,    // A single word shorter than this is not a phrase.
		'max_word_length'            => 30,   // A longer "word" is a misread or an address; it ends the phrase.
		'ocr_min_repeats'            => 3,    // A phrase seen only in PDF text counts in a memory when the PDF holds it this often.
		'ocr_max_phrases_per_memory' => 1000, // At most this many PDF phrases are kept for one memory (the most repeated).
		'min_document_frequency'     => 2,    // A phrase in fewer memories than this is dropped when the scan ends.
		'cooccurrence_terms'         => 200,  // "Found together" is worked out for this many of the strongest phrases.
		'cooccurrence_min_documents' => 2,    // Two phrases are "found together" when people typed both in this many memories.
		'runs_kept'                  => 3,    // The newest scans kept; older ones are removed from this plugin's own tables.
		'unknown_min_typed'          => 2,    // "Unknown terminology": named in a title or the Subject field of at least this many memories.
	),

	// How candidate collections are chosen and placed.
	'candidates'      => array(
		'max_candidates'              => 400,  // The strongest this many phrases are looked at.
		'min_primary'                 => 3,    // Public memories that must name the phrase in the title or Subject field.
		'min_primary_curated'         => 2,    // The same, when the phrase is a Subject field value or an approved subject.
		'card_minimum'                => 5,    // Fewer than this: "needs more content" (placement "future").
		'primary_card_minimum'        => 15,   // From this many, with a score of 60 or more: a main card (placement "primary").
		'max_document_share'          => 0.25, // In more than this share of public memories: too general to be a subject.
		// "Share" is the part of all the memories in either set that are in both (0 to 1).
		'duplicate_term_overlap'       => 0.6, // This share with an existing term: a duplicate.
		'duplicate_collection_overlap' => 0.6, // This share with a published collection: a duplicate.
		'fragment_share'              => 0.85, // A shorter phrase this much inside one longer phrase is only a piece of it.
		'related_share'               => 0.6,  // This share of the memories naming it also name a stronger candidate that does not contain it: "related".
	),

	// Coverage: the distinct public memories of each name, counted by the scan.
	'coverage'        => array(
		'kinds'               => array( 'council', 'camp', 'lodge', 'state', 'sm_subject' ), // Names are counted for these.
		'max_decades'         => 3,    // A memory whose years touch more decades than this is counted once, under "several periods".
		'concentration_share' => 0.25, // From this share of the memories of its kind, one name "holds a large share".
		'together_share'      => 0.8,  // Dominating names "sit on the same memories" when this share of the smallest of them is shared.
	),

	// The Recommended hierarchy. The lines it examines are in config/hierarchy-candidates.php.
	'hierarchy'       => array(
		'smallest_sub_collection' => 5,   // A sub-collection is recommended from this many distinct public memories. A person changes it on the tab Settings.
		'much_the_same_share'     => 0.6, // Two collections under one parent that share this part of their memories are flagged.
		'supporting_memories'     => 20,  // How many supporting memories are shown for a line.
		'also_found'              => 8,   // How many of the scan's own strongest candidates are added to the tree.
		'groups_shown'            => 60,  // How many groups of a grouping are kept for the screen.
	),

	// The dictionary domain (contract 5.2) of a subject whose words fit no line of
	// 'domain_hints'. The dictionary shows it as "Other subjects" and refuses an entry
	// with no domain, so a proposal always names one.
	'general_domain'  => 'general',

	// A first guess at the dictionary domain (contract 5.2) from words in the phrase. The
	// first line that fits wins. No fit gives 'general_domain'; a historian chooses a
	// better one in the dictionary.
	'domain_hints'    => array(
		'world jamboree'     => 'world-jamborees',
		'jamboree'           => 'national-jamborees',
		'camporee'           => 'camporees',
		'camboree'           => 'camporees',
		'merit badge'        => 'merit-badges',
		'eagle'              => 'advancement',
		'advancement'        => 'advancement',
		'court of honor'     => 'advancement',
		'award'              => 'awards',
		'silver beaver'      => 'awards',
		'order of the arrow' => 'order-of-the-arrow',
		'noac'               => 'order-of-the-arrow',
		'lodge'              => 'order-of-the-arrow',
		'philmont'           => 'high-adventure',
		'high adventure'     => 'high-adventure',
		'wood badge'         => 'adult-training',
		'training'           => 'adult-training',
		'handbook'           => 'publications',
		'newsletter'         => 'publications',
		'newspaper'          => 'publications',
		'patch'              => 'memorabilia',
		'neckerchief'        => 'memorabilia',
		'uniform'            => 'memorabilia',
		'cub scout'          => 'programs',
		'explorer'           => 'programs',
		'sea scout'          => 'programs',
	),
);
