<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Directory\GroupedDirectoryPage;
use ScoutingMemories\Discovery\Application\HistoricalEntity\CouncilPartsService;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One council's, camp's, lodge's or state's own page inside a collection (level 4 of the
 * path), and its memories in one category.
 *
 * One job: the name's facts (years, council, state), what belongs to it ("Part of this
 * council"), and the six archival category cards.
 */
final class NamePage {

	public function __construct(
		private CollectionQueryService $queries,
		private EntityProvider $entities,
		private CollectionUrls $urls,
		private GroupedDirectoryPage $groups,
		private CouncilPartsService $council_parts,
		private PageParts $parts
	) {}

	/**
	 * @param CollectionDefinition[] $ancestors
	 */
	public function build( LandingPage $page, array $ancestors, EntityReference $entity, ?ArchivalCategory $category ): bool {
		$collection = $page->collection;
		$entity_url = $this->urls->entity( $collection->id, $entity );
		$query      = $this->queries->for_entity( $collection, $ancestors, $entity, $page->page_number );

		$page->breadcrumbs[] = new Breadcrumb( $collection->title, $page->url );
		// In a collection of names in groups, the name's group is the step before it.
		$group = $this->groups->crumb( $collection, $ancestors, $entity );
		if ( $group ) {
			$page->breadcrumbs[] = $group;
		}

		if ( $category ) {
			$page->breadcrumbs[] = new Breadcrumb( $entity->display_name, $entity_url );
			$page->breadcrumbs[] = new Breadcrumb( $category->label );
			$page->heading       = $this->parts->category_heading( $category, $entity->display_name );
			$page->url           = $this->urls->category( $entity_url, $category );
			if ( $query ) {
				$page->memory_query = $this->queries->in_category( $query, $category );
			} else {
				$page->notice = $this->parts->nothing_yet();
			}
			return true;
		}

		$page->breadcrumbs[] = new Breadcrumb( $entity->display_name );
		$page->heading       = $entity->display_name;
		$page->url           = $entity_url;

		if ( '' !== $entity->years() ) {
			$page->facts[ __( 'Years', 'scouting-memories-discovery' ) ] = $entity->years();
		}
		$page->facts = array_merge( $page->facts, $this->entities->associations( $entity ) );
		$page->parts = $this->council_parts->of( $entity );

		// A name's page is always the six category cards, each with its number or "No
		// memories yet", whatever the list it was reached through shows on its own page.
		// The memories themselves are one step further, in a category.
		$page->category_cards = $this->parts->category_cards( $entity_url, $query, $collection->id );
		if ( ! $query ) {
			$page->notice = $this->parts->nothing_yet();
		}
		return true;
	}
}
