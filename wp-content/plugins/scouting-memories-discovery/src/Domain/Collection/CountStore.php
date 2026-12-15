<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * Where remembered counts are kept (a port).
 *
 * One job: remember, for a collection, how many memories a question found, and forget it
 * again. A count is only ever a number worked out from the site as it was; forgetting one
 * loses nothing, it is simply worked out again the next time a page needs it.
 */
interface CountStore {

	/** The remembered count, or null when none is remembered. */
	public function get( int $collection_id, string $key ): ?int;

	public function set( int $collection_id, string $key, int $count ): void;

	/** Forget everything remembered for one collection. */
	public function forget( int $collection_id ): void;
}
