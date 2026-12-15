<?php
/**
 * The names and limits the plugin works with. Plain values only: no code runs here.
 *
 * @package ScoutingMemories\Taxonomy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(

	/*
	 * Who may do what (contract section 11). A right is worked out from the person's role as
	 * each page loads. Nothing is written to the roles in the database.
	 */
	'rights'             => array(
		'smt_review'                => array( 'administrator', 'manager', 'historian' ),
		'smt_manage_vocabulary'     => array( 'administrator', 'manager', 'historian' ),
		'smt_manage_rules'          => array( 'administrator', 'manager' ),
		'smt_run_queue'             => array( 'administrator', 'manager' ),
		'smt_apply_classifications' => array( 'administrator', 'manager' ),
	),

	/*
	 * The kinds of subject a dictionary entry may belong to (contract 5.2). Slug => the name a
	 * person reads. A kind is a label only: nothing in matching reads it. "general" is for a
	 * subject that fits none of the others (master decision AD-24); it stays last in the list.
	 * An entry with no kind at all is refused.
	 */
	'domains'            => array(
		'national-jamborees' => 'National Jamborees',
		'world-jamborees'    => 'World Jamborees',
		'camporees'          => 'Camporees',
		'awards'             => 'Awards',
		'advancement'        => 'Advancement',
		'merit-badges'       => 'Merit Badges',
		'programs'           => 'Programs',
		'adult-training'     => 'Adult Training',
		'order-of-the-arrow' => 'Order of the Arrow',
		'high-adventure'     => 'High Adventure',
		'publications'       => 'Publications',
		'memorabilia'        => 'Memorabilia',
		'organizations'      => 'Organizations',
		'council-history'    => 'Council History',
		'camp-life'          => 'Camp Life',
		'units'              => 'Districts, Troops and Units',
		'local-events'       => 'Camporees and Local Events',
		'general'            => 'Other subjects',
	),

	/* A memory is a post in one of these states. Memories in the Trash are never read. */
	'memory_statuses'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),

	/* The site's place taxonomies, and the kind of index record each one stands for. */
	'place_taxonomies'   => array(
		'state'   => 'state',
		'council' => 'council',
		'camp'    => 'camp',
		'lodge'   => 'lodge',
	),

	/* The site's year taxonomies. */
	'year_taxonomies'    => array(
		'start' => 'start_date',
		'end'   => 'end_date',
	),

	/* Limits (contract section 9). The first two can be lowered, never raised, in Settings. */
	'limits'             => array(
		'batch_size'            => 25,   // memories in one queue step, at most
		'batch_seconds'         => 20,   // seconds one queue step may work, at most
		'ids_per_statement'     => 500,  // numbers in one SQL list, at most
		'filing_batch'          => 200,  // links filed in one batch, at most
		'evidence_per_result'   => 12,   // places shown as evidence for one result, at most
		'snippet_length'        => 200,  // characters of text shown around a match, at most
		'exclusion_distance'    => 8,    // a ruling-out word counts within this many words of a match
		'edition_year_distance' => 3,    // a year counts as "this edition" within this many words of a match
		'dry_runs_kept'         => 5,    // older dry runs lose their stored results
		'preview_memories'      => 25,   // memories one rule preview may read, at most
	),

	/* The scoring a new rule starts with (contract 5.3). */
	'default_scoring'    => array(
		'base'             => 40,
		'title_bonus'      => 35,
		'subject_bonus'    => 30,
		'proximity_bonus'  => 10,
		'supporting_bonus' => 10,
		'primary_at'       => 70,
		'secondary_at'     => 50,
	),

	/*
	 * A subject found only in a memory's text, not in its title or its Subject field: what
	 * tells a document that is plainly about the subject from a passing mention. A rule's own
	 * scoring does not hold these; they are the same for every rule. Whatever they add, such a
	 * find is never "mainly about" the subject and always goes to a historian.
	 */
	'text_weight'        => array(
		'often_at'     => 5,   // found at least this many times,
		'often_pages'  => 4,   // and at least once for every so many PDF pages:
		'often_bonus'  => 10,  // this is added to the score
		'spread_pages' => 3,   // found on at least this many PDF pages,
		'spread_share' => 5,   // and on at least one PDF page in so many:
		'spread_bonus' => 10,  // this is added to the score
	),

	/* The Action Scheduler group and hook of the queue (contract section 9). */
	'queue_group'        => 'sm-taxonomy',
	'queue_hook'         => 'smt_run_job_step',
);
