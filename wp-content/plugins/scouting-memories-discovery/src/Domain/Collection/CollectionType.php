<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * The kinds of collection an administrator can make.
 *
 * One job: the list of kinds, and whether a stored value is one of them.
 */
final class CollectionType {

	/** Shows only the cards placed under it. */
	public const NAVIGATION = 'navigation';

	/** A list of lodges, camps or councils read from the index; each opens its own page. */
	public const ENTITY_DIRECTORY = 'historical_entity_directory';

	/** The memories filed under chosen terms (categories and historical subjects). */
	public const TAXONOMY = 'taxonomy_collection';

	/** The terms under a chosen term as cards (the years under National Jamborees); each opens its own page. */
	public const TERM_DIRECTORY = 'taxonomy_term_directory';

	/** Memories an administrator picked one by one. */
	public const CURATED = 'curated_collection';

	/** @return string[] */
	public static function all(): array {
		return array( self::NAVIGATION, self::ENTITY_DIRECTORY, self::TAXONOMY, self::TERM_DIRECTORY, self::CURATED );
	}

	public static function is_valid( string $type ): bool {
		return in_array( $type, self::all(), true );
	}
}
