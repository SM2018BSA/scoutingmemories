<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Application\Subject\TermListService;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;
use ScoutingMemories\Discovery\Domain\Subject\TermDirectoryPage;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Editions of an event": the subjects under one subject as cards (the years under
 * National Jamborees), and each subject's own page.
 *
 * Only subjects that exist in the subject taxonomy are shown: a subject is there only after
 * a historian approved it, so no other year can appear. A subject with no public memory is
 * left out unless the collection says to show it.
 */
final class EventSeriesPage implements PageBuilder {

	public function __construct(
		private CollectionQueryService $queries,
		private CardFactory $cards,
		private CollectionUrls $urls,
		private SubjectTermProvider $subjects,
		private TermListService $term_lists,
		private PageParts $parts
	) {}

	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection = $page->collection;
		// No subject chosen yet, or the taxonomy is not there (its plugin is switched off).
		if ( ! $collection->has_source() || ! $this->subjects->supports( $collection->parent_taxonomy ) ) {
			$page->notice = $this->parts->being_prepared();
			return true;
		}
		$this->add_term_list( $page, $ancestors, $collection->parent_term_id );
		if ( ! $page->term_cards ) {
			$page->term_directory = null;
			$page->notice         = $this->parts->being_prepared();
		}
		return true;
	}

	/**
	 * One subject's page inside the collection, or its memories in one category. False when
	 * the subject is not one this collection can reach.
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function term( LandingPage $page, array $ancestors, PageRequest $request, ?ArchivalCategory $category ): bool {
		$collection = $page->collection;
		if ( ! $collection->is_term_directory() || ! $collection->has_source() ) {
			return false;
		}
		// The term must be one this list can reach: in its taxonomy, under its chosen term.
		$term  = $this->subjects->find_by_slug( $collection->parent_taxonomy, $request->term_slug );
		$trail = $term ? $this->subjects->trail( $term, $collection->parent_term_id ) : null;
		if ( ! $term || null === $trail ) {
			return false;
		}

		$term_url = $this->urls->term( $collection->id, $term );
		$query    = $this->queries->for_term( $collection, $ancestors, $term, $page->page_number );

		$page->breadcrumbs[] = new Breadcrumb( $collection->title, $page->url );
		foreach ( $trail as $above ) {
			$page->breadcrumbs[] = new Breadcrumb( $above->name, $this->urls->term( $collection->id, $above ) );
		}

		if ( $category ) {
			$page->breadcrumbs[] = new Breadcrumb( $term->name, $term_url );
			$page->breadcrumbs[] = new Breadcrumb( $category->label );
			$page->heading       = $this->parts->category_heading( $category, $term->name );
			$page->url           = $this->urls->category( $term_url, $category );
			$page->memory_query  = $this->queries->in_category( $query, $category );
			return true;
		}

		$page->breadcrumbs[] = new Breadcrumb( $term->name );
		$page->heading       = $term->name;
		$page->lead          = $term->description;
		$page->url           = $term_url;

		$this->add_term_list( $page, $ancestors, $term->term_id );
		if ( ! $page->term_cards ) {
			$page->term_directory = null;
		}

		if ( $collection->show_categories ) {
			$page->category_cards = $this->parts->category_cards( $term_url, $query, $collection->id );
		} else {
			$page->memory_query = $query;
		}
		return true;
	}

	/**
	 * Fills the page's list of subjects: the subjects straight under one subject, each with its count.
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	private function add_term_list( LandingPage $page, array $ancestors, int $under ): void {
		$collection = $page->collection;

		$page->term_words     = $this->subjects->words( $collection->parent_taxonomy );
		$page->term_directory = new TermDirectoryPage(
			$this->term_lists->rows( $collection, $ancestors, $under ),
			$collection->hide_empty_terms,
			$page->page_number
		);
		foreach ( $page->term_directory->items as $row ) {
			$page->term_cards[] = $this->cards->for_term( $collection->id, $row['term'], $row['count'] );
		}
	}
}
