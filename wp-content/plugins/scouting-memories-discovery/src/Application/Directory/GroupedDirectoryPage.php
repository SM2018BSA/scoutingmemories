<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Application\Navigation\Pages\PageBuilder;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Directory\Grouping;
use ScoutingMemories\Discovery\Domain\Directory\NameGroup;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityDirectoryPage;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Names in groups": a list of councils, camps or lodges that opens as cards for its groups
 * (the states that have memories, the decades, active or not), and each group's own page.
 *
 * One job: fill those two pages, and the answer to a search inside the collection. A group
 * or a name with no memory is left out unless the collection says to show it; the line
 * under a group's names offers the rest. No hierarchy is decided here: the way of grouping
 * is the collection's own setting.
 */
final class GroupedDirectoryPage implements PageBuilder {

	public function __construct(
		private EntityProvider $entities,
		private MemberCounts $counts,
		private GroupingCatalogue $catalogue,
		private CardFactory $cards,
		private CollectionUrls $urls,
		private NameListWriter $lists
	) {}

	/** The collection's own page: the group cards, or the answer to a search. */
	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection = $page->collection;
		if ( ! $this->entities->supports( $collection->entity_type ) ) {
			$page->notice = __( 'This historical collection is being prepared.', 'scouting-memories-discovery' );
			return true;
		}
		$words = Config::entity_types()[ $collection->entity_type ];
		$tally = $this->counts->tally( $collection, $ancestors );
		$way   = $this->catalogue->chosen( $collection, $tally );

		$page->entity_words = $words;
		$page->show_search  = $collection->search_box;
		/* translators: %s: lodge, camp or council. */
		$page->list_heading = sprintf( __( 'Find a %s', 'scouting-memories-discovery' ), $words['one'] );

		// The collections placed under this one stand above the groups (featured first).
		if ( '' === $request->search && '' === $request->letter ) {
			$page->child_cards = $this->cards->for_children( $collection->id );
		}

		if ( $way && '' === $request->search && '' === $request->letter ) {
			$this->group_cards( $page, $way, $tally );
			return true;
		}
		if ( ! $way && '' === $request->search ) {
			// Nothing to group by (yet): the names are never laid out as one long list here.
			if ( ! $tally->names ) {
				/* translators: %s: lodges, camps or councils. */
				$page->list_empty = sprintf( __( 'No %s are listed yet.', 'scouting-memories-discovery' ), $words['many'] );
				return true;
			}
			$page->list_empty = $tally->with_memories() > 0
				/* translators: %s: lodges, camps or councils. */
				? sprintf( __( 'Search for one of the %s by name.', 'scouting-memories-discovery' ), $words['many'] )
				/* translators: %s: lodges, camps or councils. */
				: sprintf( __( 'No %s have memories yet.', 'scouting-memories-discovery' ), $words['many'] );
			$page->show_search = $page->show_search || $tally->with_memories() > 0;
			return true;
		}

		// A search inside the collection looks in every group: each card also says its state.
		$list = new EntityDirectoryPage(
			$tally->names,
			$request->search,
			$request->letter,
			$request->with_empty || $collection->show_when_empty,
			$request->page
		);
		$this->lists->write( $page, $list, '', $way && CollectionDefinition::GROUP_STATE === $way->method() ? $this->state_names( $way, $tally ) : null );

		// The way back to the groups is the collection's name in the trail at the top.
		array_pop( $page->breadcrumbs );
		$page->breadcrumbs[] = new Breadcrumb( $collection->title, $page->url );
		$page->breadcrumbs[] = new Breadcrumb( __( 'Search', 'scouting-memories-discovery' ) );
		return true;
	}

	/**
	 * One group's page. False when the address names no group of this collection.
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function group( LandingPage $page, array $ancestors, PageRequest $request ): bool {
		$collection = $page->collection;
		if ( ! $this->entities->supports( $collection->entity_type ) ) {
			return false;
		}
		$tally = $this->counts->tally( $collection, $ancestors );
		$way   = $this->catalogue->chosen( $collection, $tally );
		if ( ! $way ) {
			return false;
		}
		// Groups by state have the address word "state"; every other way has "group".
		$by_state = CollectionDefinition::GROUP_STATE === $way->method();
		$slug     = $by_state ? $request->state_slug : $request->group_slug;
		if ( '' === $slug || ( $by_state ? '' !== $request->group_slug : '' !== $request->state_slug ) ) {
			return false;
		}
		$group = $this->catalogue->counted( $way, $tally )[ $slug ] ?? null;
		if ( ! $group ) {
			return false;
		}

		$words = Config::entity_types()[ $collection->entity_type ];
		$place = $way->place( $group );

		$page->entity_words  = $words;
		$page->show_search   = true;
		$page->breadcrumbs[] = new Breadcrumb( $collection->title, $page->url );
		$page->breadcrumbs[] = new Breadcrumb( $group->label );
		/* translators: 1: Lodges, Camps or Councils, 2: "in Texas", "active in the 1930s". */
		$page->heading      = sprintf( __( '%1$s %2$s', 'scouting-memories-discovery' ), ucfirst( $words['many'] ), $place );
		$page->list_heading = $group->unknown
			/* translators: %s: lodge, camp or council. */
			? sprintf( __( 'Find a %s', 'scouting-memories-discovery' ), $words['one'] )
			/* translators: 1: lodge, camp or council, 2: "in Texas". */
			: sprintf( __( 'Find a %1$s %2$s', 'scouting-memories-discovery' ), $words['one'], $place );
		$page->url = $this->group_url( $collection, $way, $group );
		if ( $group->memories > 0 ) {
			/* translators: 1: "412 memories", 2: "15 councils", 3: "in Texas". */
			$page->list_summary = sprintf( __( '%1$s from %2$s %3$s.', 'scouting-memories-discovery' ), $this->cards->memories_label( $group->memories ), $this->cards->counted( $group->with_memories, $words ), $place );
		}

		// A group with one name is no step at all: straight on to the name.
		$only = $this->only_name( $group, $collection );
		if ( $only && '' === $request->search && ! $request->with_empty ) {
			$page->redirect = $this->urls->entity( $collection->id, $only );
		}

		$list = new EntityDirectoryPage(
			$group->records,
			$request->search,
			$request->letter,
			$request->with_empty || $collection->show_when_empty,
			$request->page
		);
		$this->lists->write( $page, $list, $place );
		return true;
	}

	/**
	 * The step of the trail at the top that leads from a name back to its group; null when
	 * the collection has no groups, or the name sits in several (the decades).
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function crumb( CollectionDefinition $collection, array $ancestors, EntityReference $entity ): ?Breadcrumb {
		if ( ! $collection->by_state || ! $this->entities->supports( $collection->entity_type ) ) {
			return null;
		}
		$tally = $this->counts->tally( $collection, $ancestors );
		$way   = $this->catalogue->chosen( $collection, $tally );
		if ( ! $way ) {
			return null;
		}
		$found = array();
		foreach ( $way->groups( $tally->names ) as $group ) {
			foreach ( $group->records as $name ) {
				if ( $name->source_entry_id === $entity->source_entry_id ) {
					$found[] = $group;
					break;
				}
			}
		}
		return 1 === count( $found ) ? new Breadcrumb( $found[0]->label, $this->group_url( $collection, $way, $found[0] ) ) : null;
	}

	/** One card for each group that has something to show, and the line above them. */
	private function group_cards( LandingPage $page, Grouping $way, NameTally $tally ): void {
		$collection = $page->collection;
		$words      = (array) $page->entity_words;
		$hide       = ! $collection->show_when_empty;
		$shown      = 0;

		foreach ( $this->catalogue->ordered( $this->catalogue->counted( $way, $tally ), $collection ) as $group ) {
			if ( $hide && $group->with_memories < 1 ) {
				continue;
			}
			if ( ! $group->unknown && $group->with_memories > 0 ) {
				++$shown;
			}
			$only                = $this->only_name( $group, $collection );
			$page->group_cards[] = $this->cards->for_name_group(
				$group->label,
				$only ? $this->urls->entity( $collection->id, $only ) : $this->group_url( $collection, $way, $group ),
				$group->memories,
				$group->with_memories > 0 ? $this->cards->counted( $group->with_memories, $words ) : ''
			);
		}
		$group_words = $way->words();
		/* translators: %s: state, decade or group. */
		$page->group_label = sprintf( __( 'By %s', 'scouting-memories-discovery' ), $group_words['one'] );

		if ( ! $page->group_cards ) {
			$page->list_empty = $hide && $tally->names
				/* translators: %s: lodges, camps or councils. */
				? sprintf( __( 'No %s have memories yet.', 'scouting-memories-discovery' ), $words['many'] )
				/* translators: %s: lodges, camps or councils. */
				: sprintf( __( 'No %s are listed yet.', 'scouting-memories-discovery' ), $words['many'] );
			return;
		}
		if ( $tally->total < 1 ) {
			return;
		}

		// "1,721 memories from 324 councils, in 43 states."
		$in = $shown > 0
			/* translators: %s: "43 states". */
			? sprintf( __( ', in %s', 'scouting-memories-discovery' ), $this->cards->counted( $shown, $group_words ) )
			: '';
		/* translators: 1: "1,721 memories", 2: "324 councils", 3: ", in 43 states" or nothing. */
		$page->list_summary = sprintf( __( '%1$s from %2$s%3$s.', 'scouting-memories-discovery' ), $this->cards->memories_label( $tally->total ), $this->cards->counted( $tally->with_memories(), $words ), $in );
	}

	/** The one name a group shows, when it shows exactly one; null otherwise. */
	private function only_name( NameGroup $group, CollectionDefinition $collection ): ?EntityReference {
		$shown = array();
		foreach ( $group->records as $name ) {
			if ( $name->memory_count > 0 || $collection->show_when_empty ) {
				$shown[] = $name;
				if ( count( $shown ) > 1 ) {
					return null;
				}
			}
		}
		// A group that hides names with nothing saved still offers them on its own page.
		if ( 1 !== count( $shown ) || ( ! $collection->show_when_empty && $group->total() > 1 ) ) {
			return null;
		}
		return $shown[0];
	}

	private function group_url( CollectionDefinition $collection, Grouping $way, NameGroup $group ): string {
		return CollectionDefinition::GROUP_STATE === $way->method()
			? $this->urls->state( $collection->id, $group->slug )
			: $this->urls->group( $collection->id, $group->slug );
	}

	/** Given a name, the name of its state: for the small line of a card in a search of every state. */
	private function state_names( Grouping $way, NameTally $tally ): callable {
		$state_of = array();
		foreach ( $way->groups( $tally->names ) as $group ) {
			foreach ( $group->unknown ? array() : $group->records as $name ) {
				$state_of[ $name->source_entry_id ] = $group->label;
			}
		}
		return static fn( EntityReference $name ): string => $state_of[ $name->source_entry_id ] ?? '';
	}
}
