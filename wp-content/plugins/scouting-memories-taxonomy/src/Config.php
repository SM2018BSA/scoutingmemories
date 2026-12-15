<?php
namespace ScoutingMemories\Taxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads config/taxonomy-configuration.php.
 *
 * One job: hand out the configured names and limits. The file is read once per request.
 */
final class Config {

	/** @var array<string,mixed>|null */
	private static ?array $values = null;

	/** @return array<string,string[]> Right => the roles that hold it. */
	public static function rights(): array {
		return (array) self::get( 'rights' );
	}

	/** @return array<string,string> Domain slug => name. */
	public static function domains(): array {
		return (array) self::get( 'domains' );
	}

	/** @return string[] */
	public static function memory_statuses(): array {
		return (array) self::get( 'memory_statuses' );
	}

	/** @return array<string,string> Taxonomy => kind of place. */
	public static function place_taxonomies(): array {
		return (array) self::get( 'place_taxonomies' );
	}

	/** @return array{start:string,end:string} */
	public static function year_taxonomies(): array {
		return (array) self::get( 'year_taxonomies' );
	}

	public static function limit( string $name ): int {
		return (int) ( ( (array) self::get( 'limits' ) )[ $name ] ?? 0 );
	}

	/** @return array<string,int> */
	public static function default_scoring(): array {
		return (array) self::get( 'default_scoring' );
	}

	/** @return array<string,int> The numbers that weigh a subject found only in a memory's text (see TextWeight). */
	public static function text_weight(): array {
		return array_map( 'intval', (array) self::get( 'text_weight' ) );
	}

	public static function queue_group(): string {
		return (string) self::get( 'queue_group' );
	}

	public static function queue_hook(): string {
		return (string) self::get( 'queue_hook' );
	}

	/** @return array{entries:array<int,array<string,mixed>>,rules:array<int,array<string,mixed>>} The National Jamborees worked example. */
	public static function national_jamborees(): array {
		return (array) require SMT_DIR . 'config/national-jamborees.php';
	}

	private static function get( string $key ): mixed {
		if ( null === self::$values ) {
			self::$values = (array) require SMT_DIR . 'config/taxonomy-configuration.php';
		}
		return self::$values[ $key ] ?? null;
	}
}
