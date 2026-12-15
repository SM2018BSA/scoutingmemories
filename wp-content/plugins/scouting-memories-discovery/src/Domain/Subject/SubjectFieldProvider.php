<?php
namespace ScoutingMemories\Discovery\Domain\Subject;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says which field each approved subject belongs to (national jamborees, awards, merit
 * badges ...). The fields are kept by the Taxonomy plugin; this plugin only asks.
 */
interface SubjectFieldProvider {

	/**
	 * The slugs of the approved subjects, by field. Empty when the Taxonomy plugin is off.
	 *
	 * @return array<string,string[]> Field => subject slugs.
	 */
	public function slugs_by_field(): array;
}
