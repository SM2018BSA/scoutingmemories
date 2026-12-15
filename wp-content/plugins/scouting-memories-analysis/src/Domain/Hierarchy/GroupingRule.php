<?php
namespace ScoutingMemories\Analysis\Domain\Hierarchy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When names may be put in groups.
 *
 * One job: the rule. A grouping is recommended only when the site really holds what it
 * groups by: the Discovery plugin lists the method for the source, or the memories
 * themselves carry the terms (a state, a year). And only when it gives at least two groups:
 * one group is no grouping.
 */
final class GroupingRule {

	public const FEWEST_GROUPS = 2;

	/** The ways of grouping the memories themselves can answer: by the terms they carry. */
	public const FROM_MEMORIES = array( 'state', 'period' );

	/**
	 * @param string $method           state, region, period, program, organization_type, event_series, active_status or subject.
	 * @param int    $listed_groups    The groups Discovery lists for the method; 0 when it lists none or cannot be asked.
	 * @param int    $groups_in_memory The groups the memories' own terms give; 0 when they carry no such term.
	 */
	public static function allows( string $method, int $listed_groups, int $groups_in_memory ): bool {
		if ( $listed_groups >= self::FEWEST_GROUPS ) {
			return true;
		}
		return in_array( $method, self::FROM_MEMORIES, true ) && $groups_in_memory >= self::FEWEST_GROUPS;
	}

	/** Why a grouping is not recommended, in one sentence; '' when it is. */
	public static function refusal( string $method, int $listed_groups, int $groups_in_memory ): string {
		if ( self::allows( $method, $listed_groups, $groups_in_memory ) ) {
			return '';
		}
		if ( in_array( $method, self::FROM_MEMORIES, true ) && $groups_in_memory > 0 ) {
			return 'Only one group has memories. One group is no grouping.';
		}
		return 'The site does not hold what this grouping needs.';
	}
}
