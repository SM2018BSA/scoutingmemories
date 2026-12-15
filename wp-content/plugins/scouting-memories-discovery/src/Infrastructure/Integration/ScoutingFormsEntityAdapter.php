<?php
namespace ScoutingMemories\Discovery\Infrastructure\Integration;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\StateReference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lodges, camps and councils from the Scouting Forms index.
 *
 * One job: read the index through Scouting Forms' own read-only repository and hand each
 * record over as an EntityReference. The record's id is the entry's id. Its memories are
 * found through the tag spelled exactly like the record's slug (how the site has always
 * tagged them): never through the name a person reads, and never by assuming a term's id
 * equals an entry's id. A record without such a tag simply has no memories yet; no tag is
 * ever created for it. Each list is read once per page view and nothing is stored.
 *
 * The states come from the same index. A lodge names one council; a camp names one or, in a
 * few records, several: every one of them counts when a council's camps are asked for.
 */
final class ScoutingFormsEntityAdapter implements EntityProvider {

	private const REPOSITORY = '\\ScoutingMemories\\Forms\\Models\\ArchiveRepository';

	/** The repository method that lists each type. */
	private const METHODS = array(
		'lodge'   => 'getLodges',
		'camp'    => 'getCamps',
		'council' => 'getCouncils',
	);

	/** The states are names too: read with getStates, tagged in the taxonomy "state". */
	private const STATE = 'state';

	/** @var array<string,array<int,EntityReference>> Records by type, then by entry id. */
	private array $loaded = array();

	/** @var StateReference[]|null The states by name, once read. */
	private ?array $states = null;

	public function supports( string $entity_type ): bool {
		if ( self::STATE === $entity_type ) {
			return in_array( self::STATE, Config::entity_type_names(), true )
				&& taxonomy_exists( self::STATE )
				&& is_callable( array( self::REPOSITORY, 'getStates' ) );
		}
		return isset( self::METHODS[ $entity_type ] )
			&& in_array( $entity_type, Config::entity_type_names(), true )
			&& taxonomy_exists( $entity_type )
			&& is_callable( array( self::REPOSITORY, self::METHODS[ $entity_type ] ) );
	}

	public function all( string $entity_type ): array {
		return array_values( $this->by_id( $entity_type ) );
	}

	public function find( string $entity_type, int $source_entry_id ): ?EntityReference {
		return $source_entry_id > 0 ? ( $this->by_id( $entity_type )[ $source_entry_id ] ?? null ) : null;
	}

	public function by_term( string $entity_type, int $term_id ): ?EntityReference {
		foreach ( $term_id > 0 ? $this->by_id( $entity_type ) : array() as $entity ) {
			if ( in_array( $term_id, $entity->terms(), true ) ) {
				return $entity;
			}
		}
		return null;
	}

	public function associations( EntityReference $entity ): array {
		$found = array();

		$council_id = (int) ( $entity->parent_entry_ids['council'] ?? 0 );
		$council    = $council_id ? $this->find( 'council', $council_id ) : null;
		if ( $council ) {
			$found[ __( 'Council', 'scouting-memories-discovery' ) ] = $council->display_name;
		}

		$state_id = $entity->state_id();
		foreach ( $state_id ? $this->states() : array() as $state ) {
			if ( $state->entry_id === $state_id ) {
				$found[ __( 'State', 'scouting-memories-discovery' ) ] = $state->name;
				break;
			}
		}
		return $found;
	}

	public function states(): array {
		if ( null !== $this->states ) {
			return $this->states;
		}
		$this->states = array();
		if ( ! is_callable( array( self::REPOSITORY, 'getStates' ) ) ) {
			return $this->states;
		}
		foreach ( (array) call_user_func( array( self::REPOSITORY, 'getStates' ) ) as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$name = trim( (string) ( $row['name'] ?? '' ) );
			$slug = sanitize_title( $name );
			if ( $id > 0 && '' !== $name && '' !== $slug ) {
				$this->states[] = new StateReference( $id, $name, $slug );
			}
		}
		usort( $this->states, static fn( StateReference $a, StateReference $b ): int => strnatcasecmp( $a->name, $b->name ) );
		return $this->states;
	}

	public function of_council( string $entity_type, int $council_entry_id ): array {
		$found = array();
		foreach ( $council_entry_id > 0 ? $this->by_id( $entity_type ) : array() as $entity ) {
			if ( in_array( $council_entry_id, $entity->council_entry_ids, true ) ) {
				$found[] = $entity;
			}
		}
		return $found;
	}

	/** @return array<int,EntityReference> */
	private function by_id( string $entity_type ): array {
		if ( isset( $this->loaded[ $entity_type ] ) ) {
			return $this->loaded[ $entity_type ];
		}
		$this->loaded[ $entity_type ] = array();
		if ( ! $this->supports( $entity_type ) ) {
			return array();
		}

		if ( self::STATE === $entity_type ) {
			$this->loaded[ $entity_type ] = $this->states_as_records();
			return $this->loaded[ $entity_type ];
		}

		$tags = $this->tags_by_name( $entity_type );
		foreach ( (array) call_user_func( array( self::REPOSITORY, self::METHODS[ $entity_type ] ) ) as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$name = trim( (string) ( $row['display_name'] ?? $row['name'] ?? '' ) );
			if ( $id < 1 || '' === $name ) {
				continue;
			}
			$slug     = trim( (string) ( $row['slug'] ?? '' ) );
			$tag      = '' !== $slug ? ( $tags[ $slug ] ?? null ) : null;
			$councils = 'council' === $entity_type ? array() : self::entry_ids( $row['council_id'] ?? $row['council_meta'] ?? 0 );

			$this->loaded[ $entity_type ][ $id ] = new EntityReference(
				$entity_type,
				$id,
				$name,
				$slug,
				$tag ? (int) $tag->term_id : null,
				$tag ? (int) $tag->count : 0,
				self::year( $row['start_date'] ?? '' ),
				self::year( $row['end_date'] ?? '' ),
				isset( $row['active'] ) ? 'Yes' === $row['active'] : null,
				array_filter(
					array(
						// One council is "its council"; of several, none is picked as the one.
						'council' => 1 === count( $councils ) ? $councils[0] : 0,
						'state'   => self::entry_id( $row['state_id'] ?? 0 ),
					)
				),
				EntityReference::SOURCE_SCOUTING_FORMS,
				$councils
			);
		}
		return $this->loaded[ $entity_type ];
	}

	/**
	 * The states as records. A memory carries a state as a term named by the state's
	 * two-letter code, or by its entry number; a state may have both. A code that two rows of
	 * the index share (AS, ME) is read for neither: nothing is guessed.
	 *
	 * @return array<int,EntityReference>
	 */
	private function states_as_records(): array {
		$rows  = (array) call_user_func( array( self::REPOSITORY, 'getStates' ) );
		$codes = array();
		foreach ( $rows as $row ) {
			$code           = strtoupper( trim( (string) ( $row['code'] ?? '' ) ) );
			$codes[ $code ] = ( $codes[ $code ] ?? 0 ) + 1;
		}

		$tags    = $this->tags_by_name( self::STATE );
		$records = array();
		foreach ( $rows as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$name = trim( (string) ( $row['name'] ?? '' ) );
			if ( $id < 1 || '' === $name ) {
				continue;
			}
			$code  = strtoupper( trim( (string) ( $row['code'] ?? '' ) ) );
			$found = array();
			if ( isset( $tags[ (string) $id ] ) ) {
				$found[] = $tags[ (string) $id ];
			}
			if ( '' !== $code && 1 === $codes[ $code ] && isset( $tags[ $code ] ) ) {
				$found[] = $tags[ $code ];
			}
			$term_ids = array();
			$count    = 0;
			foreach ( $found as $tag ) {
				$term_ids[] = (int) $tag->term_id;
				$count     += (int) $tag->count;
			}
			$records[ $id ] = new EntityReference(
				self::STATE,
				$id,
				$name,
				$code,
				$term_ids ? $term_ids[0] : null,
				$count,
				null,
				null,
				null,
				array(),
				EntityReference::SOURCE_SCOUTING_FORMS,
				array(),
				$term_ids
			);
		}
		uasort( $records, static fn( EntityReference $a, EntityReference $b ): int => strnatcasecmp( $a->display_name, $b->display_name ) );
		return $records;
	}

	/**
	 * The type's tags by their exact name. WordPress counts only published memories per tag.
	 *
	 * @return array<string,\WP_Term>
	 */
	private function tags_by_name( string $taxonomy ): array {
		$terms = get_terms(
			array(
				'taxonomy'               => $taxonomy,
				'hide_empty'             => false,
				'update_term_meta_cache' => false,
			)
		);
		$tags  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$tags[ (string) $term->name ] = $term;
		}
		return $tags;
	}

	/** A four-digit year, or nothing. */
	private static function year( mixed $value ): ?int {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return preg_match( '/^(1[89]|20)\d\d$/', $value ) ? (int) $value : null;
	}

	/** A single entry id; a stored list of several is not guessed at. */
	private static function entry_id( mixed $value ): int {
		return is_scalar( $value ) && ctype_digit( (string) $value ) ? (int) $value : 0;
	}

	/**
	 * Every entry id in a value: one number, or the list of numbers the index stores when a
	 * camp names several councils. Anything else gives none.
	 *
	 * @return int[] Each id once.
	 */
	private static function entry_ids( mixed $value ): array {
		if ( is_string( $value ) && is_serialized( $value ) ) {
			// A stored list of numbers; no object is ever made from it.
			$value = unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- the index's own stored list, objects refused.
		}
		$ids = array();
		foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
			$id = self::entry_id( $one );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}
}
