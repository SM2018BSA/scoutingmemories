<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The collections of the Scouting Memories Discovery plugin, when it offers them.
 *
 * One job: read through the contract's hook "sm_discovery_api" (section 6.2): the
 * published collections, so a candidate can be compared with the cards that already exist,
 * and how many public memories a source would list today. When the hook gives nothing,
 * there is simply nothing to compare with.
 */
final class DiscoveryCollections {

	/** @var array<int,string>|null|false Collection number => its state in WordPress; false until asked. */
	private $statuses = false;

	/** @var array<int,array<string,mixed>> Collection number => its source (contract 5.6), read with the states. */
	private array $sources = array();

	public function __construct( private ContractApi $api ) {}

	/** "on", "off" or "version". */
	public function state(): string {
		return $this->api->state();
	}

	public function reported_version(): string {
		return $this->api->reported_version();
	}

	/**
	 * @return array<int,array{collection_id:int,title:string,terms:array<int,array{taxonomy:string,slug:string}>,match:string,entity_type:string,conditions:array<int,array<string,mixed>>}>
	 */
	public function published(): array {
		$collections = $this->api->call( 'collections', array( 'status' => 'publish' ) );

		$out = array();
		foreach ( is_array( $collections ) ? $collections : array() as $collection ) {
			if ( ! is_array( $collection ) || empty( $collection['collection_id'] ) ) {
				continue;
			}
			$source = (array) ( $collection['source'] ?? array() );
			$terms  = array();
			foreach ( (array) ( $source['terms'] ?? array() ) as $term ) {
				if ( is_array( $term ) && ! empty( $term['taxonomy'] ) && ! empty( $term['slug'] ) ) {
					$terms[] = array(
						'taxonomy' => (string) $term['taxonomy'],
						'slug'     => (string) $term['slug'],
					);
				}
			}
			$out[] = array(
				'collection_id' => (int) $collection['collection_id'],
				'title'         => (string) ( $collection['title'] ?? '' ),
				'terms'         => $terms,
				'match'         => 'all' === ( $source['match'] ?? 'any' ) ? 'all' : 'any',
				'entity_type'   => (string) ( $source['entity_type'] ?? '' ),
				'conditions'    => array_values( (array) ( $source['conditions'] ?? array() ) ),
			);
		}
		return $out;
	}

	/**
	 * What collection number $id is today: one of the CollectionState answers. Asked of
	 * Discovery once per request; a collection its list does not hold is gone.
	 */
	public function state_of( int $id ): string {
		if ( false === $this->statuses ) {
			$all            = $this->api->call( 'collections', array( 'status' => 'any' ) );
			$this->statuses = is_array( $all ) ? array() : null;
			foreach ( is_array( $all ) ? $all : array() as $collection ) {
				if ( is_array( $collection ) && ! empty( $collection['collection_id'] ) ) {
					$this->statuses[ (int) $collection['collection_id'] ] = (string) ( $collection['status'] ?? '' );
					$this->sources[ (int) $collection['collection_id'] ]  = (array) ( $collection['source'] ?? array() );
				}
			}
		}
		if ( null === $this->statuses ) {
			return CollectionState::UNKNOWN;
		}
		return CollectionState::from_status( $this->statuses[ $id ] ?? null );
	}

	/**
	 * How many public memories visitors see in collection number $id now. Null when it is not
	 * published, when Discovery cannot be asked, and when the collection lists no memories of
	 * its own but leads to others (see leads_only()).
	 */
	public function visitors_see( int $id ): ?int {
		if ( CollectionState::PUBLISHED !== $this->state_of( $id ) || $this->leads_only( $id ) ) {
			return null;
		}
		return $this->public_count( $this->sources[ $id ] ?? array() );
	}

	/** True when a collection names nothing to list: it leads to the collections under it. */
	public function leads_only( int $id ): bool {
		$this->state_of( $id );
		$source = $this->sources[ $id ] ?? array();
		return empty( $source['terms'] ) && empty( $source['conditions'] ) && '' === (string) ( $source['entity_type'] ?? '' );
	}

	/** Forgets what was read, after a collection was made or a decision changed. */
	public function forget(): void {
		$this->statuses = false;
		$this->sources  = array();
	}

	/**
	 * How many public memories a card with this source would list today.
	 *
	 * @param array<string,mixed> $source Contract 5.6 "source".
	 * @return int|null Null when Discovery cannot be asked.
	 */
	public function public_count( array $source ): ?int {
		$count = $this->api->call( 'public_count', $source );
		return is_int( $count ) || ( is_string( $count ) && ctype_digit( $count ) ) ? (int) $count : null;
	}
}
