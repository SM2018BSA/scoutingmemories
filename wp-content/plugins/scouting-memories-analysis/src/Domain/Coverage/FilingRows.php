<?php
namespace ScoutingMemories\Analysis\Domain\Coverage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows that say what one memory is filed under.
 *
 * One job: turn a memory's terms and years into one row per term and one per decade. The
 * "name_key" is what the rows are counted under, so two terms that stand for the same name
 * (New York as the State term "336" and as "NY") are one name.
 */
final class FilingRows {

	public const DECADE = 'decade';

	/**
	 * @param array<string,array<int,array{slug:string,name:string,name_key:string}>> $filed Taxonomy => the memory's terms.
	 * @param array{start:?int,end:?int}                                             $years
	 * @return array<int,array{post_id:int,is_public:bool,kind:string,slug:string,name_key:string,term_name:string}>
	 */
	public static function of( int $post_id, bool $is_public, array $filed, array $years, int $max_decades ): array {
		$rows = array();
		foreach ( $filed as $taxonomy => $terms ) {
			foreach ( $terms as $term ) {
				$rows[] = array(
					'post_id'   => $post_id,
					'is_public' => $is_public,
					'kind'      => (string) $taxonomy,
					'slug'      => (string) $term['slug'],
					'name_key'  => (string) $term['name_key'],
					'term_name' => (string) $term['name'],
				);
			}
		}
		foreach ( Decades::of( $years['start'] ?? null, $years['end'] ?? null, $max_decades ) as $decade ) {
			$rows[] = array(
				'post_id'   => $post_id,
				'is_public' => $is_public,
				'kind'      => self::DECADE,
				'slug'      => $decade,
				'name_key'  => $decade,
				'term_name' => Decades::label( $decade ),
			);
		}
		return $rows;
	}
}
