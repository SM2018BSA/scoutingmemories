<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What each memory of a scan is filed under (table sma_filings).
 *
 * One job: keep one row per memory and term (category, state, council, camp, lodge,
 * approved subject) and per decade, and give them back as sets of public memories. Two
 * terms that stand for one name share a "name_key" and are counted together. Only this
 * plugin's own table is written.
 */
final class FilingStore {

	/**
	 * @param array<int,array{post_id:int,is_public:bool,kind:string,slug:string,name_key:string,term_name:string}> $rows
	 */
	public function add( int $run_id, array $rows ): void {
		$values = array();
		foreach ( $rows as $row ) {
			$values[] = '(' . $run_id . ',' . (int) $row['post_id'] . ',' . Sql::quote( (string) $row['kind'] ) . ',' . Sql::quote( mb_substr( (string) $row['slug'], 0, 191, 'UTF-8' ) ) . ','
				. Sql::quote( mb_substr( (string) $row['name_key'], 0, 191, 'UTF-8' ) ) . ',' . Sql::quote( mb_substr( (string) $row['term_name'], 0, 191, 'UTF-8' ) ) . ',' . ( $row['is_public'] ? 1 : 0 ) . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'filings' ) . ' (run_id,post_id,kind,slug,name_key,term_name,is_public) VALUES',
			$values,
			'ON DUPLICATE KEY UPDATE name_key = VALUES(name_key), term_name = VALUES(term_name), is_public = VALUES(is_public)'
		);
	}

	/**
	 * The public memories of every name of some kinds.
	 *
	 * @param string[] $kinds
	 * @return array<string,array<string,array<int,true>>> Kind => name key => memories (post numbers as keys).
	 */
	public function sets( int $run_id, array $kinds ): array {
		global $wpdb;
		$sets = array_fill_keys( $kinds, array() );
		if ( ! $kinds ) {
			return $sets;
		}
		$list = implode( ',', array_map( array( Sql::class, 'quote' ), $kinds ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a whole number and quoted fixed words.
		$rows = (array) $wpdb->get_results( Sql::note( 'SELECT kind, name_key, post_id FROM ' . Schema::table( 'filings' ) . " WHERE run_id = {$run_id} AND is_public = 1 AND kind IN ({$list})" ) );
		foreach ( $rows as $row ) {
			$sets[ (string) $row->kind ][ (string) $row->name_key ][ (int) $row->post_id ] = true;
		}
		return $sets;
	}

	/**
	 * Which name each term is counted under, and what the name is called.
	 *
	 * @param string[] $kinds
	 * @return array<string,array<string,array{name_key:string,term_name:string}>> Kind => term slug => its name.
	 */
	public function slugs( int $run_id, array $kinds ): array {
		global $wpdb;
		$out = array_fill_keys( $kinds, array() );
		if ( ! $kinds ) {
			return $out;
		}
		$list = implode( ',', array_map( array( Sql::class, 'quote' ), $kinds ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a whole number and quoted fixed words.
		$rows = (array) $wpdb->get_results( Sql::note( 'SELECT DISTINCT kind, slug, name_key, term_name FROM ' . Schema::table( 'filings' ) . " WHERE run_id = {$run_id} AND is_public = 1 AND kind IN ({$list})" ) );
		foreach ( $rows as $row ) {
			$out[ (string) $row->kind ][ (string) $row->slug ] = array(
				'name_key'  => (string) $row->name_key,
				'term_name' => (string) $row->term_name,
			);
		}
		return $out;
	}

	/**
	 * For each public memory, the names of one kind it is filed under.
	 *
	 * @return array<int,string[]> Post number => name keys.
	 */
	public function by_memory( int $run_id, string $kind ): array {
		$by = array();
		foreach ( $this->sets( $run_id, array( $kind ) )[ $kind ] as $name_key => $set ) {
			foreach ( $set as $post_id => $unused ) {
				$by[ $post_id ][] = (string) $name_key;
			}
		}
		return $by;
	}

	/**
	 * The names of some kinds that a public memory carries, with the terms counted under each.
	 *
	 * @param string[] $kinds
	 * @return array<int,array{kind:string,name_key:string,slugs:string[],term_names:string[]}> In a fixed order: kind, then name key.
	 */
	public function names( int $run_id, array $kinds, int $limit, int $offset ): array {
		global $wpdb;
		if ( ! $kinds ) {
			return array();
		}
		$list  = implode( ',', array_map( array( Sql::class, 'quote' ), $kinds ) );
		$limit = max( 1, $limit );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whole numbers and quoted fixed words.
		$names = (array) $wpdb->get_results(
			Sql::note( 'SELECT DISTINCT kind, name_key FROM ' . Schema::table( 'filings' ) . " WHERE run_id = {$run_id} AND is_public = 1 AND kind IN ({$list}) ORDER BY kind ASC, name_key ASC LIMIT {$limit} OFFSET " . max( 0, $offset ) )
		);
		$out = array();
		foreach ( $names as $name ) {
			$terms = (array) $wpdb->get_results(
				$wpdb->prepare( 'SELECT DISTINCT slug, term_name FROM ' . Schema::table( 'filings' ) . ' WHERE run_id = %d AND kind = %s AND name_key = %s ORDER BY slug ASC', $run_id, (string) $name->kind, (string) $name->name_key )
			);
			$out[] = array(
				'kind'       => (string) $name->kind,
				'name_key'   => (string) $name->name_key,
				'slugs'      => array_map( static fn( object $term ): string => (string) $term->slug, $terms ),
				'term_names' => array_map( static fn( object $term ): string => (string) $term->term_name, $terms ),
			);
		}
		// phpcs:enable
		return $out;
	}

	/** Removes a slice of a scan's rows. @return bool True when rows are left. */
	public function delete_slice( int $run_id, int $slice ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$gone = Sql::run( $wpdb->prepare( 'DELETE FROM ' . Schema::table( 'filings' ) . ' WHERE run_id = %d LIMIT %d', $run_id, max( 1, $slice ) ) );
		return $gone >= $slice;
	}
}
