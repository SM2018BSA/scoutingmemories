<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Application\Navigation\Pages\PageBuilder;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityDirectoryPage;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "A to Z list": the names of a collection in one list, by letter, in pages.
 *
 * One job: fill that page. It is only ever the page of a collection that sits under
 * another one: a card on the Explore page is never an A to Z list (the complete lists are
 * in the General Index).
 */
final class AlphabeticalDirectoryPage implements PageBuilder {

	public function __construct(
		private EntityProvider $entities,
		private MemberCounts $counts,
		private NameListWriter $lists
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection = $page->collection;
		if ( ! $this->entities->supports( $collection->entity_type ) ) {
			$page->notice = __( 'This historical collection is being prepared.', 'scouting-memories-discovery' );
			return true;
		}
		$words = Config::entity_types()[ $collection->entity_type ];

		$page->entity_words = $words;
		$page->show_search  = $collection->search_box;
		/* translators: %s: lodge, camp or council. */
		$page->list_heading = sprintf( __( 'Find a %s', 'scouting-memories-discovery' ), $words['one'] );

		$list = new EntityDirectoryPage(
			$this->counts->tally( $collection, $ancestors )->names,
			$request->search,
			$request->letter,
			$request->with_empty || $collection->show_when_empty,
			$request->page
		);
		$this->lists->write( $page, $list, '' );
		return true;
	}
}
