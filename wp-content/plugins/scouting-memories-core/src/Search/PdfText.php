<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The text the OCR tool read from a memory's PDFs, as kept with the post.
 *
 * One job: reading that text. It is written on the OCR website and copied to this site as
 * post meta; nothing here writes it, and no PDF is opened. This class is the only one that
 * knows how the text is laid out:
 *
 *   _scouting_pdf_text   one value per PDF of the post: line 1 is the PDF's key, then its
 *                        pages in order, separated by a form feed (page 7 is the 7th piece).
 *                        A page not read yet holds only the NOT_READ character.
 *   _scouting_pdf_words  every different word of the post's PDFs, once, in lower case, with
 *                        a space on each side. Searching looks here: it is a fraction of the
 *                        size of the text.
 */
final class PdfText {

	public const TEXT_KEY  = '_scouting_pdf_text';
	public const WORDS_KEY = '_scouting_pdf_words';

	private const PAGE_BREAK = "\f";
	private const NOT_READ   = "\x1A";

	/**
	 * The words of a piece of text, cut the way the stored word list was cut: lower case,
	 * letters and digits only, two letters or more, each once.
	 *
	 * @return string[]
	 */
	public function words_of( string $text ): array {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values(
			array_unique(
				array_filter(
					(array) $words,
					static function ( $word ): bool {
						return mb_strlen( $word ) >= 2;
					}
				)
			)
		);
	}

	/**
	 * The post's word list, or '' when none of its PDFs has text.
	 */
	public function word_list( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::WORDS_KEY, true );
	}

	/**
	 * The read pages of each of the post's PDFs, in stored order.
	 *
	 * @return array<int,array<int,string>> One entry per PDF: page number => text.
	 */
	public function documents( int $post_id ): array {
		$documents = [];
		foreach ( (array) get_post_meta( $post_id, self::TEXT_KEY, false ) as $value ) {
			$value = (string) $value;
			$cut   = strpos( $value, "\n" );
			if ( false === $cut ) {
				continue;
			}
			$pages = [];
			foreach ( explode( self::PAGE_BREAK, substr( $value, $cut + 1 ) ) as $index => $text ) {
				if ( self::NOT_READ !== $text ) {
					$pages[ $index + 1 ] = $text;
				}
			}
			if ( $pages ) {
				$documents[] = $pages;
			}
		}
		return $documents;
	}
}
