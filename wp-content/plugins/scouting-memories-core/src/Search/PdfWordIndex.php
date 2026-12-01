<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A quick-to-search copy of every post's PDF word list.
 *
 * One job: answer "which posts' PDFs hold these words" in a few milliseconds. Asking the
 * database to look through every post's word list takes about a second on the real texts
 * (about nine megabytes of words); here the same lists are kept as a handful of plain
 * strings, one line per post, that PHP reads through directly.
 *
 * The copy is made from the post meta (which stays the one true source) the first time it is
 * needed, kept with WordPress's Options API in pieces small enough for any object cache, never
 * loaded on ordinary page views, and thrown away the moment any post's word list changes, so
 * it is made again on the next search. While it is being made, or if it cannot be kept, the
 * answer is null and the caller asks the database as before.
 *
 * Accents are dropped on both sides (remove_accents()), so "evanston" finds "Évanston".
 */
final class PdfWordIndex {

	/** The option that says how many pieces there are; the pieces are HEAD_1, HEAD_2, ... */
	private const HEAD = 'sm_core_pdf_word_index';

	/** A piece stays under this many bytes (object caches often refuse values near 1 MB). */
	private const PIECE_BYTES = 500000;

	/** While one request makes the copy, others do not start making it too (seconds). */
	private const MAKING_LOCK = 'sm_core_pdf_word_index_making';
	private const MAKING_TIME = 120;

	private PdfText $text;

	public function __construct( PdfText $text ) {
		$this->text = $text;
	}

	public function register(): void {
		foreach ( [ 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ] as $hook ) {
			add_action( $hook, [ $this, 'on_meta_change' ], 10, 3 );
		}
	}

	/**
	 * A post's word list was added, changed or removed: the copy no longer matches.
	 *
	 * @param int|int[] $meta_id  Unused.
	 * @param int       $post_id  Unused.
	 * @param string    $meta_key The meta key that changed.
	 */
	public function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( PdfText::WORDS_KEY === $meta_key ) {
			delete_option( self::HEAD );
		}
	}

	/**
	 * @param string[] $words Words cut by PdfText::words_of().
	 * @return int[]|null IDs of the posts whose PDFs hold every word (any status, no order),
	 *                    or null when the copy is not there to ask.
	 */
	public function posts_with( array $words ): ?array {
		$words = array_values( array_filter( array_map( 'remove_accents', $words ), 'strlen' ) );
		if ( ! $words ) {
			return [];
		}
		$pieces = $this->pieces();
		if ( ! $pieces ) {
			return null;
		}

		// Look for the longest word (the fewest lines hold it); check the others in those lines.
		usort(
			$words,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);
		$first  = $words[0];
		$others = array_slice( $words, 1 );

		$ids = [];
		for ( $number = 1; $number <= $pieces; $number++ ) {
			$piece = get_option( self::HEAD . '_' . $number );
			// Not kept in memory for the rest of the request.
			wp_cache_delete( self::HEAD . '_' . $number, 'options' );
			if ( ! is_string( $piece ) ) {
				return null; // a piece is missing: ask the database, and make the copy again next time
			}
			$this->collect( $piece, $first, $others, $ids );
		}
		return array_keys( $ids );
	}

	/**
	 * Adds to $ids the posts of one piece whose line holds every word.
	 *
	 * A piece is lines of "\n<post ID>|<its word list>".
	 *
	 * @param string          $piece  The piece.
	 * @param string          $first  The word to look for.
	 * @param string[]        $others The words to check in each line found.
	 * @param array<int,bool> $ids    Post ID => true, added to.
	 */
	private function collect( string $piece, string $first, array $others, array &$ids ): void {
		$length = strlen( $piece );
		$at     = 0;
		while ( $at < $length && false !== ( $hit = strpos( $piece, $first, $at ) ) ) {
			$start = strrpos( $piece, "\n", $hit - $length );
			$start = false === $start ? 0 : $start + 1;
			$end   = strpos( $piece, "\n", $hit );
			$end   = false === $end ? $length : $end;
			$bar   = strpos( $piece, '|', $start );

			if ( false === $bar || $bar > $end ) {
				$at = $end + 1;
				continue;
			}
			if ( $hit < $bar ) {
				$at = $bar; // found inside the post's ID, not in its words
				continue;
			}

			$line = substr( $piece, $bar, $end - $bar );
			$all  = true;
			foreach ( $others as $word ) {
				if ( false === strpos( $line, $word ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				$ids[ (int) substr( $piece, $start, $bar - $start ) ] = true;
			}
			$at = $end + 1;
		}
	}

	/**
	 * How many pieces the copy has; makes the copy when there is none. 0 when it cannot be had.
	 */
	private function pieces(): int {
		$head = get_option( self::HEAD );
		if ( is_array( $head ) && ! empty( $head['pieces'] ) ) {
			return (int) $head['pieces'];
		}
		if ( get_transient( self::MAKING_LOCK ) ) {
			return 0;
		}
		set_transient( self::MAKING_LOCK, 1, self::MAKING_TIME );
		$pieces = $this->make();
		delete_transient( self::MAKING_LOCK );
		return $pieces;
	}

	/**
	 * Reads every post's word list from its post meta and keeps them as pieces.
	 *
	 * @return int The number of pieces kept, 0 when there are no word lists or keeping failed.
	 */
	private function make(): int {
		$posts = new \WP_Query(
			[
				'post_type'              => 'any',
				'post_status'            => 'any',
				'fields'                 => 'ids',
				'nopaging'               => true,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => PdfText::WORDS_KEY,
						'compare' => 'EXISTS',
					],
				],
			]
		);

		$number = 0;
		$piece  = '';
		$count  = 0;
		foreach ( $posts->posts as $post_id ) {
			$post_id = (int) $post_id;
			$list    = remove_accents( $this->text->word_list( $post_id ) );
			// Reading one meta value loads all of the post's meta, the PDFs' full text included: let it go again.
			wp_cache_delete( $post_id, 'post_meta' );
			if ( '' === trim( $list ) ) {
				continue;
			}
			$line = "\n" . $post_id . '|' . str_replace( [ "\n", '|' ], ' ', $list );
			if ( '' !== $piece && strlen( $piece ) + strlen( $line ) > self::PIECE_BYTES ) {
				if ( ! $this->keep( ++$number, $piece ) ) {
					return 0;
				}
				$piece = '';
			}
			$piece .= $line;
			++$count;
		}
		if ( '' !== $piece && ! $this->keep( ++$number, $piece ) ) {
			return 0;
		}
		if ( ! $number ) {
			return 0;
		}

		// Pieces left over from a longer copy.
		for ( $old = $number + 1; false !== get_option( self::HEAD . '_' . $old ); $old++ ) {
			delete_option( self::HEAD . '_' . $old );
		}

		update_option(
			self::HEAD,
			[
				'pieces' => $number,
				'posts'  => $count,
				'made'   => time(),
			],
			false
		);
		return $number;
	}

	private function keep( int $number, string $piece ): bool {
		$name = self::HEAD . '_' . $number;
		// Not autoloaded: only a search reads it.
		update_option( $name, $piece, false );
		$kept = get_option( $name ) === $piece;
		wp_cache_delete( $name, 'options' );
		return $kept;
	}
}
