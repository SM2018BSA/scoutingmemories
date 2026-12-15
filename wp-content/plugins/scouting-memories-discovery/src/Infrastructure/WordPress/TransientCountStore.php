<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Domain\Collection\CountStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remembered counts, kept in WordPress transients.
 *
 * One job: keep, for each collection, one short-lived note (a transient named
 * smd_count_<collection number>) holding the counts worked out for that collection's pages.
 * Forgetting a collection deletes its note. A note lasts a day at most, then WordPress drops
 * it by itself. Nothing but this plugin's own transients is ever written or deleted.
 *
 * Counts worked out during a page view are written once, as the page ends. If something was
 * forgotten while the page was being drawn, that page's counts are thrown away instead of
 * written, so a count from before a change is never put back.
 */
final class TransientCountStore implements CountStore {

	public const PREFIX = 'smd_count_';

	/** When anything was last forgotten (a transient of this plugin's own). */
	private const STAMP = 'smd_count_stamp';

	private const KEEP_FOR = DAY_IN_SECONDS;

	/** A note that grew past this many counts is started again. */
	private const MAX_COUNTS = 2000;

	/** @var array<int,array<string,int>> What is remembered, by collection. */
	private array $loaded = array();

	/** @var array<int,bool> Collections with counts not yet written. */
	private array $unsaved = array();

	/** The stamp as it was when this page view first read a note. */
	private ?string $stamp_seen = null;

	private bool $save_planned = false;

	public function get( int $collection_id, string $key ): ?int {
		$counts = $this->load( $collection_id );
		return isset( $counts[ $key ] ) ? (int) $counts[ $key ] : null;
	}

	public function set( int $collection_id, string $key, int $count ): void {
		if ( $collection_id < 1 ) {
			return;
		}
		$this->load( $collection_id );
		if ( count( $this->loaded[ $collection_id ] ) >= self::MAX_COUNTS ) {
			$this->loaded[ $collection_id ] = array();
		}
		$this->loaded[ $collection_id ][ $key ] = $count;
		$this->unsaved[ $collection_id ]        = true;

		if ( ! $this->save_planned ) {
			$this->save_planned = true;
			add_action( 'shutdown', array( $this, 'save' ), 20 );
		}
	}

	public function forget( int $collection_id ): void {
		if ( $collection_id < 1 ) {
			return;
		}
		delete_transient( self::PREFIX . $collection_id );
		$this->loaded[ $collection_id ] = array();
		unset( $this->unsaved[ $collection_id ] );

		// Tell every page view that is being drawn right now not to write what it worked out.
		$this->stamp_seen = (string) microtime( true ) . '-' . wp_rand();
		set_transient( self::STAMP, $this->stamp_seen, self::KEEP_FOR );
	}

	/** Writes what this page view worked out, unless something was forgotten meanwhile. */
	public function save(): void {
		if ( ! $this->unsaved ) {
			return;
		}
		if ( $this->stamp() !== $this->stamp_seen ) {
			$this->unsaved = array();
			return;
		}
		foreach ( array_keys( $this->unsaved ) as $collection_id ) {
			set_transient( self::PREFIX . $collection_id, $this->loaded[ $collection_id ], self::KEEP_FOR );
		}
		$this->unsaved = array();
	}

	/** @return array<string,int> */
	private function load( int $collection_id ): array {
		if ( $collection_id < 1 ) {
			return array();
		}
		if ( null === $this->stamp_seen ) {
			$this->stamp_seen = $this->stamp();
		}
		if ( ! isset( $this->loaded[ $collection_id ] ) ) {
			$stored                         = get_transient( self::PREFIX . $collection_id );
			$this->loaded[ $collection_id ] = is_array( $stored ) ? array_map( 'intval', $stored ) : array();
		}
		return $this->loaded[ $collection_id ];
	}

	private function stamp(): string {
		$stamp = get_transient( self::STAMP );
		return is_string( $stamp ) ? $stamp : '';
	}
}
