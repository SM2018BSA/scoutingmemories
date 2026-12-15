<?php
namespace ScoutingMemories\Discovery\Application\Collection;

use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out which memories a page asks for.
 *
 * One job: turn a collection's settings (and, when asked, the settings of the collections it
 * sits under, a lodge, camp or council, a term, and one of the six categories) into a
 * CollectionQuery.
 * Nothing from a web address reaches the query except ids that were already checked.
 */
final class CollectionQueryService {

	/**
	 * The memories of a collection's own page.
	 *
	 * @param CollectionDefinition[] $ancestors The collections it sits under, top first.
	 */
	public function for_collection( CollectionDefinition $collection, array $ancestors, int $page = 1 ): CollectionQuery {
		$query = new CollectionQuery(
			array(),
			CollectionType::CURATED === $collection->type ? $collection->curated_post_ids : array(),
			$collection->per_page,
			max( 1, $page ),
			$collection->order
		);

		$chain = $collection->inherit_parent ? array_merge( $ancestors, array( $collection ) ) : array( $collection );
		foreach ( $chain as $link ) {
			if ( CollectionType::TAXONOMY === $link->type ) {
				$query = $query->with_terms( $link->terms, CollectionDefinition::MATCH_ALL === $link->match_mode );
			}
			$query = $this->with_conditions( $query, $link->conditions );
		}

		/**
		 * The memories a collection page asks for.
		 *
		 * A filter can add to or replace the conditions. It cannot switch off what keeps
		 * the list public (published only, no password, no role-restricted memory): that is
		 * added afterwards, where the question is put to WordPress.
		 *
		 * @param CollectionQuery      $query      The conditions.
		 * @param CollectionDefinition $collection The collection.
		 */
		$filtered = apply_filters( 'sm_discovery_query_constraints', $query, $collection );

		return $filtered instanceof CollectionQuery ? $filtered : $query;
	}

	/**
	 * A question narrowed by "only memories that have" rows: each row is one more condition,
	 * has or has not. The one place this is done, for a collection's page, its numbers and
	 * what the other plugins ask.
	 *
	 * @param array<int,array{taxonomy:string,term_id:int,term_ids?:int[],has:bool}> $conditions term_id 0 = any term of the taxonomy.
	 */
	public function with_conditions( CollectionQuery $query, array $conditions ): CollectionQuery {
		foreach ( $conditions as $condition ) {
			if ( $condition['term_id'] > 0 ) {
				$term_ids = ! empty( $condition['term_ids'] ) ? $condition['term_ids'] : array( $condition['term_id'] );
				$query    = $condition['has']
					? $query->with_terms( array( $condition['taxonomy'] => $term_ids ), false )
					: $query->without_terms( $condition['taxonomy'], $term_ids );
			} else {
				$query = $condition['has']
					? $query->with_any_term_of( $condition['taxonomy'] )
					: $query->without_any_term_of( $condition['taxonomy'] );
			}
		}
		return $query;
	}

	/**
	 * The memories tagged with one lodge, camp or council, inside a collection.
	 * Null when no memory carries the record's tag yet.
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function for_entity( CollectionDefinition $collection, array $ancestors, EntityReference $entity, int $page = 1 ): ?CollectionQuery {
		if ( ! $entity->terms() ) {
			return null;
		}
		return $this->for_collection( $collection, $ancestors, $page )->with_terms( array( $entity->entity_type => $entity->terms() ), false );
	}

	/**
	 * The memories filed under one term (or a term beneath it), inside a collection.
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function for_term( CollectionDefinition $collection, array $ancestors, SubjectTerm $term, int $page = 1 ): CollectionQuery {
		return $this->for_collection( $collection, $ancestors, $page )->with_term( $term->taxonomy, $term->term_id );
	}

	/**
	 * Every memory a collection holds, whatever its kind: the memories of its own page, or,
	 * for a list, the memories filed under anything the list can show. Null when the
	 * collection has nothing to find memories with (a plain group of cards, or one still
	 * being prepared).
	 *
	 * @param CollectionDefinition[] $ancestors
	 */
	public function for_everything_in( CollectionDefinition $collection, array $ancestors ): ?CollectionQuery {
		if ( ! $collection->has_source() ) {
			return null;
		}
		$query = $this->for_collection( $collection, $ancestors );
		if ( $collection->is_entity_directory() ) {
			return $query->with_any_term_of( $collection->entity_type );
		}
		if ( $collection->is_term_directory() ) {
			return $collection->parent_term_id > 0
				? $query->with_term( $collection->parent_taxonomy, $collection->parent_term_id )
				: $query->with_any_term_of( $collection->parent_taxonomy );
		}
		return $query;
	}

	/** The same memories, only those in one of the six categories. */
	public function in_category( CollectionQuery $query, ArchivalCategory $category ): CollectionQuery {
		return $query->with_term( 'category', $category->term_id );
	}
}
