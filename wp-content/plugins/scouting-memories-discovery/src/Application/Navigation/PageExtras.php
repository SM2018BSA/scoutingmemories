<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two optional extras of a collection's own page: the link to the complete A to Z list
 * and the search box for a name. Both lead to the General Index, where every name on
 * record is listed.
 *
 * One job: fill those two, when the collection asks for them and the site holds such names.
 */
final class PageExtras {

	public function __construct(
		private CollectionUrls $urls,
		private EntityProvider $entities
	) {}

	public function add( LandingPage $page ): void {
		$collection = $page->collection;
		$kind       = $this->kind( $collection );
		if ( '' === $kind ) {
			return;
		}
		$words = Config::entity_types()[ $kind ];

		if ( $collection->directory_link ) {
			$page->directory_url = $this->urls->index_directory( $kind );
			/* translators: %s: councils, camps, lodges or states. */
			$page->directory_words = sprintf( __( 'Browse the complete A to Z list of %s', 'scouting-memories-discovery' ), $words['many'] );
		}
		// A page of names in groups, or an A to Z list, searches its own names: its builder said so.
		if ( $collection->search_box && ! $page->show_search && ! $collection->is_entity_directory() ) {
			$page->show_search = true;
			$page->search_url  = $this->urls->index();
			$page->search_kind = $kind;
			/* translators: %s: council, camp, lodge or state. */
			$page->list_heading = sprintf( __( 'Search for a %s', 'scouting-memories-discovery' ), $words['one'] );
		}
	}

	/** The kind of name the collection's extras are about; '' when the site holds no such names. */
	private function kind( CollectionDefinition $collection ): string {
		$kind = $collection->source;
		return '' !== $kind && isset( Config::entity_types()[ $kind ] ) && $this->entities->supports( $kind ) ? $kind : '';
	}
}
