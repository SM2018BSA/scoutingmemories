<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A memory's indexing as one line a person can read.
 *
 * One job: post in, text out, for example "Illinois · Evanston Council 124 · Camp Wabaningo".
 * The terms are spelled for machines (IL, Evanston_Council_124, Camp_Wabaningo_16145); here
 * the state gets its full name, underscores become spaces, and a camp's trailing number (an
 * internal one) is dropped. Plain text: the caller escapes it.
 */
final class IndexingLine {

	private const SEPARATOR = ' · ';

	/** The most names of one kind (a post can carry a dozen camps). */
	private const PER_KIND = 2;

	private StateNames $state_names;

	public function __construct( StateNames $state_names ) {
		$this->state_names = $state_names;
	}

	public function for_post( int $post_id ): string {
		$states = $this->state_names->all();
		$parts  = [];
		foreach ( IndexingMatcher::TAXONOMIES as $taxonomy ) {
			$terms = get_the_terms( $post_id, $taxonomy );
			$names = [];
			foreach ( is_array( $terms ) ? $terms : [] as $term ) {
				$name = 'state' === $taxonomy ? ( $states[ $term->name ] ?? $term->name ) : $this->readable( $term->name, $taxonomy );
				if ( '' !== $name && 'none' !== strtolower( $name ) ) {
					$names[ $name ] = $name;
				}
			}
			$parts = array_merge( $parts, array_slice( array_values( $names ), 0, self::PER_KIND ) );
		}
		return implode( self::SEPARATOR, $parts );
	}

	/**
	 * One indexing term as a visitor reads it: "CA" (state) is California,
	 * "Camp_Wabaningo_16145" (camp) is Camp Wabaningo.
	 *
	 * @param string $term_name The term's name as stored.
	 * @param string $taxonomy  state, council, lodge or camp.
	 */
	public function name_of( string $term_name, string $taxonomy ): string {
		if ( 'state' === $taxonomy ) {
			return $this->state_names->all()[ $term_name ] ?? $term_name;
		}
		return $this->readable( $term_name, $taxonomy );
	}

	private function readable( string $name, string $taxonomy ): string {
		$name = trim( (string) preg_replace( '/[\s_\[\]"]+/', ' ', $name ) );
		if ( 'camp' === $taxonomy ) {
			$name = trim( (string) preg_replace( '/\s+\d+$/', '', $name ) );
		}
		return $name;
	}
}
