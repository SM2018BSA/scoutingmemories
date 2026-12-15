<?php
namespace ScoutingMemories\Discovery\Application\HistoricalEntity;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Navigation\Card;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What is part of a council: its lodges and its camps.
 *
 * One job: for a council, find the lodges and the camps whose own record names it and that
 * have at least one memory, each as a card that leads to its page in the published
 * collection that lists that type. A type whose list is not published is left out, because
 * its cards would lead nowhere. It only reads.
 */
final class CouncilPartsService {

	private const COUNCIL = 'council';

	/** The types that belong to a council, in the order they are shown. */
	private const PARTS = array( 'lodge', 'camp' );

	/** @var array<string,int>|null Type => the published collection that lists it, once looked up. */
	private ?array $lists = null;

	public function __construct(
		private EntityProvider $entities,
		private CollectionRepository $collections,
		private CardFactory $cards
	) {}

	/**
	 * @return array<int,array{label:string,cards:Card[]}> Empty for anything but a council, and for a council with nothing to show.
	 */
	public function of( EntityReference $council ): array {
		if ( self::COUNCIL !== $council->entity_type ) {
			return array();
		}
		$groups = array();
		foreach ( self::PARTS as $type ) {
			$collection_id = $this->list_of( $type );
			if ( ! $collection_id || ! $this->entities->supports( $type ) ) {
				continue;
			}
			$cards = array();
			foreach ( $this->entities->of_council( $type, $council->source_entry_id ) as $entity ) {
				if ( $entity->memory_count > 0 ) {
					$cards[] = $this->cards->for_entity( $collection_id, $entity );
				}
			}
			if ( $cards ) {
				$groups[] = array(
					'label' => ucfirst( (string) ( Config::entity_types()[ $type ]['many'] ?? $type ) ),
					'cards' => $cards,
				);
			}
		}
		return $groups;
	}

	/** The first published collection, reachable by cards from the Explore page, that lists a type; 0 when there is none. */
	private function list_of( string $entity_type ): int {
		if ( null === $this->lists ) {
			$this->lists = array();
			foreach ( $this->collections->published_tree() as $post ) {
				$collection = $this->collections->from_post( $post );
				if ( $collection && $collection->is_entity_directory() && ! isset( $this->lists[ $collection->entity_type ] ) ) {
					$this->lists[ $collection->entity_type ] = $collection->id;
				}
			}
		}
		return $this->lists[ $entity_type ] ?? 0;
	}
}
