<?php
namespace ScoutingMemories\Analysis\Domain\Contract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks another plugin's contract version (shared contract, section 1).
 *
 * One job: "does their version fit what we need?". It fits when the first number is the
 * same and the second number is at least the one needed.
 */
final class ContractVersion {

	public static function fits( string $theirs, string $needed ): bool {
		$their_parts  = array_map( 'intval', explode( '.', $theirs ) );
		$needed_parts = array_map( 'intval', explode( '.', $needed ) );
		if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $theirs ) ) {
			return false;
		}
		return $their_parts[0] === $needed_parts[0] && ( $their_parts[1] ?? 0 ) >= ( $needed_parts[1] ?? 0 );
	}
}
