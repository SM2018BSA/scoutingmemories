<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The coverage of each name (table sma_coverage).
 *
 * One job: keep, for every council, camp, lodge, state and approved subject a public
 * memory carries, the number of distinct public memories that are about it, that number
 * split by category, decade and state, and the passing mentions. Only this plugin's own
 * table is written.
 */
final class CoverageStore {

	/**
	 * @param array<int,array{kind:string,name_key:string,label:string,slugs:string[],public_documents:int,passing_documents:int,kind_share:float,by_category:array<string,int>,by_decade:array<string,int>,by_state:array<string,int>,notes:array<string,mixed>}> $rows
	 */
	public function add( int $run_id, array $rows ): void {
		$values = array();
		foreach ( $rows as $row ) {
			$values[] = '(' . $run_id . ',' . Sql::quote( (string) $row['kind'] ) . ',' . Sql::quote( mb_substr( (string) $row['name_key'], 0, 191, 'UTF-8' ) ) . ','
				. Sql::quote( mb_substr( (string) $row['label'], 0, 191, 'UTF-8' ) ) . ',' . Sql::quote( self::json( $row['slugs'] ) ) . ','
				. (int) $row['public_documents'] . ',' . (int) $row['passing_documents'] . ',' . number_format( min( 1, max( 0, (float) $row['kind_share'] ) ), 4, '.', '' ) . ','
				. Sql::quote( self::json( $row['by_category'] ) ) . ',' . Sql::quote( self::json( $row['by_decade'] ) ) . ',' . Sql::quote( self::json( $row['by_state'] ) ) . ','
				. Sql::quote( self::json( $row['notes'] ) ) . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'coverage' ) . ' (run_id,kind,name_key,label,slugs,public_documents,passing_documents,kind_share,by_category,by_decade,by_state,notes) VALUES',
			$values,
			'ON DUPLICATE KEY UPDATE label = VALUES(label), slugs = VALUES(slugs), public_documents = VALUES(public_documents), passing_documents = VALUES(passing_documents), kind_share = VALUES(kind_share), by_category = VALUES(by_category), by_decade = VALUES(by_decade), by_state = VALUES(by_state), notes = VALUES(notes)'
		);
	}

	/**
	 * One page of the names of a kind, most public memories first.
	 *
	 * @return array{total:int,rows:array<int,array<string,mixed>>}
	 */
	public function page( int $run_id, string $kind, string $search, int $limit, int $offset ): array {
		global $wpdb;
		$table = Schema::table( 'coverage' );
		$where = 'run_id = ' . $run_id . ' AND kind = ' . Sql::quote( $kind );
		if ( '' !== trim( $search ) ) {
			$where .= ' AND label LIKE ' . Sql::quote( '%' . $wpdb->esc_like( trim( $search ) ) . '%' );
		}
		$limit  = max( 1, min( 500, $limit ) );
		$offset = max( 0, $offset );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whole numbers and quoted values.
		$total = (int) $wpdb->get_var( Sql::note( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ) );
		$rows  = (array) $wpdb->get_results( Sql::note( "SELECT * FROM {$table} WHERE {$where} ORDER BY public_documents DESC, label ASC, id ASC LIMIT {$limit} OFFSET {$offset}" ), ARRAY_A );
		// phpcs:enable
		return array(
			'total' => $total,
			'rows'  => array_map( array( self::class, 'shape' ), $rows ),
		);
	}

	/**
	 * Every name of a kind, most public memories first.
	 *
	 * @return array<string,array<string,mixed>> Name key => its row.
	 */
	public function all( int $run_id, string $kind ): array {
		$out    = array();
		$offset = 0;
		do {
			$page = $this->page( $run_id, $kind, '', 500, $offset );
			foreach ( $page['rows'] as $row ) {
				$out[ (string) $row['name_key'] ] = $row;
			}
			$offset += 500;
		} while ( $offset < $page['total'] );
		return $out;
	}

	/** @return array<string,mixed>|null */
	public function find( int $run_id, string $kind, string $name_key ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'coverage' ) . ' WHERE run_id = %d AND kind = %s AND name_key = %s', $run_id, $kind, $name_key ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/** @return array<string,int> Kind => how many names of it have at least one public memory. */
	public function names_with_memories( int $run_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT kind, COUNT(*) n FROM ' . Schema::table( 'coverage' ) . ' WHERE run_id = %d AND public_documents > 0 GROUP BY kind', $run_id ) );
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (string) $row->kind ] = (int) $row->n;
		}
		return $out;
	}

	public function delete_run( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		Sql::run( $wpdb->prepare( 'DELETE FROM ' . Schema::table( 'coverage' ) . ' WHERE run_id = %d', $run_id ) );
	}

	/** @param array<string,mixed> $row */
	private static function shape( array $row ): array {
		foreach ( array( 'id', 'run_id', 'public_documents', 'passing_documents' ) as $number ) {
			$row[ $number ] = (int) $row[ $number ];
		}
		$row['kind_share'] = (float) $row['kind_share'];
		foreach ( array( 'slugs', 'by_category', 'by_decade', 'by_state', 'notes' ) as $list ) {
			$found        = json_decode( (string) $row[ $list ], true );
			$row[ $list ] = is_array( $found ) ? $found : array();
		}
		return $row;
	}

	/** @param array<int|string,mixed> $value */
	private static function json( array $value ): string {
		return (string) wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
