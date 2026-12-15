<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * The seven ways a collection's page can be shown (shared contract, section 5.8).
 *
 * One job: know the seven values, which kind of collection each one goes with, and the mode
 * a collection has when nobody chose one. A person chooses the mode for each collection;
 * no mode is tied to one list of names or one taxonomy.
 */
final class Presentation {

	/** The collections under it, as cards. */
	public const NAVIGATION_GRID = 'navigation_grid';

	/** Groups as cards (the states that have memories); a group opens the names in it. */
	public const GROUPED_DIRECTORY = 'grouped_directory';

	/** One subject: its description, the collections under it, the six category cards. */
	public const HISTORICAL_ENTITY = 'historical_entity';

	/** The editions of an event as cards. */
	public const EVENT_SERIES = 'event_series';

	/** The memories that meet its conditions, in pages. */
	public const CONTENT_LISTING = 'content_listing';

	/** A complete list of names by letter. Never for a collection with no parent. */
	public const ALPHABETICAL_DIRECTORY = 'alphabetical_directory';

	/** The collections under it as cards, then the memories that meet its own conditions. */
	public const MIXED_COLLECTION = 'mixed_collection';

	/** @return string[] In the order a person reads them. */
	public static function all(): array {
		return array(
			self::NAVIGATION_GRID,
			self::GROUPED_DIRECTORY,
			self::HISTORICAL_ENTITY,
			self::EVENT_SERIES,
			self::CONTENT_LISTING,
			self::ALPHABETICAL_DIRECTORY,
			self::MIXED_COLLECTION,
		);
	}

	public static function is_valid( string $mode ): bool {
		return in_array( $mode, self::all(), true );
	}

	/** True for the two modes that list names (councils, camps, lodges, states, subjects). */
	public static function lists_names( string $mode ): bool {
		return self::GROUPED_DIRECTORY === $mode || self::ALPHABETICAL_DIRECTORY === $mode;
	}

	/** True for the modes whose own page finds memories by terms or by a hand-picked list. */
	public static function lists_memories( string $mode ): bool {
		return in_array( $mode, array( self::HISTORICAL_ENTITY, self::CONTENT_LISTING, self::MIXED_COLLECTION ), true );
	}

	/**
	 * The mode of a collection saved before the setting existed (contract 5.8).
	 *
	 * @param bool $grouped A list of lodges, camps or councils: it opens by group.
	 */
	public static function of_type( string $type, bool $grouped = true ): string {
		switch ( $type ) {
			case CollectionType::ENTITY_DIRECTORY:
				return $grouped ? self::GROUPED_DIRECTORY : self::ALPHABETICAL_DIRECTORY;
			case CollectionType::TERM_DIRECTORY:
				return self::EVENT_SERIES;
			case CollectionType::TAXONOMY:
			case CollectionType::CURATED:
				return self::CONTENT_LISTING;
			default:
				return self::NAVIGATION_GRID;
		}
	}

	/**
	 * The kind of collection a mode is stored with.
	 *
	 * @param string $source       Where the names come from: council, camp, lodge, state or subject.
	 * @param bool   $hand_picked  The memories were picked one by one.
	 */
	public static function type_for( string $mode, string $source, bool $hand_picked ): string {
		switch ( $mode ) {
			case self::GROUPED_DIRECTORY:
			case self::ALPHABETICAL_DIRECTORY:
				return CollectionDefinition::SOURCE_SUBJECT === $source ? CollectionType::TERM_DIRECTORY : CollectionType::ENTITY_DIRECTORY;
			case self::EVENT_SERIES:
				return CollectionType::TERM_DIRECTORY;
			case self::HISTORICAL_ENTITY:
				return CollectionType::TAXONOMY;
			case self::CONTENT_LISTING:
			case self::MIXED_COLLECTION:
				return $hand_picked ? CollectionType::CURATED : CollectionType::TAXONOMY;
			default:
				return CollectionType::NAVIGATION;
		}
	}
}
