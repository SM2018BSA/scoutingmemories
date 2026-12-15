<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * One collection as the administrator set it up.
 *
 * One job: hold a collection's settings in a checked, unchangeable form. Whatever is stored,
 * what comes out of from_array() is safe to use: an unknown kind becomes a plain group of
 * cards, numbers are kept inside their limits, and lists hold only whole numbers.
 */
final class CollectionDefinition {

	public const MATCH_ANY = 'match_any';
	public const MATCH_ALL = 'match_all';

	public const ORDER_NEWEST       = 'newest_published';
	public const ORDER_OLDEST       = 'oldest_published';
	public const ORDER_ALPHABETICAL = 'alphabetical';

	public const PER_PAGE_DEFAULT = 12;
	public const PER_PAGE_MIN     = 6;
	public const PER_PAGE_MAX     = 48;

	/** The most hand-picked memories one collection may hold (keeps the query short). */
	public const CURATED_MAX = 200;

	/** The two groups of cards an administrator can place on a page with a shortcode. */
	public const HOME_PRIMARY   = 'primary';
	public const HOME_SECONDARY = 'secondary';

	/** Where a list's names come from, besides lodge, camp, council and state: approved subjects. */
	public const SOURCE_SUBJECT = 'subject';

	/** The ways names can be put in groups. A site offers only the ones it holds the fact for. */
	public const GROUP_STATE  = 'state';
	public const GROUP_PERIOD = 'period';
	public const GROUP_ACTIVE = 'active_status';
	public const GROUP_SERIES = 'event_series';

	public const GROUPS_BY_NAME   = 'name';
	public const GROUPS_BY_COUNT  = 'count';
	public const GROUPS_BY_OLDEST = 'oldest';
	public const GROUPS_BY_HAND   = 'manual';

	/** The most "only memories that have" rows one collection holds. */
	public const CONDITIONS_MAX = 3;

	/** @return string[] */
	public static function group_methods(): array {
		return array( self::GROUP_STATE, self::GROUP_PERIOD, self::GROUP_ACTIVE, self::GROUP_SERIES );
	}

	/** @return string[] */
	public static function group_orders(): array {
		return array( self::GROUPS_BY_NAME, self::GROUPS_BY_COUNT, self::GROUPS_BY_OLDEST, self::GROUPS_BY_HAND );
	}

	/**
	 * @param array<string,int[]> $terms            Chosen terms: taxonomy => term ids.
	 * @param int[]               $curated_post_ids Hand-picked memories.
	 * @param string              $parent_taxonomy  A list of terms: the taxonomy they come from ('' when none is chosen).
	 * @param int                 $parent_term_id   A list of terms: the term they sit under (0 = the taxonomy's top level).
	 * @param bool                $hide_empty_terms A list of terms: leave out the ones with no memories.
	 * @param string              $home_group       'primary', 'secondary' or '' (in neither group).
	 * @param bool                $by_state         A list of lodges, camps or councils: open it by state.
	 * @param bool                $hide_without_memories A list of lodges, camps or councils: leave out the ones with no memories.
	 * @param string              $presentation     How the page is shown: one of the seven modes (Presentation).
	 * @param string              $source           Where the names come from: lodge, camp, council, state, subject, or ''.
	 * @param string              $group_by         The chosen way to group the names ('' = the first one the site offers).
	 * @param string              $group_order      name, count, oldest or manual.
	 * @param string[]            $group_manual     "By hand": the groups' names in the order wanted.
	 * @param bool                $show_when_empty  Show the collection, and what is in it, even with no memories.
	 * @param array<int,array{taxonomy:string,term_id:int,term_ids:int[],has:bool}> $conditions "Only memories that have": term_id 0 = any term of the taxonomy.
	 * @param bool                $featured         First in its grid.
	 * @param bool                $directory_link   Link to the complete A to Z list in the General Index.
	 * @param bool                $search_box       A search box for a name.
	 */
	private function __construct(
		public readonly int $id,
		public readonly int $parent_id,
		public readonly string $title,
		public readonly string $type,
		public readonly string $entity_type,
		public readonly array $terms,
		public readonly string $match_mode,
		public readonly array $curated_post_ids,
		public readonly bool $inherit_parent,
		public readonly bool $show_categories,
		public readonly bool $show_count,
		public readonly int $per_page,
		public readonly string $order,
		public readonly string $subtitle,
		public readonly string $button_label,
		public readonly string $parent_taxonomy = '',
		public readonly int $parent_term_id = 0,
		public readonly bool $hide_empty_terms = true,
		public readonly string $home_group = '',
		public readonly bool $by_state = true,
		public readonly bool $hide_without_memories = true,
		public readonly string $presentation = Presentation::NAVIGATION_GRID,
		public readonly string $source = '',
		public readonly string $group_by = '',
		public readonly string $group_order = self::GROUPS_BY_NAME,
		public readonly array $group_manual = array(),
		public readonly bool $show_when_empty = false,
		public readonly array $conditions = array(),
		public readonly bool $featured = false,
		public readonly bool $directory_link = false,
		public readonly bool $search_box = false
	) {}

	/**
	 * @param array<string,mixed> $raw          The stored values, by setting name.
	 * @param string[]            $entity_types The entity types the site knows.
	 */
	public static function from_array( array $raw, array $entity_types ): self {
		$type = (string) ( $raw['type'] ?? '' );
		if ( ! CollectionType::is_valid( $type ) ) {
			$type = CollectionType::NAVIGATION;
		}

		$curated   = array_slice( self::whole_numbers( (array) ( $raw['curated_post_ids'] ?? array() ) ), 0, self::CURATED_MAX );
		$parent_id = max( 0, (int) ( $raw['parent_id'] ?? 0 ) );

		// Where the names come from: the newer setting, or the older "List of" of a list of
		// lodges, camps or councils. A list of subjects has subjects.
		$source = (string) ( $raw['source'] ?? '' );
		if ( self::SOURCE_SUBJECT !== $source && ! in_array( $source, $entity_types, true ) ) {
			$source = (string) ( $raw['entity_type'] ?? '' );
			if ( ! in_array( $source, $entity_types, true ) ) {
				$source = CollectionType::TERM_DIRECTORY === $type ? self::SOURCE_SUBJECT : '';
			}
		}

		// How the page is shown. A chosen mode decides the kind; with none chosen (a collection
		// saved before the setting existed) the kind decides the mode.
		$presentation = (string) ( $raw['presentation'] ?? '' );
		if ( Presentation::is_valid( $presentation ) ) {
			// A list of names with nowhere to take names from is a plain group of cards.
			if ( Presentation::lists_names( $presentation ) && '' === $source ) {
				$presentation = Presentation::NAVIGATION_GRID;
			}
			$picked_by_hand = ! (array) ( $raw['terms'] ?? array() ) && ( $curated || CollectionType::CURATED === $type );
			$type           = Presentation::type_for( $presentation, $source, $picked_by_hand );
		} else {
			if ( CollectionType::ENTITY_DIRECTORY === $type && ( '' === $source || self::SOURCE_SUBJECT === $source ) ) {
				// A list with no (or an unknown) record type has nothing to list: it is a plain group.
				$type = CollectionType::NAVIGATION;
			}
			$presentation = Presentation::of_type( $type, self::flag( $raw['by_state'] ?? null, true ) );
		}
		// A card on the Explore page is never an A to Z list: it opens its names in groups.
		if ( 0 === $parent_id && Presentation::ALPHABETICAL_DIRECTORY === $presentation ) {
			$presentation = Presentation::GROUPED_DIRECTORY;
		}

		$entity_type = CollectionType::ENTITY_DIRECTORY === $type ? $source : '';

		// "When it has no memories". Nothing stored: the older "leave out" switch of the kind.
		$when_empty = (string) ( $raw['when_empty'] ?? '' );
		if ( 'show' === $when_empty || 'hide' === $when_empty ) {
			$show_when_empty = 'show' === $when_empty;
		} elseif ( CollectionType::ENTITY_DIRECTORY === $type ) {
			$show_when_empty = ! self::flag( $raw['hide_without_memories'] ?? null, true );
		} elseif ( CollectionType::TERM_DIRECTORY === $type ) {
			$show_when_empty = ! self::flag( $raw['hide_empty_terms'] ?? null, true );
		} else {
			$show_when_empty = false;
		}

		$group_by    = (string) ( $raw['group_by'] ?? '' );
		$group_order = (string) ( $raw['group_order'] ?? '' );

		$conditions = array();
		foreach ( (array) ( $raw['conditions'] ?? array() ) as $row ) {
			$taxonomy = is_array( $row ) && is_string( $row['taxonomy'] ?? null ) ? $row['taxonomy'] : '';
			if ( '' !== $taxonomy && count( $conditions ) < self::CONDITIONS_MAX ) {
				$conditions[] = array(
					'taxonomy' => $taxonomy,
					'term_id'  => max( 0, (int) ( $row['term_id'] ?? 0 ) ),
					// Every term that stands for the same name (a state has two); empty = the one above.
					'term_ids' => self::whole_numbers( (array) ( $row['term_ids'] ?? array() ) ),
					'has'      => ! empty( $row['has'] ),
				);
			}
		}

		$group_manual = array();
		foreach ( (array) ( $raw['group_manual'] ?? array() ) as $line ) {
			$line = is_scalar( $line ) ? trim( (string) $line ) : '';
			if ( '' !== $line ) {
				$group_manual[] = $line;
			}
		}

		$terms = array();
		foreach ( (array) ( $raw['terms'] ?? array() ) as $taxonomy => $ids ) {
			$ids = self::whole_numbers( (array) $ids );
			if ( is_string( $taxonomy ) && '' !== $taxonomy && $ids ) {
				$terms[ $taxonomy ] = $ids;
			}
		}

		// A list of terms keeps its place (taxonomy + the term the list sits under). With
		// none chosen yet it stays a list of terms that has nothing to show.
		$parent_taxonomy = '';
		$parent_term_id  = 0;
		$parent          = $raw['parent_term'] ?? null;
		if ( CollectionType::TERM_DIRECTORY === $type && is_array( $parent ) && is_string( $parent['taxonomy'] ?? null ) && '' !== $parent['taxonomy'] ) {
			$parent_taxonomy = $parent['taxonomy'];
			$parent_term_id  = max( 0, (int) ( $parent['term_id'] ?? 0 ) );
		}

		$match_mode = (string) ( $raw['match_mode'] ?? '' );
		$order      = (string) ( $raw['order'] ?? '' );
		$per_page   = (int) ( $raw['per_page'] ?? 0 );
		$home_group = (string) ( $raw['home_group'] ?? '' );

		return new self(
			max( 0, (int) ( $raw['id'] ?? 0 ) ),
			$parent_id,
			trim( (string) ( $raw['title'] ?? '' ) ),
			$type,
			$entity_type,
			$terms,
			self::MATCH_ALL === $match_mode ? self::MATCH_ALL : self::MATCH_ANY,
			$curated,
			self::flag( $raw['inherit_parent'] ?? null, true ),
			self::flag( $raw['show_categories'] ?? null, true ),
			self::flag( $raw['show_count'] ?? null, true ),
			$per_page > 0 ? min( self::PER_PAGE_MAX, max( self::PER_PAGE_MIN, $per_page ) ) : self::PER_PAGE_DEFAULT,
			in_array( $order, array( self::ORDER_OLDEST, self::ORDER_ALPHABETICAL ), true ) ? $order : self::ORDER_NEWEST,
			trim( (string) ( $raw['subtitle'] ?? '' ) ),
			trim( (string) ( $raw['button_label'] ?? '' ) ),
			$parent_taxonomy,
			$parent_term_id,
			! $show_when_empty,
			in_array( $home_group, array( self::HOME_PRIMARY, self::HOME_SECONDARY ), true ) ? $home_group : '',
			Presentation::GROUPED_DIRECTORY === $presentation,
			! $show_when_empty,
			$presentation,
			$source,
			in_array( $group_by, self::group_methods(), true ) ? $group_by : '',
			in_array( $group_order, self::group_orders(), true ) ? $group_order : self::GROUPS_BY_NAME,
			$group_manual,
			$show_when_empty,
			$conditions,
			self::flag( $raw['featured'] ?? null, false ),
			self::flag( $raw['directory_link'] ?? null, false ),
			// A list of lodges, camps or councils saved before the setting existed keeps its box.
			self::flag( $raw['search_box'] ?? null, CollectionType::ENTITY_DIRECTORY === $type )
		);
	}

	public function is_entity_directory(): bool {
		return CollectionType::ENTITY_DIRECTORY === $this->type;
	}

	public function is_term_directory(): bool {
		return CollectionType::TERM_DIRECTORY === $this->type;
	}

	/** True when the page lists names taken from the subjects (a list of terms). */
	public function names_are_subjects(): bool {
		return self::SOURCE_SUBJECT === $this->source;
	}

	public function is( string $presentation ): bool {
		return $presentation === $this->presentation;
	}

	/** True for the kinds whose own page lists memories. */
	public function lists_memories(): bool {
		return CollectionType::TAXONOMY === $this->type || CollectionType::CURATED === $this->type;
	}

	/** True when the collection has what it needs to find memories (terms or picked memories). */
	/** At least one "only memories that have" row says "has": memories can be found by it. */
	public function has_condition_to_find_by(): bool {
		foreach ( $this->conditions as $condition ) {
			if ( $condition['has'] ) {
				return true;
			}
		}
		return false;
	}

	public function has_source(): bool {
		if ( CollectionType::TAXONOMY === $this->type ) {
			// Chosen categories or subjects, or nothing but "only memories that have" rows:
			// such a collection lists the memories that meet its conditions.
			return array() !== $this->terms || $this->has_condition_to_find_by();
		}
		if ( CollectionType::CURATED === $this->type ) {
			return array() !== $this->curated_post_ids || $this->has_condition_to_find_by();
		}
		if ( CollectionType::TERM_DIRECTORY === $this->type ) {
			return '' !== $this->parent_taxonomy;
		}
		return $this->is_entity_directory();
	}

	/**
	 * @param array<int|string,mixed> $values
	 * @return int[] Whole numbers above zero, each once.
	 */
	private static function whole_numbers( array $values ): array {
		$numbers = array();
		foreach ( $values as $value ) {
			if ( is_scalar( $value ) && (int) $value > 0 ) {
				$numbers[ (int) $value ] = (int) $value;
			}
		}
		return array_values( $numbers );
	}

	/** A stored yes/no; nothing stored yet means the default. */
	private static function flag( mixed $value, bool $fallback ): bool {
		if ( null === $value || '' === $value ) {
			return $fallback;
		}
		return in_array( $value, array( true, 1, '1', 'true', 'yes' ), true );
	}
}
