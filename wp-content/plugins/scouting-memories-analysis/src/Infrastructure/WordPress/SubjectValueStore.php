<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The values found in the Subject field (table sma_subject_values).
 *
 * One job: one row per spelling exactly as typed, with its plain form and in how many
 * memories it is. Two spellings of the same value share a plain form; that is what the
 * tidy-up report puts side by side. The Subject field itself is never changed.
 */
final class SubjectValueStore {

	private const MAX_LENGTH = 191;

	/**
	 * Adds to the counts of spellings.
	 *
	 * @param array<string,array{plain:string,memories:int,public:int}> $values Spelling as typed => its plain form and counts.
	 */
	public function add( int $run_id, array $values ): void {
		$rows = array();
		foreach ( $values as $raw => $value ) {
			$rows[] = '(' . $run_id . ',' . Sql::quote( self::fit( (string) $raw ) ) . ',' . Sql::quote( self::fit( (string) $value['plain'] ) ) . ',' . (int) $value['memories'] . ',' . (int) $value['public'] . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'subject_values' ) . ' (run_id,raw_value,normalized_value,documents,public_documents) VALUES',
			$rows,
			'ON DUPLICATE KEY UPDATE documents = documents + VALUES(documents), public_documents = public_documents + VALUES(public_documents)'
		);
	}

	/**
	 * Every spelling of a scan, most used first.
	 *
	 * @return array<int,array{raw:string,plain:string,memories:int,public:int}>
	 */
	public function all( int $run_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT raw_value, normalized_value, documents, public_documents FROM ' . Schema::table( 'subject_values' ) . ' WHERE run_id = %d ORDER BY documents DESC, raw_value ASC',
				$run_id
			)
		);
		return array_map(
			static fn( object $row ): array => array(
				'raw'      => (string) $row->raw_value,
				'plain'    => (string) $row->normalized_value,
				'memories' => (int) $row->documents,
				'public'   => (int) $row->public_documents,
			),
			$rows
		);
	}

	public function delete_run( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'subject_values' ), array( 'run_id' => $run_id ) );
	}

	/** A value cut to what the column holds (a very long Subject value is rare; its start is kept). */
	private static function fit( string $value ): string {
		return mb_substr( $value, 0, self::MAX_LENGTH, 'UTF-8' );
	}
}
