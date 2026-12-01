<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where in a memory's PDFs the typed words are: the pages, and the words around them.
 *
 * One job: post and words in, facts out, for the line a search result shows ("Found in the
 * PDF text, page 7: ...the words around it..."). No HTML is made here: a snippet comes as
 * pieces of plain text, each marked as a found word or not, and the theme draws them.
 */
final class PdfTextHits {

	/** How many pages are listed for one result, and how long a snippet is, in characters. */
	private const PAGES_SHOWN    = 3;
	private const SNIPPET_LENGTH = 160;

	private PdfText $text;

	public function __construct( PdfText $text ) {
		$this->text = $text;
	}

	/**
	 * @param int      $post_id The memory.
	 * @param string[] $words   Words cut by PdfText::words_of().
	 * @return array{pages:array<int,array{page:int,starts_cut:bool,ends_cut:bool,pieces:array<int,array{text:string,found:bool}>}>,more:int}
	 *         The pages holding the most of the words first; `more` is how many further pages hold them.
	 */
	public function for_post( int $post_id, array $words ): array {
		$hits = [];
		foreach ( $this->text->documents( $post_id ) as $document => $pages ) {
			foreach ( $pages as $page => $text ) {
				$found = $this->words_in( $text, $words );
				if ( $found ) {
					$hits[] = [
						'document' => $document,
						'page'     => (int) $page,
						'text'     => $text,
						'found'    => $found,
					];
				}
			}
		}
		usort(
			$hits,
			static function ( $a, $b ) {
				return [ count( $b['found'] ), $a['document'], $a['page'] ] <=> [ count( $a['found'] ), $b['document'], $b['page'] ];
			}
		);

		$shown = [];
		foreach ( array_slice( $hits, 0, self::PAGES_SHOWN ) as $hit ) {
			$shown[] = [ 'page' => $hit['page'] ] + $this->snippet( $hit['text'], $hit['found'] );
		}
		return [
			'pages' => $shown,
			'more'  => max( 0, count( $hits ) - self::PAGES_SHOWN ),
		];
	}

	/**
	 * Which of the words one page's text holds.
	 *
	 * @param string   $text  The page's text.
	 * @param string[] $words The words.
	 * @return string[]
	 */
	private function words_in( string $text, array $words ): array {
		// A long PDF has hundreds of pages. A word of plain letters and digits is looked for
		// byte by byte, which is many times quicker than first turning the page to lower case;
		// only a word with other letters (accents) needs that.
		$lower = null;
		$found = [];
		foreach ( $words as $word ) {
			if ( ! preg_match( '/[^[:ascii:]]/', $word ) ) {
				$holds = false !== stripos( $text, $word );
			} else {
				$lower = $lower ?? mb_strtolower( $text );
				$holds = false !== mb_strpos( $lower, $word );
			}
			if ( $holds ) {
				$found[] = $word;
			}
		}
		return $found;
	}

	/**
	 * About 160 characters around the first word found, cut into pieces at the found words.
	 *
	 * @param string   $text  The page's text.
	 * @param string[] $words The words found on the page.
	 * @return array{starts_cut:bool,ends_cut:bool,pieces:array<int,array{text:string,found:bool}>}
	 */
	private function snippet( string $text, array $words ): array {
		$text  = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		$at    = (int) mb_strpos( mb_strtolower( $text ), $words[0] );
		$start = max( 0, $at - (int) ( self::SNIPPET_LENGTH / 2 ) );
		if ( $start > 0 ) {
			// Begin at a word, not in the middle of one.
			$space = mb_strpos( $text, ' ', $start );
			$start = ( false !== $space && $space < $at ) ? $space + 1 : $start;
		}
		$piece  = mb_substr( $text, $start, self::SNIPPET_LENGTH );
		$quoted = array_map(
			static function ( $word ) {
				return preg_quote( $word, '/' );
			},
			$words
		);

		$pieces = [];
		foreach ( (array) preg_split( '/(' . implode( '|', $quoted ) . ')/iu', $piece, -1, PREG_SPLIT_DELIM_CAPTURE ) as $index => $part ) {
			if ( '' !== $part ) {
				$pieces[] = [
					'text'  => $part,
					'found' => (bool) ( $index % 2 ),
				];
			}
		}
		return [
			'starts_cut' => $start > 0,
			'ends_cut'   => mb_strlen( $text ) > $start + self::SNIPPET_LENGTH,
			'pieces'     => $pieces,
		];
	}
}
