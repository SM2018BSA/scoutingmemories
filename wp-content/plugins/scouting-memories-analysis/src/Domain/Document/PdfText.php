<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the PDF text kept with a memory.
 *
 * One job: know how one stored value is laid out. The first line is the PDF's document
 * key; the pages follow in order, each split from the next by a form-feed character; a page
 * not read yet holds only the "not read" character and is skipped. Every page carries its
 * PDF's document key, because a memory may have several PDFs (shared contract 5.1). The
 * value is only read.
 */
final class PdfText {

	private const PAGE_BREAK = "\f";
	private const NOT_READ   = "\x1A";

	/**
	 * @return array{key:string,pages:array<int,array{doc_key:string,page:int,text:string}>}|null Null when the value has no key line.
	 */
	public static function parse( string $value ): ?array {
		$cut = strpos( $value, "\n" );
		if ( false === $cut ) {
			return null;
		}
		$key   = trim( substr( $value, 0, $cut ) );
		$pages = array();
		foreach ( explode( self::PAGE_BREAK, substr( $value, $cut + 1 ) ) as $index => $text ) {
			if ( self::NOT_READ === $text || '' === trim( $text ) ) {
				continue;
			}
			$pages[] = array(
				'doc_key' => $key,
				'page'    => $index + 1,
				'text'    => $text,
			);
		}
		return array(
			'key'   => $key,
			'pages' => $pages,
		);
	}
}
