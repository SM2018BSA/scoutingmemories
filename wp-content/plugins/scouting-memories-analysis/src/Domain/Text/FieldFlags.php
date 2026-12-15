<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where in a memory a phrase was found, as bit flags.
 *
 * One job: name the bits, and the three groups the rest of the plugin asks about:
 *  - "primary": the title or the Subject field. The memory is ABOUT the phrase.
 *  - "typed": any field a person typed (title, excerpt, description, Subject field).
 *  - "about": typed, or repeated in the PDF text. Anything less is a passing mention.
 */
final class FieldFlags {

	public const TITLE        = 1;
	public const EXCERPT      = 2;
	public const CONTENT      = 4;
	public const SUBJECT      = 8;
	public const OCR          = 16;
	public const OCR_REPEATED = 32;

	public const PRIMARY = self::TITLE | self::SUBJECT;
	public const TYPED   = self::TITLE | self::EXCERPT | self::CONTENT | self::SUBJECT;
	public const ABOUT   = self::TYPED | self::OCR_REPEATED;

	/** @return array<int,string> Bit => the words a person reads. */
	public static function labels(): array {
		return array(
			self::TITLE        => 'Title',
			self::SUBJECT      => 'Subject field',
			self::CONTENT      => 'Description',
			self::EXCERPT      => 'Excerpt',
			self::OCR_REPEATED => 'PDF text (repeated)',
			self::OCR          => 'PDF text',
		);
	}

	/** The fields in a set of flags, in words: "Title, PDF text (repeated)". */
	public static function describe( int $flags ): string {
		$found = array();
		foreach ( self::labels() as $bit => $label ) {
			if ( self::OCR === $bit && ( $flags & self::OCR_REPEATED ) ) {
				continue;
			}
			if ( $flags & $bit ) {
				$found[] = $label;
			}
		}
		return implode( ', ', $found );
	}

	public static function is_primary( int $flags ): bool {
		return 0 !== ( $flags & self::PRIMARY );
	}

	/** About the phrase, but not in the title or Subject field. */
	public static function is_secondary( int $flags ): bool {
		return ! self::is_primary( $flags ) && 0 !== ( $flags & self::ABOUT );
	}
}
