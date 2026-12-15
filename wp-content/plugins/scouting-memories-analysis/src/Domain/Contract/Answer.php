<?php
namespace ScoutingMemories\Analysis\Domain\Contract;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The answer of anything that does something (shared contract, section 5.7):
 * [ 'ok' => bool, 'errors' => [ [ 'code' => string, 'message' => string ] ], ... ].
 *
 * One job: build that array. Codes: not_allowed, not_found, invalid, conflict, busy,
 * version_mismatch.
 */
final class Answer {

	/**
	 * @param array<string,mixed> $more What else the answer carries.
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}
	 */
	public static function ok( array $more = array() ): array {
		return array_merge(
			array(
				'ok'     => true,
				'errors' => array(),
			),
			$more
		);
	}

	/** @return array{ok:bool,errors:array<int,array{code:string,message:string}>} */
	public static function refusal( string $code, string $message ): array {
		return array(
			'ok'     => false,
			'errors' => array(
				array(
					'code'    => $code,
					'message' => $message,
				),
			),
		);
	}
}
