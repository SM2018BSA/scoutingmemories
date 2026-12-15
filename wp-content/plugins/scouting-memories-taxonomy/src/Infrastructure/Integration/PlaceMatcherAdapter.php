<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\Integration;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Places named in a memory's PDF text, found by the matcher the site already has.
 *
 * One job: ask Scouting PDF Embedder's place-and-year matcher which councils, camps, lodges
 * and states a memory's PDF text names, and hand its finds over as places. This plugin has
 * no place matcher of its own and must never get one. The existing matcher only reads; this
 * adapter keeps nothing and accepts or rejects none of that plugin's own suggestions. When
 * Scouting PDF Embedder is off there are no finds.
 */
final class PlaceMatcherAdapter {

	private const MATCHER = '\\Scouting_PDF_Name_Matcher';

	public function __construct( private PlaceIndexAdapter $index ) {}

	public function is_available(): bool {
		return is_callable( array( self::MATCHER, 'suggestions_for' ) );
	}

	/**
	 * @return array<int,array{kind:string,ref:string,name:string,source:string}> Places the text names that the memory is not tagged with yet.
	 */
	public function places_in_text( int $post_id ): array {
		if ( ! $this->is_available() ) {
			return array();
		}
		$kinds  = Config::place_taxonomies();
		$places = array();
		foreach ( (array) call_user_func( array( self::MATCHER, 'suggestions_for' ), $post_id ) as $found ) {
			$taxonomy = (string) ( $found['field'] ?? '' );
			if ( ! isset( $kinds[ $taxonomy ] ) ) {
				continue; // A year, not a place.
			}
			$term = get_term( (int) ( $found['value'] ?? 0 ), $taxonomy );
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$place           = $this->index->place( $kinds[ $taxonomy ], (string) $term->name );
			$place['name']   = '' !== $place['ref'] ? $place['name'] : (string) ( $found['label'] ?? $term->name );
			$place['source'] = 'pdf_text';
			$places[]        = $place;
		}
		return $places;
	}
}
