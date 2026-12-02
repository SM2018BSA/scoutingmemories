<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How many published memories carry an indexing name.
 *
 * One job: a kind of indexing (state, council, lodge or camp) and the value of one line of its
 * list in, a number out. The value of a line is the name of its term (CA,
 * Camp_Wabaningo_16145): the same thing a search by that pick looks for, so the number is the
 * number of memories that search finds.
 *
 * The numbers are WordPress's own: it keeps a count of published posts on every term and
 * updates it whenever a memory is published, unpublished or re-indexed. A name no memory has
 * been indexed to has no term yet, and counts 0.
 */
final class IndexingCounts {

	/**
	 * The counts read so far in this request.
	 *
	 * @var array<string, array<string, int>> Taxonomy => term name in lower case => count.
	 */
	private array $read = [];

	/**
	 * @param string $taxonomy state, council, lodge or camp.
	 * @param string $value    The value of one line of that list.
	 */
	public function count_for( string $taxonomy, string $value ): int {
		$value = trim( $value );
		if ( '' === $value || ! in_array( $taxonomy, IndexingMatcher::TAXONOMIES, true ) ) {
			return 0;
		}
		return $this->counts_of( $taxonomy )[ strtolower( $value ) ] ?? 0;
	}

	/**
	 * Every term of one kind with its count, read once.
	 *
	 * @return array<string, int> Term name in lower case => count.
	 */
	private function counts_of( string $taxonomy ): array {
		if ( ! isset( $this->read[ $taxonomy ] ) ) {
			$counts = [];
			$terms  = get_terms(
				[
					'taxonomy'               => $taxonomy,
					'hide_empty'             => false,
					'update_term_meta_cache' => false,
				]
			);
			foreach ( is_array( $terms ) ? $terms : [] as $term ) {
				$name            = strtolower( $term->name );
				$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + (int) $term->count;
			}
			$this->read[ $taxonomy ] = $counts;
		}
		return $this->read[ $taxonomy ];
	}
}
