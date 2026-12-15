<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

use ScoutingMemories\Discovery\Application\Navigation\Pages\PageBuilder;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Picks the builder for the way a collection is shown.
 *
 * One job: one builder for each of the seven ways (contract 5.8). A list of names taken
 * from the subjects is drawn by the builder of the lists of subjects, whichever of the two
 * list modes was chosen.
 */
final class PageChooser {

	/**
	 * @param array<string,PageBuilder> $builders By way of showing.
	 */
	public function __construct( private array $builders ) {}

	public function for_collection( CollectionDefinition $collection ): PageBuilder {
		$mode = $collection->presentation;
		if ( Presentation::lists_names( $mode ) && $collection->is_term_directory() ) {
			$mode = Presentation::EVENT_SERIES;
		}
		return $this->builders[ $mode ] ?? $this->builders[ Presentation::NAVIGATION_GRID ];
	}
}
