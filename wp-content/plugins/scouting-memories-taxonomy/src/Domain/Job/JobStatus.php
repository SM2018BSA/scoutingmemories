<?php
namespace ScoutingMemories\Taxonomy\Domain\Job;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The states a queue job passes through (contract section 9).
 *
 * One job: name the states and say which are final. A job works through its memories in
 * steps; in each step it reads them (extracting), cuts their text into words (normalizing),
 * runs the rules (matching) and applies the safeguards and keeps the results (validating).
 * When every memory is done it files what may be filed by itself (applying), then waits for
 * a historian (awaiting_review) or is finished (completed).
 */
final class JobStatus {

	public const PENDING         = 'pending';
	public const EXTRACTING      = 'extracting';
	public const NORMALIZING     = 'normalizing';
	public const MATCHING        = 'matching';
	public const VALIDATING      = 'validating';
	public const AWAITING_REVIEW = 'awaiting_review';
	public const APPLYING        = 'applying';
	public const COMPLETED       = 'completed';
	public const FAILED          = 'failed';
	public const CANCELLED       = 'cancelled';

	public const ALL = array(
		self::PENDING,
		self::EXTRACTING,
		self::NORMALIZING,
		self::MATCHING,
		self::VALIDATING,
		self::AWAITING_REVIEW,
		self::APPLYING,
		self::COMPLETED,
		self::FAILED,
		self::CANCELLED,
	);

	/** States in which the queue still has memories to work through. */
	public const WORKING = array( self::PENDING, self::EXTRACTING, self::NORMALIZING, self::MATCHING, self::VALIDATING, self::APPLYING );

	public static function is_working( string $status ): bool {
		return in_array( $status, self::WORKING, true );
	}

	/** Nothing more will happen to the job by itself. */
	public static function is_final( string $status ): bool {
		return in_array( $status, array( self::COMPLETED, self::FAILED, self::CANCELLED ), true );
	}
}
