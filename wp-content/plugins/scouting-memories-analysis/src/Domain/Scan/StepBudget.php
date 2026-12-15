<?php
namespace ScoutingMemories\Analysis\Domain\Scan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How much one step of a scan may do: so many memories, or so many seconds, whichever
 * comes first (shared contract, section 9: at most 25 memories or 20 seconds).
 *
 * One job: keep count and say when the step must end. A step always does at least one
 * piece of work, so a scan can never stand still.
 */
final class StepBudget {

	private int $done = 0;
	private float $started;

	/** @var callable():float */
	private $clock;

	/**
	 * @param int           $max_items How many memories at most.
	 * @param float         $seconds   How many seconds at most.
	 * @param callable|null $clock     Gives the time in seconds (for tests); the real clock when left out.
	 */
	public function __construct( private int $max_items, private float $seconds, ?callable $clock = null ) {
		$this->max_items = max( 1, $max_items );
		$this->seconds   = max( 0.0, $seconds );
		$this->clock     = $clock ?? static fn(): float => microtime( true );
		$this->started   = (float) ( $this->clock )();
	}

	/** One memory was read. */
	public function count_one(): void {
		++$this->done;
	}

	public function done(): int {
		return $this->done;
	}

	/** How many memories may still be read in this step. */
	public function items_left(): int {
		return max( 0, $this->max_items - $this->done );
	}

	/** True when the time is up. Asked between pieces of work, never in the middle of one. */
	public function time_is_up(): bool {
		return (float) ( $this->clock )() - $this->started >= $this->seconds;
	}

	/**
	 * True when half the time is gone. Asked between slices of database work: how long the
	 * next slice takes is not known beforehand, so a stage that works in slices stops here
	 * and leaves the other half for the slice that is running.
	 */
	public function half_time_is_up(): bool {
		return (float) ( $this->clock )() - $this->started >= $this->seconds / 2;
	}

	/** True when the step must end: enough memories read, or the time is up. */
	public function is_spent(): bool {
		return $this->done > 0 && ( $this->done >= $this->max_items || $this->time_is_up() );
	}
}
