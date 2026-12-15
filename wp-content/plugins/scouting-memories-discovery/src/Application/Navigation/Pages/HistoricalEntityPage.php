<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "One subject's own page": the subject's description, the collections placed under it
 * (its related collections), and the six archival category cards. A category card opens
 * the subject's memories of that category. When the subject is one council, camp, lodge or
 * state of the index, its facts (years, council, state) stand under the heading; the page itself lists no memories unless the
 * collection does not show the category cards.
 */
final class HistoricalEntityPage implements PageBuilder {

	public function __construct(
		private CardFactory $cards,
		private CollectionQueryService $queries,
		private PageParts $parts,
		private EntityProvider $entities
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection        = $page->collection;
		$page->child_cards = $this->cards->for_children( $collection->id );
		if ( $page->child_cards ) {
			$page->child_heading = __( 'Related collections', 'scouting-memories-discovery' );
		}

		if ( ! $collection->has_source() ) {
			if ( ! $page->child_cards ) {
				$page->notice = $this->parts->being_prepared();
			}
			return true;
		}
		$page->facts = array_merge( $page->facts, $this->facts( $collection ) );
		$query       = $this->queries->for_collection( $collection, $ancestors, $request->page );
		if ( $collection->show_categories ) {
			$page->category_cards = $this->parts->category_cards( $page->url, $query, $collection->id );
		} else {
			$page->memory_query = $query;
		}
		return true;
	}

	/**
	 * When the page is about one council, camp, lodge or state (its one source term stands
	 * for a record of the index): that record's years, council and state.
	 *
	 * @return array<string,string>
	 */
	private function facts( CollectionDefinition $collection ): array {
		if ( 1 !== count( $collection->terms ) ) {
			return array();
		}
		$taxonomy = (string) array_key_first( $collection->terms );
		$term_ids = (array) $collection->terms[ $taxonomy ];
		if ( 1 !== count( $term_ids ) || ! $this->entities->supports( $taxonomy ) ) {
			return array();
		}
		$entity = $this->entities->by_term( $taxonomy, (int) reset( $term_ids ) );
		if ( ! $entity ) {
			return array();
		}
		$facts = array();
		if ( '' !== $entity->years() ) {
			$facts[ __( 'Years', 'scouting-memories-discovery' ) ] = $entity->years();
		}
		return array_merge( $facts, $this->entities->associations( $entity ) );
	}
}
