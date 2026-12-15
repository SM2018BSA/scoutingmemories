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
 * "Cards and memories together": the collections under it as cards, then the memories that
 * meet its own conditions.
 */
final class MixedCollectionPage implements PageBuilder {

	public function __construct(
		private CardFactory $cards,
		private CollectionQueryService $queries,
		private PageParts $parts
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection        = $page->collection;
		$page->child_cards = $this->cards->for_children( $collection->id );

		if ( ! $collection->has_source() ) {
			if ( ! $page->child_cards ) {
				$page->notice = $this->parts->being_prepared();
			}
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
