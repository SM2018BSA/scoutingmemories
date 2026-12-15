<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The order in which draft collections are made: a parent before the collections under it.
 *
 * One job: go through the lines, parents first, and say for each approved line whether its
 * draft can be made now and inside which collection. A line can be made when it sits at
 * the top, or when the line above it has a collection: one that exists on the site
 * already, one made earlier, or one made earlier in this same pass. Otherwise it waits,
 * and so does everything under it.
 */
final class DraftOrder {

	public const MAKE    = 'make';    // Make its draft now.
	public const THERE   = 'there';   // A collection for it exists already.
	public const WAITS   = 'waits';   // The line above it has no collection yet.
	public const SKIPPED = 'skipped'; // Not approved: nothing to do.
	public const SHOWN   = 'shown';   // An edition of a series whose collection exists: that collection shows it already.

	/**
	 * An edition needs no collection of its own when the series above it has a collection
	 * already: that collection lists every edition by itself.
	 */
	public static function shown_by_series( string $examine, int $parent_collection_id ): bool {
		return 'edition' === $examine && $parent_collection_id > 0;
	}

	/**
	 * @param array<int,array{key:string,parent_key:string,approved:bool,collection_id:int}> $lines Every line, a parent before the lines under it.
	 *        "collection_id": the collection the line has already (published under its name, or made before); 0 for none.
	 * @return array<int,array{key:string,step:string,parent_key:string}> One step per line, in the order to carry them out.
	 */
	public static function plan( array $lines ): array {
		$has  = array(); // Key => true when the line has, or will have, a collection.
		$plan = array();
		foreach ( $lines as $line ) {
			$key    = (string) $line['key'];
			$parent = (string) $line['parent_key'];
			if ( (int) $line['collection_id'] > 0 ) {
				$has[ $key ] = true;
				$step        = self::THERE;
			} elseif ( ! empty( $line['shown'] ) ) {
				$step = $line['approved'] ? self::SHOWN : self::SKIPPED;
			} elseif ( ! $line['approved'] ) {
				$step = self::SKIPPED;
			} elseif ( '' !== $parent && empty( $has[ $parent ] ) ) {
				$step = self::WAITS;
			} else {
				$has[ $key ] = true;
				$step        = self::MAKE;
			}
			$plan[] = array(
				'key'        => $key,
				'step'       => $step,
				'parent_key' => $parent,
			);
		}
		return $plan;
	}
}
