<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The recommendations a historian wrote by hand (table sma_manual).
 *
 * One job: keep them. They outlive every scan: each scan examines them again and shows
 * them in the tree with fresh numbers. Only this plugin's own table is written.
 */
final class ManualStore {

	/**
	 * @param array<string,mixed> $source What it lists: "lists" ("terms" or "phrases"), "conditions", "phrases", "inherit".
	 * @return string The line's key in the tree.
	 */
	public function add( string $title, string $parent_key, string $presentation, array $source, int $user_id ): string {
		global $wpdb;
		$table = Schema::table( 'manual' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$table,
			array(
				'tree_key'     => 'pending-' . wp_generate_uuid4(),
				'parent_key'   => mb_substr( $parent_key, 0, 191, 'UTF-8' ),
				'title'        => mb_substr( $title, 0, 191, 'UTF-8' ),
				'presentation' => mb_substr( $presentation, 0, 40, 'UTF-8' ),
				'source'       => (string) wp_json_encode( $source ),
				'created_by'   => $user_id,
				'created_at'   => current_time( 'mysql', true ),
			)
		);
		$key = 'manual-' . (int) $wpdb->insert_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $table, array( 'tree_key' => $key ), array( 'id' => (int) $wpdb->insert_id ) );
		return $key;
	}

	/** @return array<int,array{tree_key:string,parent_key:string,title:string,presentation:string,source:array<string,mixed>,created_by:int,created_at:string}> Oldest first. */
	public function all(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table name.
		$rows = (array) $wpdb->get_results( 'SELECT * FROM ' . Schema::table( 'manual' ) . ' ORDER BY id ASC LIMIT 500', ARRAY_A );
		return array_map( array( self::class, 'shape' ), $rows );
	}

	/** @return array{tree_key:string,parent_key:string,title:string,presentation:string,source:array<string,mixed>,created_by:int,created_at:string}|null */
	public function find( string $tree_key ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'manual' ) . ' WHERE tree_key = %s', $tree_key ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	public function delete( string $tree_key ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'manual' ), array( 'tree_key' => $tree_key ) );
	}

	/** @param array<string,mixed> $row */
	private static function shape( array $row ): array {
		$source = json_decode( (string) $row['source'], true );
		return array(
			'tree_key'     => (string) $row['tree_key'],
			'parent_key'   => (string) $row['parent_key'],
			'title'        => (string) $row['title'],
			'presentation' => (string) $row['presentation'],
			'source'       => is_array( $source ) ? $source : array(),
			'created_by'   => (int) $row['created_by'],
			'created_at'   => (string) $row['created_at'],
		);
	}
}
