<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Contract\ContractVersion;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One of the other plugins' APIs, reached the way the shared contract says (section 6):
 * apply_filters( '<hook>', null ) gives an object, or null when that plugin is off.
 *
 * One job: say whether the API is there and its contract version fits, and call one of its
 * methods without letting anything it throws reach this plugin. No class, table or option
 * of the other plugin is named anywhere; only the hook and the method names of the contract.
 */
final class ContractApi {

	/**
	 * @param string $hook   "sm_taxonomy_api" or "sm_discovery_api".
	 * @param string $needed The lowest contract version this plugin can work with.
	 * @param string $name   The other plugin's name, for messages a person reads.
	 */
	public function __construct(
		private string $hook,
		private string $needed,
		private string $name
	) {}

	public function name(): string {
		return $this->name;
	}

	/** "on", "off" or "version" (on, but its contract version does not fit). */
	public function state(): string {
		$api = $this->api();
		if ( null === $api ) {
			return 'off';
		}
		return ContractVersion::fits( $this->version_of( $api ), $this->needed ) ? 'on' : 'version';
	}

	public function reported_version(): string {
		$api = $this->api();
		return null === $api ? '' : $this->version_of( $api );
	}

	/** True when the API is on, its version fits and it has the method. */
	public function offers( string $method ): bool {
		return 'on' === $this->state() && is_callable( array( $this->api(), $method ) );
	}

	/**
	 * Calls a method. Null when the API is off, does not fit, lacks the method, or threw.
	 *
	 * @param mixed ...$arguments
	 * @return mixed
	 */
	public function call( string $method, ...$arguments ) {
		if ( ! $this->offers( $method ) ) {
			return null;
		}
		try {
			return $this->api()->{$method}( ...$arguments );
		} catch ( \Throwable $error ) {
			return null;
		}
	}

	/**
	 * Calls a method that does something and answers in the shape of contract 5.7. When the
	 * call cannot be made, the answer says why in the same shape.
	 *
	 * @param mixed ...$arguments
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}
	 */
	public function ask( string $method, ...$arguments ): array {
		$unavailable = $this->why_unavailable( $method );
		if ( null !== $unavailable ) {
			return $unavailable;
		}
		try {
			$answer = $this->api()->{$method}( ...$arguments );
		} catch ( \Throwable $error ) {
			return Answer::refusal( 'invalid', sprintf( '%s could not do this: %s', $this->name, $error->getMessage() ) );
		}
		if ( ! is_array( $answer ) || ! isset( $answer['ok'] ) ) {
			return Answer::refusal( 'invalid', sprintf( '%s gave an answer this plugin cannot read.', $this->name ) );
		}
		$answer['ok']     = (bool) $answer['ok'];
		$answer['errors'] = array_values(
			array_map(
				static fn( $one ): array => array(
					'code'    => (string) ( is_array( $one ) ? ( $one['code'] ?? 'invalid' ) : 'invalid' ),
					'message' => (string) ( is_array( $one ) ? ( $one['message'] ?? '' ) : '' ),
				),
				(array) ( $answer['errors'] ?? array() )
			)
		);
		return $answer;
	}

	/**
	 * Why a method cannot be called, in the shape of contract 5.7; null when it can.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}|null
	 */
	public function why_unavailable( string $method ): ?array {
		switch ( $this->state() ) {
			case 'off':
				return Answer::refusal( 'not_found', sprintf( '%s is not switched on.', $this->name ) );
			case 'version':
				return Answer::refusal( 'version_mismatch', sprintf( '%s follows contract %s and this plugin needs %s, so it is not used.', $this->name, $this->reported_version(), $this->needed ) );
		}
		if ( ! is_callable( array( $this->api(), $method ) ) ) {
			return Answer::refusal( 'not_found', sprintf( '%s is switched on, but it does not offer this yet.', $this->name ) );
		}
		return null;
	}


	private function api(): ?object {
		$api = apply_filters( $this->hook, null );
		return is_object( $api ) ? $api : null;
	}

	private function version_of( object $api ): string {
		if ( ! is_callable( array( $api, 'contract_version' ) ) ) {
			return '';
		}
		try {
			return (string) $api->contract_version();
		} catch ( \Throwable $error ) {
			return '';
		}
	}
}
