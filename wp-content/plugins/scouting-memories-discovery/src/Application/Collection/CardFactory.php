<?php
namespace ScoutingMemories\Discovery\Application\Collection;

use ScoutingMemories\Discovery\Application\Directory\MemberCounts;
use ScoutingMemories\Discovery\Application\Navigation\Card;
use ScoutingMemories\Discovery\Application\Subject\TermListService;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;
use ScoutingMemories\Discovery\Domain\Text\PlainText;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes cards.
 *
 * One job: build the Card for a collection, for a group of names (a state, a decade), for a
 * lodge, camp or council, for a term, and for one of the six categories. Every number on a
 * card is a number of distinct published, publicly readable memories: never a number of
 * names on record. A collection with no public memory gets no card unless it is set to
 * "Show this even while it is empty".
 */
final class CardFactory {

	public function __construct(
		private CollectionRepository $collections,
		private CollectionQueryService $queries,
		private CountService $counts,
		private EntityProvider $entities,
		private CollectionUrls $urls,
		private SubjectTermProvider $subjects,
		private TermListService $term_lists,
		private MemberCounts $members
	) {}

	/**
	 * The cards of the published collections placed under a parent (0 = the Explore page).
	 *
	 * @return Card[]
	 */
	public function for_children( int $parent_id ): array {
		return $this->for_posts( $this->shown( $this->collections->published_children( $parent_id ) ) );
	}

	/**
	 * The one collection a visitor would find under this one, when there is exactly one and
	 * the collection has nothing else of its own to show: the step narrows nothing, so links
	 * and the address itself pass it over. Null otherwise.
	 */
	public function only_child( \WP_Post $post ): ?\WP_Post {
		$definition = $this->collections->from_post( $post );
		if ( ! $definition || ! $definition->is( Presentation::NAVIGATION_GRID ) ) {
			return null;
		}
		$children = $this->shown( $this->collections->published_children( (int) $post->ID ) );
		return 1 === count( $children ) ? $children[0] : null;
	}

	/**
	 * The cards of the published collections an administrator placed in a group.
	 *
	 * @return Card[]
	 */
	public function for_group( string $group ): array {
		return $this->for_posts( $this->shown( $this->collections->published_in_group( $group ) ) );
	}

	public function for_collection( \WP_Post $post ): ?Card {
		$definition = $this->collections->from_post( $post );
		if ( ! $definition ) {
			return null;
		}

		// A collection with a single collection under it links straight through to that one.
		$target = $post;
		for ( $depth = 0; $depth < CollectionRepository::MAX_DEPTH; $depth++ ) {
			$only = $this->only_child( $target );
			if ( ! $only ) {
				break;
			}
			$target = $only;
		}

		$card = new Card(
			$definition->title,
			$this->urls->collection( (int) $target->ID ),
			$definition->subtitle,
			// The card text as plain text; the card's template escapes it when it prints it.
			PlainText::lines( $post->post_excerpt ),
			$definition->show_count ? $this->memories_label( $this->members->of_collection( $post ) ) : '',
			'' !== $definition->button_label ? $definition->button_label : __( 'Explore', 'scouting-memories-discovery' ),
			(int) get_post_thumbnail_id( $post ),
			true
		);

		/**
		 * A collection's card, before it is drawn (shared contract, section 8).
		 *
		 * @param Card                 $card       The card.
		 * @param \WP_Post             $post       The collection.
		 * @param CollectionDefinition $definition The collection's checked settings.
		 */
		$filtered = apply_filters( 'sm_discovery_card_view_model', $card, $post, $definition );

		return $filtered instanceof Card ? $filtered : $card;
	}

	/**
	 * A lodge's, camp's or council's card.
	 *
	 * @param string $state_name Given: the small line also names the record's state ("Texas · 1937 – 2023").
	 */
	public function for_entity( int $collection_id, EntityReference $entity, string $state_name = '' ): Card {
		return new Card(
			$entity->display_name,
			$this->urls->entity( $collection_id, $entity ),
			implode( ' · ', array_filter( array( $state_name, $entity->years() ) ) ),
			'',
			$this->memories_label( $entity->memory_count )
		);
	}

	/**
	 * The card of a group of names (a state, a decade): its name, how many memories it opens,
	 * and, on the small line, how many names with memories those come from ("15 councils").
	 */
	public function for_name_group( string $name, string $url, int $memories, string $names_label = '' ): Card {
		return new Card( $name, $url, $names_label, '', $this->memories_label( $memories ) );
	}

	/**
	 * A number with its word: "324 councils", "1 council".
	 *
	 * @param array{one:string,many:string} $words
	 */
	public function counted( int $count, array $words ): string {
		return number_format_i18n( $count ) . ' ' . ( 1 === $count ? $words['one'] : $words['many'] );
	}

	/** A term's card. With no memories under the term the card is shown but leads nowhere. */
	public function for_term( int $collection_id, SubjectTerm $term, int $count ): Card {
		return new Card(
			$term->name,
			$count > 0 ? $this->urls->term( $collection_id, $term ) : '',
			'',
			'',
			$this->memories_label( $count )
		);
	}

	/**
	 * One of the six category cards. With nothing in the category the card is shown but
	 * leads nowhere.
	 *
	 * @param CollectionQuery|null $query         The memories of the page the card sits on (null: none can exist yet).
	 * @param int                  $collection_id The collection the page belongs to (its count is remembered there).
	 */
	public function for_category( ArchivalCategory $category, string $base_url, ?CollectionQuery $query, int $collection_id = 0 ): Card {
		$count = $query ? $this->counts->of( $this->queries->in_category( $query, $category ), $collection_id ) : 0;

		return new Card(
			$category->label,
			$count > 0 ? $this->urls->category( $base_url, $category ) : '',
			'',
			'',
			$this->memories_label( $count )
		);
	}

	public function memories_label( int $count ): string {
		if ( $count < 1 ) {
			return __( 'No memories yet', 'scouting-memories-discovery' );
		}
		/* translators: %s: a number. */
		return sprintf( _n( '%s memory', '%s memories', $count, 'scouting-memories-discovery' ), number_format_i18n( $count ) );
	}

	/**
	 * @param \WP_Post[] $posts
	 * @return Card[]
	 */
	private function for_posts( array $posts ): array {
		$cards = array();
		foreach ( $posts as $post ) {
			$card = $this->for_collection( $post );
			if ( $card ) {
				$cards[] = $card;
			}
		}
		return $cards;
	}

	/**
	 * The collections a visitor is shown: those with at least one public memory, and those
	 * set to "Show this even while it is empty". A collection left out keeps its address.
	 *
	 * @param \WP_Post[] $posts
	 * @return \WP_Post[]
	 */
	private function shown( array $posts ): array {
		$shown = array();
		foreach ( $posts as $post ) {
			$definition = $this->collections->from_post( $post );
			if ( $definition && ( $definition->show_when_empty || $this->members->of_collection( $post ) > 0 ) ) {
				$shown[] = array( $definition->featured ? 0 : 1, count( $shown ), $post );
			}
		}
		// A featured collection comes first in its grid; the others keep the order of the tree.
		usort( $shown, static fn( array $a, array $b ): int => ( $a[0] <=> $b[0] ) ?: ( $a[1] <=> $b[1] ) );
		return array_column( $shown, 2 );
	}
}
