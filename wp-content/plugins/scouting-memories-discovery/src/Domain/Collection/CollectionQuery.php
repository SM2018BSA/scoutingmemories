<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * Which memories a page asks for, in the plugin's own words.
 *
 * One job: carry the conditions (terms, picked memories, order, page) from the code that
 * works them out to the code that asks WordPress. Every condition must hold. It is only
 * ever built from a checked CollectionDefinition and checked ids, never from a web address.
 *
 * A condition is a set of terms (taxonomy => term ids) and whether the memory must carry
 * every one of them (all) or at least one (any). A term stands for itself and every term
 * beneath it: a memory filed under "1937 National Jamboree" is also under "National
 * Jamborees". A condition may instead name a taxonomy ("any_of"): the memory carries at
 * least one term of it, whichever. A condition marked "not" is turned round: the memory
 * carries none of the terms (or no term of the taxonomy at all).
 */
final class CollectionQuery {

	/**
	 * @param array<int,array{terms:array<string,int[]>,all:bool,any_of?:string,not?:bool}> $conditions Each one must hold.
	 * @param int[]                                                              $post_ids   When not empty, only these memories.
	 */
	public function __construct(
		public readonly array $conditions,
		public readonly array $post_ids,
		public readonly int $per_page,
		public readonly int $page,
		public readonly string $order
	) {}

	/**
	 * The same question with one more condition.
	 *
	 * @param array<string,int[]> $terms Taxonomy => term ids.
	 */
	public function with_terms( array $terms, bool $all ): self {
		if ( array() === $terms ) {
			return $this;
		}
		$conditions   = $this->conditions;
		$conditions[] = array(
			'terms' => $terms,
			'all'   => $all,
		);
		return new self( $conditions, $this->post_ids, $this->per_page, $this->page, $this->order );
	}

	/** The same question with one more condition: the memory carries this one term (or one beneath it). */
	public function with_term( string $taxonomy, int $term_id ): self {
		return $this->with_terms( array( $taxonomy => array( $term_id ) ), false );
	}

	/** The same question with one more condition: the memory carries at least one term of this taxonomy. */
	public function with_any_term_of( string $taxonomy ): self {
		if ( '' === $taxonomy ) {
			return $this;
		}
		$conditions   = $this->conditions;
		$conditions[] = array(
			'terms'  => array(),
			'all'    => false,
			'any_of' => $taxonomy,
		);
		return new self( $conditions, $this->post_ids, $this->per_page, $this->page, $this->order );
	}

	/**
	 * The same question with one more condition: the memory carries NONE of these terms (nor
	 * one beneath them).
	 *
	 * @param int[] $term_ids
	 */
	public function without_terms( string $taxonomy, array $term_ids ): self {
		if ( '' === $taxonomy || array() === $term_ids ) {
			return $this;
		}
		$conditions   = $this->conditions;
		$conditions[] = array(
			'terms' => array( $taxonomy => array_values( $term_ids ) ),
			'all'   => false,
			'not'   => true,
		);
		return new self( $conditions, $this->post_ids, $this->per_page, $this->page, $this->order );
	}

	/** The same question with one more condition: the memory carries NO term of this taxonomy. */
	public function without_any_term_of( string $taxonomy ): self {
		if ( '' === $taxonomy ) {
			return $this;
		}
		$conditions   = $this->conditions;
		$conditions[] = array(
			'terms'  => array(),
			'all'    => false,
			'any_of' => $taxonomy,
			'not'    => true,
		);
		return new self( $conditions, $this->post_ids, $this->per_page, $this->page, $this->order );
	}

	public function on_page( int $page ): self {
		return new self( $this->conditions, $this->post_ids, $this->per_page, max( 1, $page ), $this->order );
	}

	/**
	 * True when nothing says which memories are wanted: such a question is never asked. A
	 * question made only of "not" conditions is unbounded too (it would be nearly the whole
	 * archive).
	 */
	public function is_unbounded(): bool {
		if ( array() !== $this->post_ids ) {
			return false;
		}
		foreach ( $this->conditions as $condition ) {
			if ( empty( $condition['not'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A short name for "which memories" (not which page of them, nor in what order): two
	 * questions that find the same memories have the same name. Used to remember a count.
	 */
	public function fingerprint(): string {
		$conditions = array();
		foreach ( $this->conditions as $condition ) {
			$terms = array();
			foreach ( $condition['terms'] as $taxonomy => $ids ) {
				$ids = array_map( 'intval', $ids );
				sort( $ids );
				$terms[ (string) $taxonomy ] = $ids;
			}
			ksort( $terms );
			$row = array( $terms, (bool) $condition['all'], (string) ( $condition['any_of'] ?? '' ) );
			// Added only when set, so every count remembered before "not" existed keeps its name.
			if ( ! empty( $condition['not'] ) ) {
				$row[] = 'not';
			}
			$conditions[] = $row;
		}
		$post_ids = array_map( 'intval', $this->post_ids );
		sort( $post_ids );

		return substr( md5( (string) json_encode( array( $conditions, $post_ids ) ) ), 0, 16 );
	}
}
