<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Cards for the collections under it": the page is the grid of its collections.
 *
 * One job: fill that grid. With one card to show, and nothing else on the page, the step
 * would narrow nothing: the visitor is sent straight on to that one collection.
 */
final class NavigationGridPage implements PageBuilder {

	public function __construct(
		private CardFactory $cards,
		private PageParts $parts
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$page->child_cards = $this->cards->for_children( $page->collection->id );

		$only = $this->cards->only_child( $page->post );
		if ( $only ) {
			$page->redirect = (string) get_permalink( $only );
		}
		if ( ! $page->child_cards ) {
			$page->notice = $this->parts->being_prepared();
		}
		return true;
	}
}
