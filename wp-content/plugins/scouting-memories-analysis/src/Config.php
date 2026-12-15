<?php
namespace ScoutingMemories\Analysis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads config/analysis-configuration.php and config/stop-words.php.
 *
 * One job: hand out the configured names and numbers. Each file is read once per request.
 */
final class Config {

	/** @var array<string,mixed>|null */
	private static ?array $values = null;

	/** @return array<string,string[]> Right => the roles that hold it. */
	public static function roles(): array {
		return (array) self::get( 'roles' );
	}

	public static function max_batch_size(): int {
		return (int) self::section( 'limits' )['batch_size'];
	}

	public static function max_time_limit(): int {
		return (int) self::section( 'limits' )['time_limit'];
	}

	/** @return string[] */
	public static function post_statuses(): array {
		return array_map( 'strval', (array) self::get( 'post_statuses' ) );
	}

	public static function meta_key( string $name ): string {
		return (string) ( self::section( 'meta_keys' )[ $name ] ?? '' );
	}

	/** @return array<string,string> Every configured taxonomy name => its label, in bit order. */
	public static function taxonomy_labels(): array {
		return array_map( 'strval', (array) self::get( 'taxonomies' ) );
	}

	/** The taxonomy's bit in the "filed under" flags: 1, 2, 4, ... or 0 when it is not configured. */
	public static function taxonomy_bit( string $taxonomy ): int {
		$position = array_search( $taxonomy, array_keys( self::taxonomy_labels() ), true );
		return false === $position ? 0 : 1 << (int) $position;
	}

	/** @return string[] state, council, camp, lodge. */
	public static function place_kinds(): array {
		return array_map( 'strval', (array) self::get( 'place_kinds' ) );
	}

	/** @return array{start:string,end:string} */
	public static function year_taxonomies(): array {
		$found = self::section( 'year_taxonomies' );
		return array(
			'start' => (string) ( $found['start'] ?? '' ),
			'end'   => (string) ( $found['end'] ?? '' ),
		);
	}

	/** @return string[] */
	public static function category_names(): array {
		return array_map( 'strval', (array) self::get( 'category_names' ) );
	}

	/** @return array<string,int> */
	public static function analysis(): array {
		return array_map( 'intval', self::section( 'analysis' ) );
	}

	/** @return array<string,int|float> */
	public static function candidates(): array {
		return self::section( 'candidates' );
	}

	/** @return array{kinds:string[],max_decades:int,concentration_share:float,together_share:float} */
	public static function coverage(): array {
		$found = self::section( 'coverage' );
		return array(
			'kinds'               => array_map( 'strval', (array) ( $found['kinds'] ?? array() ) ),
			'max_decades'         => max( 1, (int) ( $found['max_decades'] ?? 3 ) ),
			'concentration_share' => (float) ( $found['concentration_share'] ?? 0.25 ),
			'together_share'      => (float) ( $found['together_share'] ?? 0.8 ),
		);
	}

	/** @return array{smallest_sub_collection:int,much_the_same_share:float,supporting_memories:int,also_found:int,groups_shown:int} */
	public static function hierarchy(): array {
		$found = self::section( 'hierarchy' );
		return array(
			'smallest_sub_collection' => max( 1, (int) ( $found['smallest_sub_collection'] ?? 5 ) ),
			'much_the_same_share'     => (float) ( $found['much_the_same_share'] ?? 0.6 ),
			'supporting_memories'     => max( 1, min( 20, (int) ( $found['supporting_memories'] ?? 20 ) ) ),
			'also_found'              => max( 0, (int) ( $found['also_found'] ?? 8 ) ),
			'groups_shown'            => max( 1, (int) ( $found['groups_shown'] ?? 60 ) ),
		);
	}

	/**
	 * The lines the Recommended hierarchy examines (config/hierarchy-candidates.php).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function hierarchy_candidates(): array {
		return (array) require SMA_DIR . 'config/hierarchy-candidates.php';
	}

	/** The dictionary domain of a subject that fits no hint. */
	public static function general_domain(): string {
		return (string) self::get( 'general_domain' );
	}

	/** @return array<string,string> Words in a phrase => dictionary domain. */
	public static function domain_hints(): array {
		return array_map( 'strval', (array) self::get( 'domain_hints' ) );
	}

	/** @return array<string,true> Lower-case words that mean "nothing chosen". */
	public static function no_value_words(): array {
		return array_fill_keys( array_map( 'strtolower', array_map( 'strval', (array) self::get( 'no_value_words' ) ) ), true );
	}

	/**
	 * Words too general to be a candidate collection on their own (config/general-words.php).
	 *
	 * @return array<string,true>
	 */
	public static function general_words(): array {
		return array_fill_keys( array_map( 'strval', (array) require SMA_DIR . 'config/general-words.php' ), true );
	}

	/** @return string[] */
	public static function stop_words(): array {
		return array_map( 'strval', (array) require SMA_DIR . 'config/stop-words.php' );
	}

	/** @return array<string,mixed> */
	private static function section( string $key ): array {
		return (array) self::get( $key );
	}

	private static function get( string $key ): mixed {
		if ( null === self::$values ) {
			self::$values = (array) require SMA_DIR . 'config/analysis-configuration.php';
		}
		return self::$values[ $key ] ?? null;
	}
}
