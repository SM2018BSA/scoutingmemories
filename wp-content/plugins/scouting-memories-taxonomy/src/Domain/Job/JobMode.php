<?php
namespace ScoutingMemories\Taxonomy\Domain\Job;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The kinds of queue job (contract section 9). Each can be a dry run.
 *
 * One job: name the modes and say what each one reads.
 */
final class JobMode {

	public const FULL          = 'full';
	public const METADATA_ONLY = 'metadata_only';
	public const OCR           = 'ocr';
	public const UNCATEGORIZED = 'uncategorized';
	public const COLLECTION    = 'collection';
	public const POSTS         = 'posts';
	public const INCREMENTAL   = 'incremental';
	public const RECLASSIFY    = 'reclassify';

	/** Mode => what a person reads. */
	public const LABELS = array(
		self::FULL          => 'Every memory, with its PDF text',
		self::METADATA_ONLY => 'Every memory, without PDF text (title, Subject field, text, terms)',
		self::OCR           => 'Only memories that have PDF text',
		self::UNCATEGORIZED => 'Only memories not yet filed under any subject',
		self::COLLECTION    => 'The memories of one discovery collection',
		self::POSTS         => 'Chosen memories',
		self::INCREMENTAL   => 'Only memories that are new or were changed since they were last classified',
		self::RECLASSIFY    => 'Every memory again, even when nothing changed',
	);

	public static function is_mode( string $mode ): bool {
		return isset( self::LABELS[ $mode ] );
	}

	/** Whether the mode reads PDF text. */
	public static function reads_pdf_text( string $mode ): bool {
		return self::METADATA_ONLY !== $mode;
	}

	/** Whether the mode works from a list of memory numbers handed to it. */
	public static function needs_post_ids( string $mode ): bool {
		return self::POSTS === $mode || self::COLLECTION === $mode;
	}

	/** Whether a memory that has not changed since it was last classified is read again anyway. */
	public static function ignores_unchanged( string $mode ): bool {
		return self::RECLASSIFY === $mode || self::POSTS === $mode;
	}
}
