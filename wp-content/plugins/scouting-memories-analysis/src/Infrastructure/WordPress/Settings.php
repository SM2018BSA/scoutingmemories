<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's own settings (option "sma_settings").
 *
 * One job: how big one step of a scan may be. The two numbers can be lowered here, never
 * raised above the limits of the shared contract (25 memories, 20 seconds). The option is
 * only written when a person presses Save; until then the limits themselves are used.
 */
final class Settings {

	public const OPTION = 'sma_settings';

	/** The smallest sub-collection is never set above this. */
	public const MAX_SMALLEST = 500;

	/**
	 * The smallest sub-collection: a collection under another is recommended from this many
	 * distinct public memories. Until a person saves another number, the configured one.
	 */
	public function smallest_sub_collection(): int {
		$stored = (array) get_option( self::OPTION, array() );
		$value  = isset( $stored['smallest_sub_collection'] ) ? (int) $stored['smallest_sub_collection'] : Config::hierarchy()['smallest_sub_collection'];
		return max( 1, min( self::MAX_SMALLEST, $value ) );
	}

	public function batch_size(): int {
		return $this->within( 'batch_size', Config::max_batch_size() );
	}

	public function time_limit(): int {
		return $this->within( 'time_limit', Config::max_time_limit() );
	}

	/**
	 * Everything a scan works with, kept with the scan so that every step of one scan uses
	 * the same numbers.
	 *
	 * @return array<string,int|float>
	 */
	public function for_a_scan(): array {
		return array_merge(
			Config::analysis(),
			Config::candidates(),
			array(
				'batch_size' => $this->batch_size(),
				'time_limit' => $this->time_limit(),
			)
		);
	}

	/** @return array<string,array{0:string,1:int}> Field => its name on the screen and its highest number. */
	public static function fields(): array {
		return array(
			'batch_size'              => array( 'Memories read in one step', Config::max_batch_size() ),
			'time_limit'              => array( 'Seconds one step may take', Config::max_time_limit() ),
			'smallest_sub_collection' => array( 'Smallest sub-collection', self::MAX_SMALLEST ),
		);
	}

	/**
	 * The first field that cannot be saved as it was typed; '' when all can.
	 *
	 * @param array<string,mixed> $input What the person typed, as text.
	 */
	public function refused_field( array $input ): string {
		foreach ( self::fields() as $key => $field ) {
			if ( 'smallest_sub_collection' === $key && ! array_key_exists( $key, $input ) ) {
				continue; // Not on the form that was sent: the number kept stays.
			}
			$typed = trim( (string) ( $input[ $key ] ?? '' ) );
			if ( 1 !== preg_match( '/^[0-9]{1,6}$/', $typed ) || (int) $typed < 1 || (int) $typed > $field[1] ) {
				return $key;
			}
		}
		return '';
	}

	/** Why a field was refused, in the words a person reads; '' for a field this plugin does not have. */
	public static function refusal( string $field, string $typed ): string {
		$known = self::fields()[ $field ] ?? null;
		if ( ! $known ) {
			return '';
		}
		return sprintf( '"%1$s" must be a whole number from 1 to %2$d. %3$s', $known[0], $known[1], '' === trim( $typed ) ? 'The box was empty.' : sprintf( 'You typed "%s".', trim( $typed ) ) );
	}

	/** @param array<string,mixed> $input What the person typed. */
	public function save( array $input ): void {
		update_option(
			self::OPTION,
			array(
				'batch_size'              => max( 1, min( Config::max_batch_size(), (int) ( $input['batch_size'] ?? Config::max_batch_size() ) ) ),
				'time_limit'              => max( 1, min( Config::max_time_limit(), (int) ( $input['time_limit'] ?? Config::max_time_limit() ) ) ),
				'smallest_sub_collection' => max( 1, min( self::MAX_SMALLEST, (int) ( $input['smallest_sub_collection'] ?? $this->smallest_sub_collection() ) ) ),
			),
			false
		);
	}

	private function within( string $key, int $limit ): int {
		$stored = (array) get_option( self::OPTION, array() );
		$value  = isset( $stored[ $key ] ) ? (int) $stored[ $key ] : $limit;
		return max( 1, min( $limit, $value ) );
	}
}
