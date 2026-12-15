<?php
namespace ScoutingMemories\Discovery\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plain text: the characters a visitor reads, with no HTML tag and no HTML entity.
 *
 * One job: turn a text that was given (by another plugin, or typed by a person) into the
 * text itself. An entity such as &quot; or &amp; becomes its character, a tag is taken out,
 * and a lone "<" or "&" stays what it is. Nothing is escaped here: a text is escaped at the
 * one moment it is printed, by the template that prints it (shared contract 5.6; decision
 * AD-25 of the Historical Discovery System).
 *
 * No WordPress in it.
 */
final class PlainText {

	/** One line: a title. Every run of spaces and line breaks becomes one space. */
	public static function line( $given ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', self::characters( $given ) ) );
	}

	/** A few lines: a card text. Line breaks are kept, with no more than one empty line in a row. */
	public static function lines( $given ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", self::characters( $given ) );
		$text = (string) preg_replace( '/[^\S\n]+/u', ' ', $text );
		$text = (string) preg_replace( '/ ?\n ?/', "\n", $text );
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", $text ) );
	}

	/** The characters of a text: entities turned into their characters, then every tag taken out. */
	private static function characters( $given ): string {
		if ( ! is_scalar( $given ) ) {
			return '';
		}
		$text = (string) $given;
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = mb_scrub( $text, 'UTF-8' );
		}

		// Entities first, so that a tag written as &lt;b&gt; is taken out like any other tag.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Until nothing changes: taking one tag out must not leave another one standing.
		do {
			$before = $text;
			// A script or a style goes with everything inside it; then comments; then any tag.
			$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $text );
			$text = (string) preg_replace( '/<!--.*?-->/s', '', $text );
			$text = (string) preg_replace( '#</?[a-zA-Z!?][^<>]*>#', '', $text );
		} while ( $text !== $before );

		// A space that only looks like one, and characters that are not text at all.
		$text = str_replace( "\u{00A0}", ' ', $text );
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
	}
}
