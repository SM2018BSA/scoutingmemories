<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityDirectoryPage;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Domain\Subject\TermDirectoryPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One discovery page, put together and ready to draw.
 *
 * One job: hold the parts of the page in the order they are drawn. A part that is empty is
 * left out by the template: breadcrumbs, heading, the collection's own text, facts (years,
 * council, state), cards of the collections under it, the six category cards, a council's
 * lodges and camps, a list of lodges/camps/councils (as state cards or as the records
 * themselves), a list of terms, a list of memories, and a note when there is nothing to
 * show yet.
 */
final class LandingPage {

	/** @var Breadcrumb[] */
	public array $breadcrumbs = array();

	public string $heading = '';

	/** The collection's own text (its editor content), shown on its own page only. */
	public bool $show_description = false;

	/** @var array<string,string> Label => value, for a lodge, camp or council. */
	public array $facts = array();

	/** @var Card[] */
	public array $child_cards = array();

	/** @var Card[] */
	public array $category_cards = array();

	public ?EntityDirectoryPage $directory = null;

	/** @var Card[] The lodges, camps or councils on this page of the list. */
	public array $entity_cards = array();

	/** @var array{one:string,many:string}|null The list's words: lodge / lodges. */
	public ?array $entity_words = null;

	/** The heading over the cards of the collections under this one; empty for none. */
	public string $child_heading = '';

	/** @var Card[] One card for each group (a state, a decade): the first page of names in groups. */
	public array $group_cards = array();

	/** What the groups are, for screen readers: "By state". */
	public string $group_label = '';

	/** True when the page has a search box for a name. */
	public bool $show_search = false;

	/** Where the search box sends its words: '' = this page; otherwise the General Index directory. */
	public string $search_url = '';

	/** The kind of name the General Index is asked for (council, camp, lodge, state, subject); '' when the search stays on this page. */
	public string $search_kind = '';

	/** The link to the complete A to Z list in the General Index; empty for none. */
	public string $directory_url = '';

	/** The words of that link: "Browse the complete A to Z list of councils". */
	public string $directory_words = '';

	/** When set, the page is not drawn: the visitor is sent on to this address (a step that would not narrow). */
	public string $redirect = '';

	/** The line above the state cards or the list: "324 councils have memories, in 43 states." */
	public string $list_summary = '';

	/** The heading above the search box: "Find a council in Texas". */
	public string $list_heading = '';

	/** Said where the list would be when it has nothing to show. */
	public string $list_empty = '';

	/** True when the visitor asked the list to also show the ones with no memories (the search box keeps it). */
	public bool $list_with_empty = false;

	/** The line under a list about the ones with nothing saved yet; empty when there is nothing to say. */
	public string $more_line = '';

	/** The words of that line's link ("Show them too", "Leave them out"). */
	public string $more_link = '';

	public string $more_url = '';

	/** @var array<int,array{label:string,cards:Card[]}> On a council's page: its lodges, then its camps. */
	public array $parts = array();

	/** A list of terms (the years under National Jamborees); null when this page has none. */
	public ?TermDirectoryPage $term_directory = null;

	/** @var Card[] The terms on this page of the list. */
	public array $term_cards = array();

	/** @var array{one:string,many:string}|null The list's words: subject / subjects. */
	public ?array $term_words = null;

	/** A sentence or two under the heading (a term's own description). */
	public string $lead = '';

	/** The memories to list; null when this page lists none. */
	public ?CollectionQuery $memory_query = null;

	/** Shown instead of a list when there is nothing to show yet. */
	public string $notice = '';

	/** This page's own address, without search choices or a page number. */
	public string $url = '';

	public function __construct(
		public readonly CollectionDefinition $collection,
		public readonly \WP_Post $post,
		public readonly int $page_number
	) {}

	/** The page's name for the browser tab: the last breadcrumb first, then the ones before it. */
	public function title(): string {
		$labels = array_map( static fn( Breadcrumb $crumb ): string => $crumb->label, array_slice( $this->breadcrumbs, 1 ) );
		return implode( ' – ', array_reverse( $labels ) );
	}
}
