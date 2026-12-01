<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the posts whose PDFs hold the typed words.
 *
 * One job: words in, post IDs out. A post is found when EVERY word is in its PDFs' text.
 *
 * The quick way: the word index (PdfWordIndex) names the posts, and one WP_Query keeps the
 * ones the visitor may see, newest first. When the index is not there to ask (it is being
 * made, or could not be kept), the database is asked instead: it looks for one word only (the
 * longest, so the fewest posts) in each post's word list, and the other words are checked
 * here, in those posts' word lists.
 *
 * Only WP_Query and get_post_meta() are used.
 */
final class PdfTextMatcher {

	/** Asking the database with several words: the posts holding the longest one are looked through for the others. */
	private const CANDIDATES = 300;

	/** The most posts handed to WordPress by ID: WP Engine drops database reads over 16,384 characters. */
	private const MAX_IDS = 2000;

	private PdfText $text;
	private PdfWordIndex $index;

	public function __construct( PdfText $text, PdfWordIndex $index ) {
		$this->text  = $text;
		$this->index = $index;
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
		$named = $this->index->posts_with( $words );
		if ( null === $named ) {
			return $this->ask_the_database( $words, $statuses );
		}
		if ( ! $named ) {
			return [];
		}

		rsort( $named ); // if there are more than fit, the newest stay
		$query = new \WP_Query(
			$this->common( $statuses ) + [
				'post__in'       => array_slice( $named, 0, self::MAX_IDS ),
				'posts_per_page' => -1,
			]
		);
		return array_map( 'intval', $query->posts );
	}

	/**
	 * @param string[] $words    The words.
	 * @param string[] $statuses Post statuses.
	 * @return int[] Post IDs, newest first.
	 */
	private function ask_the_database( array $words, array $statuses ): array {
		usort(
			$words,
			static function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);
		$several = count( $words ) > 1;
		$query   = new \WP_Query(
			$this->common( $statuses ) + [
				'posts_per_page' => $several ? self::CANDIDATES : -1,
				'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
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

	/**
	 * What both ways ask WordPress for: posts the visitor may see, newest first, IDs only.
	 *
	 * @param string[] $statuses Post statuses.
	 */
	private function common( array $statuses ): array {
		return [
			'post_type'              => 'post',
			'post_status'            => $statuses,
			'has_password'           => false,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		];
	}
}
