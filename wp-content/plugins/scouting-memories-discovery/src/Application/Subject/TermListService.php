<?php
namespace ScoutingMemories\Discovery\Application\Subject;

use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Collection\CountService;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The terms a list of terms shows, each with how many memories it holds.
 *
 * One job: for a collection that lists terms, read the terms under a term and count, for
 * each, the public memories filed under it (or under a term beneath it) inside that
 * collection. The counts are remembered (CountService), so a list is counted once, not on
 * every page view.
 */
final class TermListService {

	public function __construct(
		private SubjectTermProvider $subjects,
		private CollectionQueryService $queries,
		private CountService $counts
	) {}

	/**
	 * @param CollectionDefinition[] $ancestors The collections above this one, top first.
	 * @param int                    $under     The term whose terms are listed (0 = the taxonomy's top level).
	 * @param bool                   $deep      True for every term beneath it, at any depth.
	 * @return array<int,array{term:SubjectTerm,count:int}>
	 */
	public function rows( CollectionDefinition $collection, array $ancestors, int $under, bool $deep = false ): array {
		if ( ! $collection->is_term_directory() || ! $collection->has_source() ) {
			return array();
		}
		$terms = $deep
			? $this->subjects->descendants( $collection->parent_taxonomy, $under )
			: $this->subjects->children( $collection->parent_taxonomy, $under );

		$rows = array();
		foreach ( $terms as $term ) {
			$rows[] = array(
				'term'  => $term,
				'count' => $this->counts->of( $this->queries->for_term( $collection, $ancestors, $term ), $collection->id ),
			);
		}
		return $rows;
	}
}
