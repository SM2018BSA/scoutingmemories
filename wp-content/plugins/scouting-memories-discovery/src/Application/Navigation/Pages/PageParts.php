<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Navigation\Card;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Infrastructure\WordPress\ArchivalCategoryRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The small pieces several page builders share: the six category cards and the sentences
 * said when there is nothing to show.
 */
final class PageParts {

	public function __construct(
		private ArchivalCategoryRepository $categories,
		private CardFactory $cards
	) {}

	/**
	 * @return Card[] One card for each of the six categories found on this site.
	 */
	public function category_cards( string $base_url, ?CollectionQuery $query, int $collection_id ): array {
		$cards = array();
		foreach ( $this->categories->all() as $category ) {
			$cards[] = $this->cards->for_category( $category, $base_url, $query, $collection_id );
		}
		return $cards;
	}

	public function category_heading( ArchivalCategory $category, string $of ): string {
		/* translators: 1: a category such as History, 2: a collection, lodge, camp, council or subject. */
		return sprintf( __( '%1$s: %2$s', 'scouting-memories-discovery' ), $category->label, $of );
	}

	public function nothing_yet(): string {
		return __( 'No historical memories have been published here yet.', 'scouting-memories-discovery' );
	}

	public function being_prepared(): string {
		return __( 'This historical collection is being prepared.', 'scouting-memories-discovery' );
	}
}
