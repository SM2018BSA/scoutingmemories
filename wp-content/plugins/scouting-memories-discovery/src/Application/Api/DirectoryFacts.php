<?php
namespace ScoutingMemories\Discovery\Application\Api;

use ScoutingMemories\Discovery\Application\Directory\GroupingCatalogue;
use ScoutingMemories\Discovery\Application\Collection\CollectionQueryService;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Application\Directory\MemberCounts;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Infrastructure\ACF\CollectionFieldGroups;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the site really holds about its names, for the other Scouting Memories plugins
 * (shared contract 6.2, from 1.3.0): the ways a collection can be shown, where names can
 * come from, and the groups of one way of grouping.
 *
 * One job: answer those three with plain arrays. A way of grouping is listed only when at
 * least two of its groups have memories, so a caller recommends only what can be shown.
 * It only reads.
 */
final class DirectoryFacts {

	public function __construct(
		private EntityProvider $entities,
		private MemberCounts $members,
		private GroupingCatalogue $catalogue,
		private SourceReader $sources,
		private CollectionQueryService $queries
	) {}

	/**
	 * A question narrowed by the "only memories that have" rows of a source (5.6), exactly
	 * as a collection with those rows narrows its own pages and numbers.
	 *
	 * @param array<string,mixed> $source
	 */
	public function narrowed( CollectionQuery $query, array $source ): CollectionQuery {
		return $this->queries->with_conditions( $query, $this->condition_rows( $source ) );
	}

	/**
	 * How many public memories a list of names opens under a question: the memories of the
	 * councils, camps or lodges on record, each once. The number the list's own card says.
	 */
	public function memories_of_names( string $type, CollectionQuery $query ): int {
		return $this->members->memories_of( $type, $query );
	}

	/**
	 * @param array<string,mixed> $source
	 * @return array<int,array{taxonomy:string,term_id:int,has:bool,term_ids:int[]}>
	 */
	private function condition_rows( array $source ): array {
		$conditions = array();
		foreach ( $this->sources->conditions( $source )['rows'] as $row ) {
			$record       = $row['term_id'] > 0 ? $this->entities->by_term( $row['taxonomy'], $row['term_id'] ) : null;
			$conditions[] = $row + array( 'term_ids' => $record ? $record->terms() : array() );
		}
		return $conditions;
	}

	/** @return array<int,array{presentation:string,label:string}> */
	public function presentation_modes(): array {
		$modes = array();
		foreach ( CollectionFieldGroups::presentation_choices() as $presentation => $label ) {
			$modes[] = compact( 'presentation', 'label' );
		}
		return $modes;
	}

	/**
	 * @return array<int,array{entity_type:string,label:string,total:int,with_public_documents:int,public_documents:int,group_by:array<int,array{method:string,label:string,groups:int,names_with_documents:int}>}>
	 */
	public function entity_sources(): array {
		$sources = array();
		foreach ( Config::entity_types() as $type => $words ) {
			$type = (string) $type;
			if ( ! $this->entities->supports( $type ) ) {
				continue;
			}
			$tally    = $this->members->of_kind( $type );
			$group_by = array();
			foreach ( $this->catalogue->offered( $type, $tally ) as $method => $way ) {
				// How many names with memories have this fact filled in.
				$known = 0;
				foreach ( $tally->names as $name ) {
					if ( $name->memory_count > 0 && $way->knows( $name ) ) {
						++$known;
					}
				}
				$group_by[] = array(
					'method'               => $method,
					'label'                => $way->label(),
					'groups'               => $this->catalogue->groups_with_memories( $way, $tally ),
					'names_with_documents' => $known,
				);
			}
			$sources[] = array(
				'entity_type'           => $type,
				'label'                 => ucfirst( (string) $words['many'] ),
				'total'                 => count( $tally->names ),
				'with_public_documents' => $tally->with_memories(),
				'public_documents'      => $tally->total,
				'group_by'              => $group_by,
			);
		}
		return $sources;
	}

	/**
	 * @param array<string,mixed> $source entity_type, group_by, and conditions when given.
	 * @return array<int,array{group:string,label:string,names_with_documents:int,public_documents:int}>
	 */
	public function group_counts( array $source ): array {
		$type   = is_string( $source['entity_type'] ?? null ) ? $source['entity_type'] : '';
		$method = is_string( $source['group_by'] ?? null ) ? $source['group_by'] : '';
		if ( ! isset( Config::entity_types()[ $type ] ) || ! $this->entities->supports( $type ) ) {
			return array();
		}
		$conditions = $this->condition_rows( $source );
		// The same question a collection with these settings would ask, with nothing saved.
		$collection = CollectionDefinition::from_array(
			array(
				'type'         => CollectionType::ENTITY_DIRECTORY,
				'presentation' => Presentation::GROUPED_DIRECTORY,
				'source'       => $type,
				'group_by'     => $method,
				'conditions'   => $conditions,
			),
			Config::entity_type_names()
		);
		$tally = $this->members->tally( $collection, array() );
		$way   = $this->catalogue->offered( $type, $tally )[ $method ] ?? null;
		if ( ! $way ) {
			return array();
		}
		$rows = array();
		foreach ( $this->catalogue->counted( $way, $tally ) as $group ) {
			if ( $group->with_memories > 0 ) {
				$rows[] = array(
					'group'                => $group->slug,
					'label'                => $group->label,
					'names_with_documents' => $group->with_memories,
					'public_documents'     => $group->memories,
				);
			}
		}
		return $rows;
	}
}
