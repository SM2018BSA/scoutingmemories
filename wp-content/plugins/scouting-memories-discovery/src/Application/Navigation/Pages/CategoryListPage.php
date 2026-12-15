<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A collection's memories in one of the six archival categories (level 6 of the path: a
 * filtered list of memories).
 */
final class CategoryListPage {

	public function __construct(
		private CollectionQueryService $queries,
		private CollectionUrls $urls,
		private PageParts $parts
	) {}

	/**
	 * @param CollectionDefinition[] $ancestors
	 * @return bool False when the collection has no such page.
	 */
	public function build( LandingPage $page, array $ancestors, ArchivalCategory $category ): bool {
		$collection = $page->collection;
		if ( ! $collection->lists_memories() || ! $collection->show_categories || ! $collection->has_source() ) {
			return false;
		}
		$page->breadcrumbs[] = new Breadcrumb( $collection->title, $page->url );
		$page->breadcrumbs[] = new Breadcrumb( $category->label );
		$page->heading       = $this->parts->category_heading( $category, $collection->title );
		$page->url           = $this->urls->category( $page->url, $category );
		$page->memory_query  = $this->queries->in_category( $this->queries->for_collection( $collection, $ancestors, $page->page_number ), $category );
		return true;
	}
}
