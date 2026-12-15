<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

use ScoutingMemories\Analysis\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lodge, camp, council and state index of Scouting Forms, for reading.
 *
 * One job: read the index through Scouting Forms' own read-only repository and answer two
 * questions: "which record is this term?" (a memory's term is spelled exactly like the
 * record's slug; a State term is the state's code or its entry number) and "what are all
 * the names in the index?". A record is known by its entry number, written the contract's
 * way: sf:lodge:5736. When two records share a slug, none is guessed. When Scouting Forms
 * is switched off, places are simply left out. Nothing is copied or stored.
 */
final class ScoutingFormsIndex {

	private const REPOSITORY = '\\ScoutingMemories\\Forms\\Models\\ArchiveRepository';

	private const METHODS = array(
		'lodge'   => 'getLodges',
		'camp'    => 'getCamps',
		'council' => 'getCouncils',
		'state'   => 'getStates',
	);

	/** @var array<string,array<string,array{ref:string,name:string}|null>> Per kind: term name => record, or null when two records share it. */
	private array $by_term = array();

	/** @var array<string,array<int,array{kind:string,ref:string,name:string}>> */
	private array $all = array();

	/** @var array<int,string> A state's record number => its two letters. */
	private array $state_codes = array();

	public function is_available(): bool {
		return is_callable( array( self::REPOSITORY, 'getLodges' ) );
	}

	/**
	 * The record a term stands for.
	 *
	 * @return array{ref:string,name:string}|null
	 */
	public function find( string $kind, string $term_name ): ?array {
		$this->load( $kind );
		return $this->by_term[ $kind ][ $term_name ] ?? null;
	}

	/** True when the index holds a record for a term, also when two records share the term and none can be named. */
	public function has_record( string $kind, string $term_name ): bool {
		$this->load( $kind );
		return array_key_exists( $term_name, $this->by_term[ $kind ] );
	}

	/**
	 * Every record of every kind.
	 *
	 * @return array<int,array{kind:string,ref:string,name:string}>
	 */
	public function all(): array {
		$out = array();
		foreach ( Config::place_kinds() as $kind ) {
			$this->load( $kind );
			$out = array_merge( $out, $this->all[ $kind ] ?? array() );
		}
		return $out;
	}

	/**
	 * The State term a state's record number stands for. The forms store a memory's State
	 * setting either as the state's two letters or as the number of its record.
	 *
	 * @return string The state's two letters, or "" when there is no such record.
	 */
	public function state_code( int $record_number ): string {
		$this->load( 'state' );
		return $this->state_codes[ $record_number ] ?? '';
	}

	/**
	 * The name a person knows a term by. For a state, council, camp or lodge that is the
	 * name its record has in the index ("New York" for the State term "336"); for any other
	 * term, and without the index, the term's own name made readable.
	 */
	public function term_label( string $taxonomy, string $term_name ): string {
		$record = in_array( $taxonomy, Config::place_kinds(), true ) ? $this->find( $taxonomy, $term_name ) : null;
		return $record ? $record['name'] : self::readable( $term_name );
	}

	/** A term's name made readable when it stands for no record: "camp_russell_385" becomes "camp russell". */
	public static function readable( string $term_name ): string {
		$name = (string) preg_replace( '/_\d*$/', '', trim( $term_name ) );
		return trim( str_replace( '_', ' ', $name ) );
	}

	private function load( string $kind ): void {
		if ( isset( $this->by_term[ $kind ] ) ) {
			return;
		}
		$this->by_term[ $kind ] = array();
		$this->all[ $kind ]     = array();
		if ( ! isset( self::METHODS[ $kind ] ) || ! is_callable( array( self::REPOSITORY, self::METHODS[ $kind ] ) ) ) {
			return;
		}

		foreach ( (array) call_user_func( array( self::REPOSITORY, self::METHODS[ $kind ] ) ) as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$name = trim( (string) ( $row['name'] ?? '' ) );
			if ( $id < 1 || '' === $name ) {
				continue;
			}
			$record               = array(
				'ref'  => 'sf:' . $kind . ':' . $id,
				'name' => $name,
			);
			$this->all[ $kind ][] = array( 'kind' => $kind ) + $record;

			if ( 'state' === $kind && '' !== trim( (string) ( $row['code'] ?? '' ) ) ) {
				$this->state_codes[ $id ] = trim( (string) $row['code'] );
			}

			// A State term is the state's code or its entry number; the others are the record's slug.
			$keys = 'state' === $kind
				? array( trim( (string) ( $row['code'] ?? '' ) ), (string) $id )
				: array( trim( (string) ( $row['slug'] ?? '' ) ) );
			foreach ( array_filter( $keys, 'strlen' ) as $key ) {
				$this->by_term[ $kind ][ $key ] = array_key_exists( $key, $this->by_term[ $kind ] ) ? null : $record;
			}
		}
	}
}
