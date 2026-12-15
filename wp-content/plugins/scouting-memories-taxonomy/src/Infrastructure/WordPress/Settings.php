<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's settings, in its one option smt_settings.
 *
 * One job: read and keep the two limits a person may lower: how many memories one queue
 * step reads, and how many seconds it may work. They can be lowered below the contract's
 * limits (25 memories, 20 seconds), never raised above them.
 */
final class Settings {

	public const OPTION = 'smt_settings';

	public function batch_size(): int {
		return $this->within( 'batch_size' );
	}

	public function batch_seconds(): int {
		return $this->within( 'batch_seconds' );
	}

	/** @param array<string,mixed> $values batch_size, batch_seconds. */
	public function save( array $values ): void {
		$kept = array();
		foreach ( array( 'batch_size', 'batch_seconds' ) as $name ) {
			$kept[ $name ] = max( 1, min( Config::limit( $name ), (int) ( $values[ $name ] ?? Config::limit( $name ) ) ) );
		}
		update_option( self::OPTION, $kept, false );
	}

	private function within( string $name ): int {
		$stored = (array) get_option( self::OPTION, array() );
		return max( 1, min( Config::limit( $name ), (int) ( $stored[ $name ] ?? Config::limit( $name ) ) ) );
	}
}
