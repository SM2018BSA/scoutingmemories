<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which memories a discovery collection holds (contract section 8).
 *
 * One job: ask, through this plugin's own filter sm_taxonomy_collection_post_ids, and tidy
 * the answer. This plugin never calls the Discovery plugin: Discovery answers the filter
 * when it is switched on. With no answer the caller must hand over the memory numbers.
 */
final class CollectionMemories {

	/** @var array<int,int[]|null> Collection => its memories, for the length of one request. */
	private static array $asked = array();

	/**
	 * @return int[]|null The memory numbers, each once, rising; null when nobody answers.
	 */
	public static function of( int $collection_id ): ?array {
		if ( $collection_id < 1 ) {
			return null;
		}
		if ( ! array_key_exists( $collection_id, self::$asked ) ) {
			$answer = apply_filters( 'sm_taxonomy_collection_post_ids', null, $collection_id );
			if ( is_array( $answer ) ) {
				$answer = array_values( array_unique( array_filter( array_map( 'intval', $answer ), static fn( int $id ): bool => $id > 0 ) ) );
				sort( $answer );
			} else {
				$answer = null;
			}
			self::$asked[ $collection_id ] = $answer;
		}
		return self::$asked[ $collection_id ];
	}

	/** Forget what was asked (a long-running process, or a test, asks again). */
	public static function forget(): void {
		self::$asked = array();
	}
}
