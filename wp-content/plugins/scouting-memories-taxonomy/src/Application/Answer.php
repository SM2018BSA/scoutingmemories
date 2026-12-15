<?php
namespace ScoutingMemories\Taxonomy\Application;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one shape every action answers in (contract 5.7).
 *
 * One job: build array( 'ok' => bool, 'errors' => array( array( 'code', 'message' ) ), … ).
 * Nothing in this plugin throws across its boundary, and no WP_Error leaves it.
 */
final class Answer {

	public const NOT_ALLOWED      = 'not_allowed';
	public const NOT_FOUND        = 'not_found';
	public const INVALID          = 'invalid';
	public const CONFLICT         = 'conflict';
	public const BUSY             = 'busy';
	public const VERSION_MISMATCH = 'version_mismatch';

	/**
	 * @param array<string,mixed> $extra What the action adds (an entry key, a job number, …).
	 * @return array<string,mixed>
	 */
	public static function ok( array $extra = array() ): array {
		return array(
			'ok'     => true,
			'errors' => array(),
		) + $extra;
	}

	/**
	 * @param string|string[] $messages One sentence, or several, each plain and exact.
	 * @return array<string,mixed>
	 */
	public static function error( string $code, string|array $messages ): array {
		$errors = array();
		foreach ( (array) $messages as $message ) {
			$errors[] = array(
				'code'    => $code,
				'message' => (string) $message,
			);
		}
		return array(
			'ok'     => false,
			'errors' => $errors,
		);
	}

	/** @param array<string,mixed> $answer */
	public static function first_message( array $answer ): string {
		return (string) ( $answer['errors'][0]['message'] ?? '' );
	}
}
