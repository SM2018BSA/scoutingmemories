<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityReference;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTerm;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The addresses of the discovery pages.
 *
 * One job: build each address in one place, so every link and the address rules
 * (RewriteRegistration) agree. Ordinary links: they open in a new tab, can be bookmarked,
 * and the browser's Back button works.
 */
final class CollectionUrls {

	/** The Explore page: /explore/ */
	public function explore(): string {
		return (string) get_post_type_archive_link( CollectionPostType::NAME );
	}

	/** The general index: /explore/index/ */
	public function index(): string {
		return $this->extend( $this->explore(), RewriteRegistration::INDEX_SLUG, array( RewriteRegistration::VAR_INDEX => 1 ) );
	}

	/** One complete directory of the general index: /explore/index/?smd_kind=council */
	public function index_directory( string $kind ): string {
		return add_query_arg( array( 'smd_kind' => rawurlencode( $kind ) ), $this->index() );
	}

	/** A collection's page. One that is not published yet has only its preview address. */
	public function collection( int $collection_id ): string {
		if ( in_array( get_post_status( $collection_id ), array( 'draft', 'pending', 'future' ), true ) ) {
			return (string) get_preview_post_link( $collection_id );
		}
		return (string) get_permalink( $collection_id );
	}

	/** A lodge's, camp's or council's page inside a collection. */
	public function entity( int $collection_id, EntityReference $entity ): string {
		return $this->extend(
			$this->collection( $collection_id ),
			'entity/' . $entity->entity_type . '/' . $entity->source_entry_id,
			array(
				RewriteRegistration::VAR_ENTITY_TYPE => $entity->entity_type,
				RewriteRegistration::VAR_ENTITY_ID   => $entity->source_entry_id,
			)
		);
	}

	/** One state's page inside a list of lodges, camps or councils ($slug: "texas", or "not-recorded"). */
	public function state( int $collection_id, string $slug ): string {
		return $this->extend( $this->collection( $collection_id ), 'state/' . $slug, array( RewriteRegistration::VAR_STATE => $slug ) );
	}

	/** One group's page inside a collection of names in groups ($slug: "1930s", "active"). */
	public function group( int $collection_id, string $slug ): string {
		return $this->extend( $this->collection( $collection_id ), 'group/' . $slug, array( RewriteRegistration::VAR_GROUP => $slug ) );
	}

	/** A term's page inside a collection that lists terms. */
	public function term( int $collection_id, SubjectTerm $term ): string {
		return $this->extend( $this->collection( $collection_id ), 'term/' . $term->slug, array( RewriteRegistration::VAR_TERM => $term->slug ) );
	}

	/** One of the six categories, under a collection's, an entity's or a term's address. */
	public function category( string $base_url, ArchivalCategory $category ): string {
		return $this->extend( $base_url, 'category/' . $category->slug, array( RewriteRegistration::VAR_CATEGORY => $category->slug ) );
	}

	/**
	 * @param array<string,int|string> $query_args The same step for a site without pretty addresses.
	 */
	private function extend( string $base_url, string $path, array $query_args ): string {
		// A preview address ends in "?...": its steps are added the same way.
		if ( ! get_option( 'permalink_structure' ) || false !== strpos( $base_url, '?' ) ) {
			return add_query_arg( $query_args, $base_url );
		}
		return trailingslashit( $base_url ) . $path . '/';
	}
}
