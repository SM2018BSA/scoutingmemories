<?php
namespace ScoutingMemories\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads this plugin's classes on demand.
 *
 * One job: ScoutingMemories\Discovery\Some\Thing is read from src/Some/Thing.php (PSR-4).
 */
final class Autoloader {

	private const PREFIX = __NAMESPACE__ . '\\';

	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', substr( $class_name, strlen( self::PREFIX ) ) ) . '.php';
		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
}
