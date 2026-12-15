<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lodge, camp, council and state index of Scouting Forms.
 *
 * One job: turn the name of one of a memory's place tags into the index record it stands
 * for, as the contract's reference (sf:council:571) and the name a person reads. It reads
 * the index through Scouting Forms' own read-only lists and keeps nothing. A tag is tied to
 * a record the way the site has always done it: the tag's name is the record's slug (for a
 * state: its code, or the record's number). When Scouting Forms is off, or a tag fits no
 * record, the reference is empty and place conditions simply do not match.
 */
final class PlaceIndexAdapter {

	private const REPOSITORY = '\\ScoutingMemories\\Forms\\Models\\ArchiveRepository';

	/** The list each kind of record is read with. Only these four reading methods are ever called. */
	private const METHODS = array(
		'lodge'   => 'getLodges',
		'camp'    => 'getCamps',
		'council' => 'getCouncils',
		'state'   => 'getStates',
	);

	/** @var array<string,array<string,array{ref:string,name:string}>> Kind => tag name => record. */
	private array $loaded = array();

	public function is_available(): bool {
		return is_callable( array( self::REPOSITORY, 'getCouncils' ) );
	}

	/** @return array{kind:string,ref:string,name:string} */
	public function place( string $kind, string $tag_name ): array {
		$record = $this->records( $kind )[ $tag_name ] ?? null;
		return array(
			'kind' => $kind,
			'ref'  => $record['ref'] ?? '',
			'name' => $record['name'] ?? $tag_name,
		);
	}

	/** Whether a reference such as sf:council:571 names a record the index holds. */
	public function knows( string $ref ): bool {
		$parts = explode( ':', $ref );
		if ( 3 !== count( $parts ) || 'sf' !== $parts[0] ) {
			return false;
		}
		foreach ( $this->records( $parts[1] ) as $record ) {
			if ( $record['ref'] === $ref ) {
				return true;
			}
		}
		return false;
	}

	/** @return array<string,array{ref:string,name:string}> Tag name => record, read once per request. */
	private function records( string $kind ): array {
		if ( isset( $this->loaded[ $kind ] ) ) {
			return $this->loaded[ $kind ];
		}
		$this->loaded[ $kind ] = array();
		if ( ! isset( self::METHODS[ $kind ] ) || ! is_callable( array( self::REPOSITORY, self::METHODS[ $kind ] ) ) ) {
			return array();
		}
		foreach ( (array) call_user_func( array( self::REPOSITORY, self::METHODS[ $kind ] ) ) as $row ) {
			$id   = (int) ( $row['id'] ?? 0 );
			$name = trim( (string) ( $row['display_name'] ?? $row['name'] ?? '' ) );
			if ( $id < 1 || '' === $name ) {
				continue;
			}
			$record = array(
				'ref'  => 'sf:' . $kind . ':' . $id,
				'name' => $name,
			);
			if ( 'state' === $kind ) {
				// A state tag is the state's code ("NY") or, on older memories, the record's number.
				$tags = array_filter( array( trim( (string) ( $row['code'] ?? '' ) ), (string) $id ) );
			} else {
				$tags = array_filter( array( trim( (string) ( $row['slug'] ?? '' ) ) ) );
			}
			foreach ( $tags as $tag ) {
				// Two records sharing one slug (the index has a few): the first one read keeps it.
				$this->loaded[ $kind ][ $tag ] ??= $record;
			}
		}
		return $this->loaded[ $kind ];
	}
}
