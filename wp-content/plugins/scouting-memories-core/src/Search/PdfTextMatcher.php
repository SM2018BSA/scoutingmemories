<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the posts whose PDFs hold the typed words.
 *
 * One job: words in, post IDs out. A post is found when EVERY word is in its PDFs' text.
 * The database looks for one word only (the longest, so the fewest posts), in each post's
 * word list; the other words are checked here, in those posts' word lists. Looking for every
 * word in the database took minutes on the real texts; this way takes about a second.
 *
 * Only WP_Query and get_post_meta() are used.
 */
final class PdfTextMatcher {

	/** With several words, the posts holding the longest one are looked through for the others. */
	private const CANDIDATES = 300;

	private PdfText $text;

	public function __construct( PdfText $text ) {
		$this->text = $text;
	}

	/**
	 * @param string[] $words    Words cut by PdfText::words_of().
	 * @param string[] $statuses Post statuses the visitor may see.
	 * @return int[] Post IDs, newest first.
	 */
	public function posts_with( array $words, array $statuses ): array {
		if ( ! $words ) {
			return [];
		}
		usort(
			$words,
			static function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);
		$several = count( $words ) > 1;
		$query   = new \WP_Query(
			[
				'post_type'              => 'post',
				'post_status'            => $statuses,
				'has_password'           => false,
				'fields'                 => 'ids',
				'posts_per_page'         => $several ? self::CANDIDATES : -1,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => PdfText::WORDS_KEY,
						'value'   => $words[0],
						'compare' => 'LIKE',
					],
				],
			]
		);
		$ids     = array_map( 'intval', $query->posts );
		if ( ! $several ) {
			return $ids;
		}

		$others = array_slice( $words, 1 );
		return array_values(
			array_filter(
				$ids,
				function ( int $post_id ) use ( $others ): bool {
					$list = $this->text->word_list( $post_id );
					foreach ( $others as $word ) {
						if ( false === mb_strpos( $list, $word ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}
}
