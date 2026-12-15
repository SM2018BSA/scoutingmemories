<?php
namespace ScoutingMemories\Analysis\Application\Coverage;

use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public memories that each published collection lists to visitors.
 *
 * One job: work out those memories from what the collection says it lists (shared contract
 * 5.6), the way Scouting Memories Discovery does: its terms with the terms under them, its
 * conditions, and for a list of names the names on record only. The candidates and the
 * recommended hierarchy are both compared with these sets, so both tabs say the same.
 */
final class CollectionMembers {

	/** @var array<string,array<int,true>> Scan, taxonomy and slug => memories, read once. */
	private array $read = array();

	public function __construct(
		private DiscoveryCollections $collections,
		private SetResolver $sets,
		private ExistingTerms $existing,
		private ScoutingFormsIndex $index
	) {}

	/**
	 * @return array<int,array<string,mixed>> The published collections (see DiscoveryCollections::published()), each with "set": the memories it lists (post numbers as keys; none when it only leads to other collections).
	 */
	public function published( int $run_id ): array {
		$this->sets->load( $run_id );
		$this->read = array();
		$out        = array();
		foreach ( $this->collections->published() as $collection ) {
			$out[] = $collection + array( 'set' => $this->listed( $run_id, $collection ) );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $collection terms, match, entity_type, conditions.
	 * @return array<int,true>
	 */
	private function listed( int $run_id, array $collection ): array {
		$terms = array_map( fn( array $term ): array => $this->carrying( $run_id, $term ), $collection['terms'] );
		$kind  = (string) $collection['entity_type'];
		if ( ! $terms && '' === $kind && ! $collection['conditions'] ) {
			return array();
		}
		$set = $this->sets->everything();
		if ( $terms ) {
			$set = MemorySets::both( $set, 'all' === $collection['match'] ? MemorySets::every( $terms ) : MemorySets::any( $terms ) );
		}
		if ( '' !== $kind ) {
			$set = MemorySets::both( $set, $this->on_record( $kind ) );
		}
		foreach ( $collection['conditions'] as $condition ) {
			if ( is_array( $condition ) && isset( $condition['taxonomy'], $condition['slug'] ) ) {
				$with = $this->carrying( $run_id, $condition );
				$set  = ! empty( $condition['has'] ) ? MemorySets::both( $set, $with ) : MemorySets::without( $set, $with );
			}
		}
		return $set;
	}

	/**
	 * @param array<string,mixed> $term taxonomy, slug; the slug "*" is any term of the taxonomy.
	 * @return array<int,true>
	 */
	private function carrying( int $run_id, array $term ): array {
		$key = $run_id . ':' . $term['taxonomy'] . ':' . $term['slug'];
		return $this->read[ $key ] ??= $this->existing->public_memories( $run_id, (string) $term['taxonomy'], '*' === (string) $term['slug'] ? '' : (string) $term['slug'] );
	}

	/** @return array<int,true> The memories that carry a name of a kind that has a record in the index. */
	private function on_record( string $kind ): array {
		if ( ! $this->index->is_available() ) {
			return $this->sets->any( $kind );
		}
		$sets = array();
		foreach ( $this->sets->names( $kind ) as $name_key => $memories ) {
			// One name may stand under several terms; one of them with a record is enough.
			foreach ( $this->sets->term_names( $kind, (string) $name_key ) as $term ) {
				if ( $this->index->has_record( $kind, $term ) ) {
					$sets[] = $memories;
					break;
				}
			}
		}
		return MemorySets::any( $sets );
	}
}
