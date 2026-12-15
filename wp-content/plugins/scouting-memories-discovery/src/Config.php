<?php
namespace ScoutingMemories\Discovery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads config/integration-configuration.php.
 *
 * One job: hand out the configured names (the six categories, the entity types, the manager
 * roles). The file is read once per request.
 */
final class Config {

	/** @var array<string,mixed>|null */
	private static ?array $values = null;

	/** @return array<string,string> Category slug => the name visitors read, in page order. */
	public static function archival_categories(): array {
		return (array) self::get( 'archival_categories' );
	}

	/** @return array<string,array{one:string,many:string}> */
	public static function entity_types(): array {
		return (array) self::get( 'entity_types' );
	}

	/** @return string[] */
	public static function entity_type_names(): array {
		return array_map( 'strval', array_keys( self::entity_types() ) );
	}

	/** @return string[] */
	public static function reserved_taxonomies(): array {
		return (array) self::get( 'reserved_taxonomies' );
	}

	public static function max_terms_in_picker(): int {
		return (int) self::get( 'max_terms_in_picker' );
	}

	public static function picker_search_limit(): int {
		return max( 1, (int) self::get( 'picker_search_limit' ) );
	}

	/** The taxonomy of approved historical subjects (registered by the Taxonomy plugin, read here). */
	public static function subject_taxonomy(): string {
		return (string) self::get( 'subject_taxonomy' );
	}

	/** @return string[] */
	/**
	 * The directories of subjects in the General Index: kind => words, title and fields.
	 *
	 * @return array<string,array{one:string,many:string,title:string,domains:string[]}>
	 */
	public static function subject_directories(): array {
		return (array) self::get( 'subject_directories' );
	}

	public static function manager_roles(): array {
		return (array) self::get( 'manager_roles' );
	}

	private static function get( string $key ): mixed {
		if ( null === self::$values ) {
			self::$values = (array) require SMD_DIR . 'config/integration-configuration.php';
		}
		return self::$values[ $key ] ?? null;
	}
}
