<?php
namespace ScoutingMemories\Discovery\Application\Collection;

use ScoutingMemories\Discovery\Domain\Collection\CollectionQuery;
use ScoutingMemories\Discovery\Domain\Collection\CountStore;
use ScoutingMemories\Discovery\Domain\Collection\PendingChanges;
use ScoutingMemories\Discovery\Infrastructure\WordPress\WordPressQueryAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many memories a question finds, remembered.
 *
 * One job: answer "how many?" for a card. The first time it asks WordPress and remembers the
 * number for that collection; after that it answers from memory until the number is
 * forgotten (CountInvalidation does that when something a count depends on changes). A count
 * is always of memories the public may see, because the one query builder allows no other.
 */
final class CountService {

	public function __construct(
		private CountStore $store,
		private WordPressQueryAdapter $wordpress,
		private ?PendingChanges $changes = null
	) {}

	/**
	 * @param int $collection_id The collection whose page shows the count; 0 = do not remember it.
	 */
	public function of( CollectionQuery $query, int $collection_id = 0 ): int {
		if ( $query->is_unbounded() ) {
			return 0;
		}
		if ( $collection_id < 1 ) {
			return $this->wordpress->count( $query );
		}
		// A change noticed earlier in this same page view is acted on before anything is read.
		if ( $this->changes ) {
			$this->changes->settle();
		}

		$key   = $query->fingerprint();
		$known = $this->store->get( $collection_id, $key );
		if ( null !== $known ) {
			return $known;
		}
		$count = $this->wordpress->count( $query );
		$this->store->set( $collection_id, $key, $count );
		return $count;
	}
}
