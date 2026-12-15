<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

use ScoutingMemories\Discovery\Application\Directory\GroupedDirectoryPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\CategoryListPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\EventSeriesPage;
use ScoutingMemories\Discovery\Application\Navigation\Pages\NamePage;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Infrastructure\WordPress\ArchivalCategoryRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The way in to every discovery page.
 *
 * One job: from what the visitor asked for, say which page this is, and hand it to the one
 * class that fills that page:
 *
 *   a collection's own page ............ the builder of the way it is shown (PageChooser)
 *   a collection of names + a group .... GroupedDirectoryPage (a state, a decade)
 *   a collection + a category .......... CategoryListPage
 *   a lodge, camp, council or state .... NamePage (and its memories in one category)
 *   a subject .......................... EventSeriesPage (and its memories in one category)
 *
 * It decides no hierarchy and draws nothing. build() answers null when any part of the
 * address names something that is not there (a record id that does not exist, a group the
 * collection has not, a subject that is not in the list, a category that is not one of the
 * six): the caller then shows "page not found".
 */
final class LandingPageService {

	public function __construct(
		private CollectionRepository $collections,
		private EntityProvider $entities,
		private ArchivalCategoryRepository $categories,
		private CollectionUrls $urls,
		private PageChooser $chooser,
		private GroupedDirectoryPage $groups,
		private NamePage $names,
		private EventSeriesPage $subjects,
		private CategoryListPage $category_lists,
		private PageExtras $extras
	) {}

	public function build( PageRequest $request ): ?LandingPage {
		$collection = $this->collections->from_post( $request->collection );
		if ( ! $collection ) {
			return null;
		}

		$category = null;
		if ( '' !== $request->category_slug ) {
			$category = $this->categories->by_slug( $request->category_slug );
			if ( ! $category ) {
				return null;
			}
		}

		$parents   = $this->collections->ancestors( $request->collection );
		$ancestors = array_values( array_filter( array_map( array( $this->collections, 'from_post' ), $parents ) ) );

		$page              = new LandingPage( $collection, $request->collection, $request->page );
		$page->url         = $this->urls->collection( $collection->id );
		$page->breadcrumbs = array( new Breadcrumb( __( 'Explore', 'scouting-memories-discovery' ), $this->urls->explore() ) );
		foreach ( $parents as $parent ) {
			$page->breadcrumbs[] = new Breadcrumb( get_the_title( $parent ), $this->urls->collection( $parent->ID ) );
		}

		if ( $request->asks_for_group() ) {
			// A group is a step of names in groups, and of nothing else.
			if ( $request->asks_for_entity() || $request->asks_for_term() || $category || ! $collection->is_entity_directory() || ! $collection->is( Presentation::GROUPED_DIRECTORY ) ) {
				return null;
			}
			return $this->groups->group( $page, $ancestors, $request ) ? $page : null;
		}

		if ( $request->asks_for_entity() ) {
			if ( $request->asks_for_term() || ! $collection->is_entity_directory() || $request->entity_type !== $collection->entity_type ) {
				return null;
			}
			$entity = $this->entities->find( $collection->entity_type, $request->entity_id );
			if ( ! $entity ) {
				return null;
			}
			return $this->names->build( $page, $ancestors, $entity, $category ) ? $page : null;
		}

		if ( $request->asks_for_term() ) {
			return $this->subjects->term( $page, $ancestors, $request, $category ) ? $page : null;
		}

		if ( $category ) {
			return $this->category_lists->build( $page, $ancestors, $category ) ? $page : null;
		}

		$page->breadcrumbs[]    = new Breadcrumb( $collection->title );
		$page->heading          = $collection->title;
		$page->show_description = true;

		if ( ! $this->chooser->for_collection( $collection )->build( $page, $ancestors, $request ) ) {
			return null;
		}
		$this->extras->add( $page );
		return $page;
	}
}
