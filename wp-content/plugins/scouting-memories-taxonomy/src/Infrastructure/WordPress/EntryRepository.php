<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The historical dictionary, in the plugin's own tables wp_smt_entries and wp_smt_entry_terms.
 *
 * One job: keep and find dictionary entries. It writes only those two tables. It makes no
 * term and files nothing: approving an entry is the dictionary service's job.
 */
final class EntryRepository {

	/** @param array<string,mixed> $args status (string or string[]), domain, parent_entry_key, search, entry_keys, limit, offset. */
	public function find_all( array $args = array() ): array {
		global $wpdb;

		list( $where, $values ) = $this->filter( $args );
		$limit  = max( 1, min( 5000, (int) ( $args['limit'] ?? 5000 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$table  = Schema::table( 'entries' );
		$sql    = "SELECT e.* FROM {$table} e WHERE {$where} ORDER BY e.domain, e.canonical_name, e.id LIMIT %d OFFSET %d";

		$values[] = $limit;
		$values[] = $offset;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed pieces and placeholders only.
		return $this->hydrate( (array) $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A ) );
	}

	/** @param array<string,mixed> $args As find_all(); limit and offset make no difference. */
	public function count_all( array $args = array() ): int {
		global $wpdb;
		list( $where, $values ) = $this->filter( $args );
		$table = Schema::table( 'entries' );
		$sql   = "SELECT COUNT(*) FROM {$table} e WHERE {$where}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed pieces and placeholders only.
		return (int) $wpdb->get_var( $values ? $wpdb->prepare( $sql, $values ) : $sql );
	}

	/**
	 * The WHERE part of find_all() and count_all(), with its values.
	 *
	 * @param array<string,mixed> $args
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private function filter( array $args ): array {
		global $wpdb;

		$where  = array( '1=1' );
		$values = array();

		$statuses = array_filter( array_map( 'strval', (array) ( $args['status'] ?? array() ) ) );
		if ( $statuses ) {
			$where[] = 'e.status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$values  = array_merge( $values, array_values( $statuses ) );
		}
		if ( ! empty( $args['domain'] ) ) {
			$where[]  = 'e.domain = %s';
			$values[] = (string) $args['domain'];
		}
		if ( isset( $args['parent_entry_key'] ) && '' !== (string) $args['parent_entry_key'] ) {
			$parent   = $this->find_by_key( (string) $args['parent_entry_key'] );
			$where[]  = 'e.parent_id = %d';
			$values[] = $parent ? $parent->id : -1;
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( mb_substr( (string) $args['search'], 0, 100, 'UTF-8' ) ) . '%';
			$where[]  = '(e.canonical_name LIKE %s OR e.entry_key LIKE %s)';
			$values[] = $like;
			$values[] = $like;
		}
		// A key is at most 100 characters, so 100 keys keep the statement well under 16,000 characters.
		$keys = array_slice( array_filter( array_map( 'strval', (array) ( $args['entry_keys'] ?? array() ) ), static fn( string $key ): bool => '' !== $key && strlen( $key ) <= 100 ), 0, 100 );
		if ( $keys ) {
			$where[] = 'e.entry_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')';
			$values  = array_merge( $values, array_values( $keys ) );
		}
		return array( implode( ' AND ', $where ), $values );
	}

	/**
	 * The entry that already holds one of these names, as its name or as another name.
	 *
	 * Capitals make no difference. A deprecated entry holds nothing: its names are free.
	 *
	 * @param string[] $names
	 * @param int      $except_id An entry whose own names do not count (the one being renamed).
	 * @return array{entry:Entry,name:string}|null The first entry found, and the name it holds.
	 */
	public function holder_of_name( array $names, int $except_id = 0 ): ?array {
		global $wpdb;
		$lower  = static fn( string $name ): string => mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $name ) ), 'UTF-8' );
		$wanted = array();
		foreach ( $names as $name ) {
			if ( '' !== $lower( (string) $name ) ) {
				$wanted[ $lower( (string) $name ) ] = trim( (string) $name );
			}
		}
		$entries = Schema::table( 'entries' );
		$terms   = Schema::table( 'entry_terms' );
		// A name is at most 190 characters and stands twice in the statement: 30 at a time keeps it well under 16,000.
		foreach ( array_chunk( array_keys( $wanted ), 30 ) as $chunk ) {
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders -- the plugin's own table names and placeholders only.
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT e.id, e.canonical_name held FROM {$entries} e WHERE e.status <> %s AND LOWER( e.canonical_name ) IN ({$marks})
					UNION ALL
					SELECT e.id, t.value held FROM {$terms} t JOIN {$entries} e ON e.id = t.entry_id WHERE e.status <> %s AND t.kind = 'alias' AND LOWER( t.value ) IN ({$marks})
					ORDER BY id LIMIT 50",
					array_merge( array( Entry::DEPRECATED ), $chunk, array( Entry::DEPRECATED ), $chunk )
				),
				ARRAY_A
			);
			// phpcs:enable
			foreach ( $rows as $row ) {
				// The database may also ignore accents; only capitals are to be ignored.
				if ( (int) $row['id'] !== $except_id && isset( $wanted[ $lower( (string) $row['held'] ) ] ) ) {
					$entry = $this->find_by_id( (int) $row['id'] );
					if ( $entry ) {
						return array(
							'entry' => $entry,
							'name'  => (string) $row['held'],
						);
					}
				}
			}
		}
		return null;
	}

	public function find_by_key( string $entry_key ): ?Entry {
		global $wpdb;
		$table = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is the plugin's own.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE entry_key = %s", $entry_key ), ARRAY_A );
		return $row ? ( $this->hydrate( array( $row ) )[0] ?? null ) : null;
	}

	public function find_by_id( int $id ): ?Entry {
		global $wpdb;
		$table = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ? ( $this->hydrate( array( $row ) )[0] ?? null ) : null;
	}

	/** @return array<string,int> Status => how many entries. */
	public function counts(): array {
		global $wpdb;
		$table = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( "SELECT status, COUNT(*) n FROM {$table} GROUP BY status", ARRAY_A );
		return array_map( 'intval', array_column( $rows, 'n', 'status' ) );
	}

	/**
	 * Keep an entry: a new one is added, a known one (same key) is changed. Its other names
	 * and words are replaced by the ones given.
	 *
	 * @return int The entry's number.
	 */
	public function save( Entry $entry, int $user_id ): int {
		global $wpdb;

		$now    = current_time( 'mysql', true );
		$parent = '' !== $entry->parent_entry_key ? $this->find_by_key( $entry->parent_entry_key ) : null;
		$row    = array(
			'domain'              => $entry->domain,
			'canonical_name'      => $entry->canonical_name,
			'parent_id'           => $parent ? $parent->id : 0,
			'date_start'          => $entry->date_start,
			'date_end'            => $entry->date_end,
			'places'              => wp_json_encode( $entry->places ),
			'source_refs'         => wp_json_encode( $entry->source_refs ),
			'verification_status' => $entry->verification_status,
			'status'              => $entry->status,
			'term_id'             => $entry->term_id,
			'updated_at'          => $now,
		);

		$known = $this->find_by_key( $entry->entry_key );
		if ( $known ) {
			$wpdb->update( Schema::table( 'entries' ), $row, array( 'id' => $known->id ) );
			$id = $known->id;
		} else {
			$wpdb->insert(
				Schema::table( 'entries' ),
				$row + array(
					'entry_key'  => $entry->entry_key,
					'created_by' => $user_id,
					'created_at' => $now,
				)
			);
			$id = (int) $wpdb->insert_id;
		}

		foreach ( Entry::WORD_KINDS as $kind => $list ) {
			$this->replace_words( $id, $kind, $entry->$list, $user_id );
		}
		return $id;
	}

	/** Add one other name or word to an entry, unless it is already there. */
	public function add_word( int $entry_id, string $kind, string $value, int $user_id ): bool {
		global $wpdb;
		$value = trim( $value );
		if ( '' === $value || ! isset( Entry::WORD_KINDS[ $kind ] ) ) {
			return false;
		}
		$table = Schema::table( 'entry_terms' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE entry_id = %d AND kind = %s AND value = %s", $entry_id, $kind, $value ) ) ) {
			return false;
		}
		$wpdb->insert(
			$table,
			array(
				'entry_id'   => $entry_id,
				'kind'       => $kind,
				'value'      => mb_substr( $value, 0, 255 ),
				'created_by' => $user_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$wpdb->update( Schema::table( 'entries' ), array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $entry_id ) );
		return true;
	}

	/** Remove a candidate entry and its words. An entry that was ever approved is never removed. */
	/** Take one name or word off an entry. False when the entry has no such word. */
	public function remove_word( int $entry_id, string $kind, string $value ): bool {
		global $wpdb;
		$removed = (int) $wpdb->delete( Schema::table( 'entry_terms' ), array( 'entry_id' => $entry_id, 'kind' => $kind, 'value' => trim( $value ) ) );
		if ( $removed ) {
			$wpdb->update( Schema::table( 'entries' ), array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $entry_id ) );
		}
		return $removed > 0;
	}

	public function delete( int $entry_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'entry_terms' ), array( 'entry_id' => $entry_id ) );
		$wpdb->delete(
			Schema::table( 'entries' ),
			array(
				'id'     => $entry_id,
				'status' => Entry::CANDIDATE,
			)
		);
	}

	/** @param string[] $values */
	private function replace_words( int $entry_id, string $kind, array $values, int $user_id ): void {
		global $wpdb;
		$table = Schema::table( 'entry_terms' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$kept = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, value FROM {$table} WHERE entry_id = %d AND kind = %s", $entry_id, $kind ), ARRAY_A );

		$wanted = array();
		foreach ( $values as $value ) {
			$wanted[ mb_strtolower( $value, 'UTF-8' ) ] = $value;
		}
		foreach ( $kept as $row ) {
			$lower = mb_strtolower( (string) $row['value'], 'UTF-8' );
			if ( isset( $wanted[ $lower ] ) ) {
				unset( $wanted[ $lower ] );
			} else {
				$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
			}
		}
		foreach ( $wanted as $value ) {
			$wpdb->insert(
				$table,
				array(
					'entry_id'   => $entry_id,
					'kind'       => $kind,
					'value'      => mb_substr( $value, 0, 255 ),
					'created_by' => $user_id,
					'created_at' => current_time( 'mysql', true ),
				)
			);
		}
	}

	/**
	 * Rows into entries, with each one's words and its parent's key.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @return Entry[]
	 */
	private function hydrate( array $rows ): array {
		global $wpdb;
		if ( ! $rows ) {
			return array();
		}

		$ids        = array_map( 'intval', array_column( $rows, 'id' ) );
		$parent_ids = array_values( array_unique( array_filter( array_map( 'intval', array_column( $rows, 'parent_id' ) ) ) ) );
		$words      = array();
		$parents    = array();
		$terms      = Schema::table( 'entry_terms' );
		$entries    = Schema::table( 'entries' );

		foreach ( array_chunk( $ids, Config::limit( 'ids_per_statement' ) ) as $chunk ) {
			$list = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			foreach ( (array) $wpdb->get_results( "SELECT entry_id, kind, value FROM {$terms} WHERE entry_id IN ({$list}) ORDER BY id", ARRAY_A ) as $word ) {
				$words[ (int) $word['entry_id'] ][ (string) $word['kind'] ][] = (string) $word['value'];
			}
		}
		foreach ( array_chunk( $parent_ids, Config::limit( 'ids_per_statement' ) ) as $chunk ) {
			$list = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $wpdb->get_results( "SELECT id, entry_key FROM {$entries} WHERE id IN ({$list})", ARRAY_A ) as $parent ) {
				$parents[ (int) $parent['id'] ] = (string) $parent['entry_key'];
			}
		}

		$out = array();
		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$data = array(
				'id'                  => $id,
				'entry_key'           => (string) $row['entry_key'],
				'domain'              => (string) $row['domain'],
				'canonical_name'      => (string) $row['canonical_name'],
				'parent_entry_key'    => $parents[ (int) $row['parent_id'] ] ?? '',
				'date_start'          => (string) $row['date_start'],
				'date_end'            => (string) $row['date_end'],
				'places'              => json_decode( (string) $row['places'], true ) ?: array(),
				'source_refs'         => json_decode( (string) $row['source_refs'], true ) ?: array(),
				'verification_status' => (string) $row['verification_status'],
				'status'              => (string) $row['status'],
				'term_id'             => (int) $row['term_id'],
			);
			foreach ( Entry::WORD_KINDS as $kind => $list ) {
				$data[ $list ] = $words[ $id ][ $kind ] ?? array();
			}
			$out[] = Entry::from_array( $data );
		}
		return $out;
	}
}
