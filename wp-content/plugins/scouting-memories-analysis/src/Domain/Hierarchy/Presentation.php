<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How a collection's page would be shown (shared contract, section 5.8).
 *
 * One job: choose the mode from what the collection is, and say it in plain words.
 *   collections under it                              navigation_grid
 *   names, in groups                                  grouped_directory
 *   the editions of an approved event                 event_series
 *   one name or one subject                           historical_entity
 *   memories that meet conditions                     content_listing
 *   collections under it and memories of its own      mixed_collection
 * A complete A to Z list is never chosen: those lists live in the General Index.
 */
final class Presentation {

	public const NAVIGATION_GRID   = 'navigation_grid';
	public const GROUPED_DIRECTORY = 'grouped_directory';
	public const HISTORICAL_ENTITY = 'historical_entity';
	public const EVENT_SERIES      = 'event_series';
	public const CONTENT_LISTING   = 'content_listing';
	public const ALPHABETICAL      = 'alphabetical_directory';
	public const MIXED_COLLECTION  = 'mixed_collection';

	/** What a line is, for choosing its mode. */
	public const IS_CARD    = 'card';    // A card that only leads to the collections under it.
	public const IS_NAMES   = 'names';   // The councils, camps or lodges that have memories.
	public const IS_GROUPS  = 'groups';  // Those names, in groups.
	public const IS_SERIES  = 'series';  // An approved event and its approved editions.
	public const IS_ONE     = 'one';     // One name or one subject.
	public const IS_LISTING = 'listing'; // Memories that meet conditions.

	/**
	 * @param string $what          One of the IS_ words.
	 * @param bool   $has_children  Recommended collections sit under it.
	 * @param bool   $has_grouping  Its names can be put in at least two groups.
	 * @param bool   $own_memories  It lists memories of its own as well as its collections.
	 */
	public static function choose( string $what, bool $has_children, bool $has_grouping, bool $own_memories = false ): string {
		if ( self::IS_SERIES === $what ) {
			return self::EVENT_SERIES;
		}
		if ( self::IS_GROUPS === $what ) {
			return self::GROUPED_DIRECTORY;
		}
		if ( $has_children ) {
			return $own_memories || self::IS_LISTING === $what ? self::MIXED_COLLECTION : self::NAVIGATION_GRID;
		}
		if ( self::IS_NAMES === $what ) {
			return $has_grouping ? self::GROUPED_DIRECTORY : self::CONTENT_LISTING;
		}
		if ( self::IS_ONE === $what ) {
			return self::HISTORICAL_ENTITY;
		}
		return self::CONTENT_LISTING;
	}

	/** @return array<string,string> Mode => its name on the screen. */
	public static function labels(): array {
		return array(
			self::NAVIGATION_GRID   => 'Cards for the collections under it',
			self::GROUPED_DIRECTORY => 'Names in groups',
			self::HISTORICAL_ENTITY => 'The page of one name or subject',
			self::EVENT_SERIES      => 'The editions of an event',
			self::CONTENT_LISTING   => 'A list of memories',
			self::ALPHABETICAL      => 'A complete A to Z list',
			self::MIXED_COLLECTION  => 'Cards, then a list of memories',
		);
	}

	/** One plain sentence on what a visitor would see. */
	public static function in_words( string $mode ): string {
		$words = array(
			self::NAVIGATION_GRID   => 'The page shows a card for each collection under it. It lists no memories itself.',
			self::GROUPED_DIRECTORY => 'The page shows the groups that have memories as cards. A group opens the names in it that have memories.',
			self::HISTORICAL_ENTITY => 'The page is about this one name: what it is, the collections that belong to it, and a card for each archival category that has memories.',
			self::EVENT_SERIES      => 'The page shows each edition of the event as a card. Only editions that are approved subjects are shown.',
			self::CONTENT_LISTING   => 'The page lists the memories that meet its conditions, in pages, as the memory cards the site already has.',
			self::ALPHABETICAL      => 'The page is a complete A to Z list of names. Such lists belong in the General Index.',
			self::MIXED_COLLECTION  => 'The page shows a card for each collection under it, then the memories that meet its own conditions.',
		);
		return $words[ $mode ] ?? '';
	}

	/** True for a mode a person may choose for a recommendation of their own; a main card never gets the A to Z list. */
	public static function is_allowed( string $mode, bool $is_primary ): bool {
		return isset( self::labels()[ $mode ] ) && ! ( $is_primary && self::ALPHABETICAL === $mode );
	}

	/** The older "collection_type" a mode stands for (contract 5.8). */
	public static function collection_type( string $mode, bool $lists_subjects ): string {
		switch ( $mode ) {
			case self::NAVIGATION_GRID:
				return 'navigation';
			case self::GROUPED_DIRECTORY:
			case self::ALPHABETICAL:
				return 'historical_entity_directory';
			case self::EVENT_SERIES:
				return 'taxonomy_term_directory';
		}
		return $lists_subjects ? 'taxonomy_collection' : 'curated_collection';
	}
}
