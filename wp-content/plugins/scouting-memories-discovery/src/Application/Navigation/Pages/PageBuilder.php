<?php
namespace ScoutingMemories\Discovery\Application\Navigation\Pages;

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Application\Navigation\PageRequest;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fills the first page of a collection for one way of showing it.
 *
 * Each of the seven ways (contract 5.8) has its own builder. A builder is given the page
 * with its trail of links up to the collection above it, and writes the rest.
 */
interface PageBuilder {

	/**
	 * @param CollectionDefinition[] $ancestors The collections above this one, top first.
	 * @return bool False when there is no such page ("page not found").
	 */
	public function build( LandingPage $page, array $ancestors, PageRequest $request ): bool;
}
