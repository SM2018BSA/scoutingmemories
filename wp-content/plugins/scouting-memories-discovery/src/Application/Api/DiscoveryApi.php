<?php
namespace ScoutingMemories\Discovery\Application\Api;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Infrastructure\WordPress\ArchivalCategoryRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressQueryAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the other Scouting Memories plugins may ask of this one (shared contract, 6.2).
 *
 * Reached with apply_filters( 'sm_discovery_api', null ), from "init" priority 20 onwards.
 *
 * One job: answer the four questions of the contract with plain arrays and numbers. Three
 * only read. The fourth makes a draft collection and can never publish one. Nothing is
 * thrown across the boundary: a question that cannot be answered gets an empty answer.
 */
final class DiscoveryApi {

	public function __construct(
		private CollectionRepository $collections,
		private CollectionUrls $urls,
		private ArchivalCategoryRepository $categories,
		private WordPressQueryAdapter $wordpress,
		private SourceReader $sources,
		private DraftCollectionCreator $drafts,
		private DirectoryFacts $facts
	) {}

	public function contract_version(): string {
		return SMD_CONTRACT;
	}

	/**
	 * Collections, in the administrator's order.
	 *
	 * @param array<string,mixed> $args status: one state or a list of states (publish, draft,
	 *                                  pending, private, future), or "any" for all of them;
	 *                                  left out = publish. parent_collection_id: only the
	 *                                  collections placed straight under this one (0 = the
	 *                                  top level); left out = all of them.
	 * @return array<int,array{collection_id:int,title:string,status:string,parent_collection_id:int,collection_type:string,source:array<string,mixed>,url:string}>
	 */
	public function collections( array $args = array() ): array {
		try {
			$asked    = $args['status'] ?? 'publish';
			$statuses = 'any' === $asked
				? CollectionRepository::LIVE_STATUSES
				: array_values( array_intersect( CollectionRepository::LIVE_STATUSES, array_map( 'strval', array_filter( (array) $asked, 'is_scalar' ) ) ) );
			if ( ! $statuses ) {
				return array();
			}
			$only_under = array_key_exists( 'parent_collection_id', $args ) && is_scalar( $args['parent_collection_id'] )
				? max( 0, (int) $args['parent_collection_id'] )
				: null;

			$rows = array();
			foreach ( $this->collections->all( $statuses ) as $post ) {
				$definition = $this->collections->from_post( $post );
				if ( ! $definition || ( null !== $only_under && $only_under !== (int) $post->post_parent ) ) {
					continue;
				}
				$rows[] = array(
					'collection_id'        => (int) $post->ID,
					'title'                => $definition->title,
					'status'               => (string) $post->post_status,
					'parent_collection_id' => (int) $post->post_parent,
					'collection_type'      => $definition->type,
					'presentation'         => $definition->presentation,
					'source'               => $this->sources->write( $definition ),
					'url'                  => $this->urls->collection( (int) $post->ID ),
				);
			}
			return $rows;
		} catch ( \Throwable $problem ) {
			return array();
		}
	}

	/**
	 * How many public memories a source would list.
	 *
	 * @param array<string,mixed> $source        As in 5.6. A term named with an empty slug
	 *                                           stands for "any term of that taxonomy".
	 * @param string              $category_slug One of the six archival categories, or '' for all of them.
	 */
	public function public_count( array $source, string $category_slug = '' ): int {
		try {
			$read  = $this->sources->read( $source );
			$query = new CollectionQuery( array(), array(), CollectionDefinition::PER_PAGE_DEFAULT, 1, CollectionDefinition::ORDER_NEWEST );

			// "Every one of them" cannot hold when one of them is not there.
			if ( $read['all'] && $read['skipped'] ) {
				return 0;
			}
			$query = $query->with_terms( $read['terms'], $read['all'] );
			foreach ( $read['whole'] as $taxonomy ) {
				$query = $query->with_any_term_of( $taxonomy );
			}
			if ( '' !== $read['entity_type'] ) {
				$query = $query->with_any_term_of( $read['entity_type'] );
			}
			// "Only memories that have": the source's conditions hold here as on the collection's own page.
			$query = $this->facts->narrowed( $query, $source );
			// Nothing real was named: such a source lists nothing (never the whole archive).
			if ( $query->is_unbounded() ) {
				return 0;
			}

			if ( '' !== $category_slug ) {
				$category = $this->categories->by_slug( sanitize_title( $category_slug ) );
				if ( ! $category ) {
					return 0;
				}
				$query = $query->with_term( 'category', $category->term_id );
			}
			// A list of names counts what its pages open: the memories of the names on record.
			if ( '' !== $read['entity_type'] ) {
				return $this->facts->memories_of_names( $read['entity_type'], $query );
			}
			return $this->wordpress->count( $query );
		} catch ( \Throwable $problem ) {
			return 0;
		}
	}

	/**
	 * The ways a collection can be shown (5.8).
	 *
	 * @return array<int,array{presentation:string,label:string}>
	 */
	public function presentation_modes(): array {
		try {
			return $this->facts->presentation_modes();
		} catch ( \Throwable $problem ) {
			return array();
		}
	}

	/**
	 * Where names can come from on this site, with what the site really holds about them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function entity_sources(): array {
		try {
			return $this->facts->entity_sources();
		} catch ( \Throwable $problem ) {
			return array();
		}
	}

	/**
	 * The groups of a source with a `group_by`: groups with memories only.
	 *
	 * @param array<string,mixed> $source
	 * @return array<int,array{group:string,label:string,names_with_documents:int,public_documents:int}>
	 */
	public function group_counts( array $source ): array {
		try {
			return $this->facts->group_counts( $source );
		} catch ( \Throwable $problem ) {
			return array();
		}
	}

	/**
	 * Makes a DRAFT collection from a collection recommendation (5.6). Needs the right to
	 * edit collections. Never publishes.
	 *
	 * @param array<string,mixed> $recommendation
	 * @return array<string,mixed> ok, errors, collection_id, edit_url, and skipped_terms (the
	 *                             terms named that do not exist or may not feed a collection).
	 */
	public function create_draft_collection( array $recommendation ): array {
		try {
			return $this->drafts->create( $recommendation );
		} catch ( \Throwable $problem ) {
			return array(
				'ok'            => false,
				'errors'        => array(
					array(
						'code'    => 'busy',
						'message' => __( 'The collection could not be made just now. Please try again.', 'scouting-memories-discovery' ),
					),
				),
				'collection_id' => 0,
				'edit_url'      => '',
				'skipped_terms' => array(),
			);
		}
	}
}
