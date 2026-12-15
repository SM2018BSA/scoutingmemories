<?php
namespace ScoutingMemories\Analysis\Domain\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The stages a scan goes through, in order.
 *
 * One job: name them, say which follows which, and give each the words a person reads.
 * A scan of "titles and Subject field only" (mode "metadata") skips the PDF text stage.
 */
final class ScanStage {

	public const TYPED_FIELDS = 'typed_fields'; // Titles, descriptions, excerpts, Subject field, terms.
	public const VOCABULARY   = 'vocabulary';   // The approved subjects, when the Taxonomy plugin is on.
	public const PDF_TEXT     = 'pdf_text';     // The PDF text of each memory.
	public const COUNT        = 'count';        // In how many memories each phrase is, and its weight.
	public const PRUNE        = 'prune';        // Phrases in too few memories are dropped.
	public const TOGETHER     = 'together';     // Which strong phrases are found in the same memories.
	public const COVERAGE     = 'coverage';     // The distinct public memories of each council, camp, lodge, state and subject.
	public const RECOMMEND    = 'recommend';    // Candidate collections and recommendations.
	public const HIERARCHY    = 'hierarchy';    // The recommended collections and sub-collections.
	public const CLEANUP      = 'cleanup';      // Scans older than the newest three are removed.
	public const DONE         = 'done';

	public const MODE_METADATA = 'metadata';
	public const MODE_FULL     = 'full';

	/** @return string[] The stages of a scan in the given mode, in order. */
	public static function order( string $mode ): array {
		$stages = array( self::TYPED_FIELDS, self::VOCABULARY, self::PDF_TEXT, self::COUNT, self::PRUNE, self::TOGETHER, self::COVERAGE, self::RECOMMEND, self::HIERARCHY, self::CLEANUP, self::DONE );
		if ( self::MODE_FULL !== $mode ) {
			$stages = array_values( array_diff( $stages, array( self::PDF_TEXT ) ) );
		}
		return $stages;
	}

	public static function first(): string {
		return self::TYPED_FIELDS;
	}

	public static function after( string $stage, string $mode ): string {
		$order    = self::order( $mode );
		$position = array_search( $stage, $order, true );
		if ( false === $position || ! isset( $order[ $position + 1 ] ) ) {
			return self::DONE;
		}
		return $order[ $position + 1 ];
	}

	public static function is_mode( string $mode ): bool {
		return in_array( $mode, array( self::MODE_METADATA, self::MODE_FULL ), true );
	}

	/** @return array<string,string> Stage => what it is doing, in words. */
	public static function labels(): array {
		return array(
			self::TYPED_FIELDS => 'Reading titles, descriptions, the Subject field and terms',
			self::VOCABULARY   => 'Reading the approved subjects',
			self::PDF_TEXT     => 'Reading PDF text',
			self::COUNT        => 'Counting the memories each phrase is in',
			self::PRUNE        => 'Dropping phrases found in only one memory',
			self::TOGETHER     => 'Working out which phrases are found together',
			self::COVERAGE     => 'Counting the public memories of each council, camp, lodge, state and subject',
			self::RECOMMEND    => 'Working out candidate collections',
			self::HIERARCHY    => 'Working out the recommended collections and sub-collections',
			self::CLEANUP      => 'Removing scans older than the newest three',
			self::DONE         => 'Finished',
		);
	}

	public static function label( string $stage ): string {
		return self::labels()[ $stage ] ?? $stage;
	}

	/** @return array<string,string> Mode => the words a person reads. */
	public static function mode_labels(): array {
		return array(
			self::MODE_FULL     => 'Everything, with PDF text',
			self::MODE_METADATA => 'Titles, descriptions and the Subject field only (quick)',
		);
	}
}
