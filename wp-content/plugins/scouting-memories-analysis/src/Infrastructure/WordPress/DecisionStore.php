<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What people decided about recommendations (table sma_decisions).
 *
 * One job: remember, apart from any scan, that a kind of recommendation for a candidate
 * was approved, rejected or handed on. A scan's own rows are removed when the scan gets
 * old; these stay, so the next scan knows what was already decided and nothing is sent to
 * another plugin twice.
 *
 * A decision is known by the kind of recommendation ("subject", "taxonomy_term",
 * "classification_rule", "discovery_card") and the candidate's key ("national-jamboree").
 */
final class DecisionStore {

	public const STATUSES = array( 'approved', 'rejected', 'sent' );

	/** Remembers a decision. $status: approved or rejected. */
	public function set( string $type, string $subject_key, string $title, string $status, int $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->replace(
			Schema::table( 'decisions' ),
			array(
				'type'        => $type,
				'subject_key' => mb_substr( $subject_key, 0, 191, 'UTF-8' ),
				'title'       => mb_substr( $title, 0, 191, 'UTF-8' ),
				'status'      => $status,
				'decided_by'  => $user_id,
				'decided_at'  => current_time( 'mysql', true ),
				'sent_ref'    => '',
				'sent_note'   => '',
			)
		);
	}

	/**
	 * Remembers that an approved recommendation was handed on, what the other plugin called
	 * it, and a short note of what the other plugin said about it (Domain\Recommendation\LeftOutTerms).
	 */
	public function mark_sent( string $type, string $subject_key, string $reference, string $note = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Schema::table( 'decisions' ),
			array(
				'status'    => 'sent',
				'sent_ref'  => mb_substr( $reference, 0, 191, 'UTF-8' ),
				'sent_note' => mb_substr( $note, 0, 191, 'UTF-8' ),
			),
			array(
				'type'        => $type,
				'subject_key' => $subject_key,
			)
		);
	}

	/** Forgets a decision: the recommendation is undecided again. */
	public function clear( string $type, string $subject_key ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Schema::table( 'decisions' ),
			array(
				'type'        => $type,
				'subject_key' => $subject_key,
			)
		);
	}

	/** @return array{type:string,subject_key:string,title:string,status:string,decided_by:int,decided_at:string,sent_ref:string,sent_note:string}|null */
	public function get( string $type, string $subject_key ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'decisions' ) . ' WHERE type = %s AND subject_key = %s', $type, $subject_key ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/** How many decisions of each state are remembered. @return array<string,int> */
	public function counts(): array {
		global $wpdb;
		$out = array_fill_keys( self::STATUSES, 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table name.
		foreach ( (array) $wpdb->get_results( 'SELECT status, COUNT(*) n FROM ' . Schema::table( 'decisions' ) . ' GROUP BY status' ) as $row ) {
			$out[ (string) $row->status ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array{type:string,subject_key:string,title:string,status:string,decided_by:int,decided_at:string,sent_ref:string,sent_note:string}
	 */
	private static function shape( array $row ): array {
		return array(
			'type'        => (string) $row['type'],
			'subject_key' => (string) $row['subject_key'],
			'title'       => (string) $row['title'],
			'status'      => (string) $row['status'],
			'decided_by'  => (int) $row['decided_by'],
			'decided_at'  => (string) $row['decided_at'],
			'sent_ref'    => (string) $row['sent_ref'],
			'sent_note'   => (string) ( $row['sent_note'] ?? '' ),
		);
	}
}
