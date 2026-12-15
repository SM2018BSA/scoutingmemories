<?php
namespace ScoutingMemories\Discovery\Application\Collection;

use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressQueryAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which memories a collection holds.
 *
 * One job: answer with the numbers of the public memories a collection lists: its own, and,
 * for a group of cards, those of every collection placed under it. Only memories the public
 * may see are ever named, because the one query builder allows no other. It only reads.
 */
final class CollectionMembers {

	public function __construct(
		private CollectionRepository $collections,
		private CollectionQueryService $queries,
		private WordPressQueryAdapter $wordpress
	) {}

	/**
	 * @return int[]|null The memories' numbers, lowest first; null when the number given is
	 *                    not a collection (or is one in the Trash).
	 */
	public function post_ids( int $collection_id ): ?array {
		$post = $collection_id > 0 ? get_post( $collection_id ) : null;
		if ( ! $post instanceof \WP_Post || 'trash' === $post->post_status || ! $this->collections->from_post( $post ) ) {
			return null;
		}
		$ids = $this->gather( $post, 0 );
		sort( $ids );
		return $ids;
	}

	/** @return int[] */
	private function gather( \WP_Post $post, int $depth ): array {
		$definition = $this->collections->from_post( $post );
		if ( ! $definition || $depth >= CollectionRepository::MAX_DEPTH ) {
			return array();
		}
		$ancestors = array_values( array_filter( array_map( array( $this->collections, 'from_post' ), $this->collections->ancestors( $post ) ) ) );
		$query     = $this->queries->for_everything_in( $definition, $ancestors );
		$found     = $query ? array_fill_keys( $this->wordpress->ids( $query ), true ) : array();

		foreach ( $this->collections->children( $post->ID ) as $child ) {
			$found += array_fill_keys( $this->gather( $child, $depth + 1 ), true );
		}
		return array_keys( $found );
	}
}
