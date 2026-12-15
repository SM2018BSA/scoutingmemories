<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "A list of memories": the memories that meet the collection's conditions, in pages, with
 * the six category cards above them when the collection shows those.
 */
final class ContentListingPage implements PageBuilder {

	public function __construct(
		private CollectionQueryService $queries,
		private PageParts $parts,
		private CardFactory $cards
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection = $page->collection;
		// The collections placed under this one stand above the list, on its first page.
		if ( 1 === $request->page ) {
			$page->child_cards = $this->cards->for_children( $collection->id );
		}
		if ( ! $collection->has_source() ) {
			if ( $page->child_cards ) {
				return true;
			}
			$page->notice = $this->parts->being_prepared();
			return true;
		}
		$query              = $this->queries->for_collection( $collection, $ancestors, $request->page );
		$page->memory_query = $query;
		if ( $collection->show_categories ) {
			$page->category_cards = $this->parts->category_cards( $page->url, $query, $collection->id );
		}
		return true;
	}
}
