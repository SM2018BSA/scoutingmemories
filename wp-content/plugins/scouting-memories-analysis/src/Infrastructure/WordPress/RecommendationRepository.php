<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The recommendations of a scan (table sma_recommendations).
 *
 * One job: store each recommendation and hand it back in the shape of the shared contract
 * (section 5.5, "sm-hds/recommendation/1"). Beside the contract's entries, each row keeps
 * this plugin's own notes for its own screens: "details" (why the score is what it is, what
 * it goes with), where it would belong, and who decided it when. Those never leave the
 * plugin through the API.
 *
 * A row belongs to one scan. What a person decided is also kept apart from the scans (see
 * DecisionStore) and written onto the rows of each new scan by apply_decisions().
 */
final class RecommendationRepository {

	public const SCHEMA = 'sm-hds/recommendation/1';

	public const TYPES    = array( 'subject', 'taxonomy_term', 'classification_rule', 'discovery_card' );
	public const STATUSES = array( 'new', 'approved', 'rejected', 'sent' );

	/**
	 * A line of the Recommended hierarchy. It is kept in the same table under a type of its
	 * own, so the lists and counts of the four contract types never hold it; outside this
	 * plugin it is given out as a "discovery_card" (see to_contract()).
	 */
	public const HIERARCHY = 'hierarchy';

	/**
	 * @param array<string,mixed> $signals  Contract 5.5 "signals".
	 * @param array<string,mixed> $evidence Contract 5.5 "evidence".
	 * @param array<string,mixed> $proposal A dictionary entry, a rule or a collection recommendation.
	 * @param array<string,mixed> $details  This plugin's own notes.
	 */
	public function add( int $run_id, string $type, string $subject_key, string $title, int $score, array $signals, array $evidence, array $proposal, array $details ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Schema::table( 'recommendations' ),
			array(
				'run_id'      => $run_id,
				'type'        => $type,
				'subject_key' => mb_substr( $subject_key, 0, 191, 'UTF-8' ),
				'title'       => mb_substr( $title, 0, 191, 'UTF-8' ),
				'score'       => max( 0, min( 100, $score ) ),
				'signals'     => (string) wp_json_encode( $signals ),
				'evidence'    => (string) wp_json_encode( $evidence ),
				'proposal'    => (string) wp_json_encode( $proposal ),
				'details'     => (string) wp_json_encode( $details ),
				'placement'   => (string) ( $details['placement'] ?? '' ),
				'status'      => 'new',
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Writes into a card's proposal which other recommended card it belongs inside (contract 5.6). */
	public function set_parent_card( int $card_id, int $parent_card_id ): void {
		global $wpdb;
		$table = Schema::table( 'recommendations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$proposal = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT proposal FROM {$table} WHERE id = %d AND type = 'discovery_card'", $card_id ) ), true );
		if ( ! is_array( $proposal ) ) {
			return;
		}
		$proposal['parent_recommendation_id'] = $parent_card_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $table, array( 'proposal' => (string) wp_json_encode( $proposal ) ), array( 'id' => $card_id ) );
	}

	/**
	 * Recommendations of a scan, highest score first.
	 *
	 * @param array{type?:string,status?:string,subject_key?:string,placement?:string,search?:string,limit?:int,offset?:int} $args
	 * @return array{total:int,rows:array<int,array<string,mixed>>} Each row is the contract's array plus "details" and "subject_key".
	 */
	public function page( int $run_id, array $args ): array {
		global $wpdb;
		$table = Schema::table( 'recommendations' );
		$where = array( 'run_id = ' . $run_id );

		if ( in_array( (string) ( $args['type'] ?? '' ), array_merge( self::TYPES, array( self::HIERARCHY ) ), true ) ) {
			$where[] = 'type = ' . Sql::quote( (string) $args['type'] );
		} else {
			$where[] = 'type <> ' . Sql::quote( self::HIERARCHY );
		}
		if ( in_array( (string) ( $args['status'] ?? '' ), self::STATUSES, true ) ) {
			$where[] = 'status = ' . Sql::quote( (string) $args['status'] );
		}
		if ( '' !== (string) ( $args['subject_key'] ?? '' ) ) {
			$where[] = 'subject_key = ' . Sql::quote( (string) $args['subject_key'] );
		}
		if ( '' !== trim( (string) ( $args['search'] ?? '' ) ) ) {
			$where[] = 'title LIKE ' . Sql::quote( '%' . $wpdb->esc_like( trim( (string) $args['search'] ) ) . '%' );
		}
		$limit  = max( 1, min( 500, (int) ( $args['limit'] ?? 50 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$filter = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built from whole numbers, fixed words and quoted values.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$filter}" );
		$order = self::HIERARCHY === ( $args['type'] ?? '' ) ? 'id ASC' : 'score DESC, id ASC';
		$rows  = (array) $wpdb->get_results( "SELECT * FROM {$table} WHERE {$filter} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
		// phpcs:enable

		return array(
			'total' => $total,
			'rows'  => array_map( array( self::class, 'shape' ), $rows ),
		);
	}

	/**
	 * One recommendation of a scan.
	 *
	 * @return array<string,mixed>|null The contract's array plus "details" and "subject_key".
	 */
	public function find( int $run_id, int $recommendation_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'recommendations' ) . ' WHERE run_id = %d AND id = %d', $run_id, $recommendation_id ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/**
	 * One recommendation, whichever scan it belongs to.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get( int $recommendation_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'recommendations' ) . ' WHERE id = %d', $recommendation_id ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	/**
	 * Some recommendations by their numbers, in the order asked for.
	 *
	 * @param int[] $recommendation_ids
	 * @return array<int,array<string,mixed>>
	 */
	public function by_ids( array $recommendation_ids ): array {
		global $wpdb;
		$found = array();
		foreach ( Sql::number_pieces( $recommendation_ids ) as $piece ) {
			$statement = Sql::note( 'SELECT * FROM ' . Schema::table( 'recommendations' ) . ' WHERE id IN (' . implode( ',', $piece ) . ')' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			foreach ( (array) $wpdb->get_results( $statement, ARRAY_A ) as $row ) {
				$found[ (int) $row['id'] ] = self::shape( $row );
			}
		}
		$ordered = array();
		foreach ( $recommendation_ids as $id ) {
			if ( isset( $found[ (int) $id ] ) ) {
				$ordered[] = $found[ (int) $id ];
			}
		}
		return $ordered;
	}

	/**
	 * Every recommendation a scan stored for some candidates.
	 *
	 * @param string[] $subject_keys 500 at most.
	 * @return array<string,array<int,array<string,mixed>>> Candidate key => its recommendations.
	 */
	public function of_candidates( int $run_id, array $subject_keys ): array {
		global $wpdb;
		$found = array();
		foreach ( Sql::pieces( array_map( array( Sql::class, 'quote' ), array_map( 'strval', $subject_keys ) ), Sql::MAX_NUMBERS ) as $piece ) {
			$statement = Sql::note( 'SELECT * FROM ' . Schema::table( 'recommendations' ) . ' WHERE run_id = ' . $run_id . ' AND subject_key IN (' . implode( ',', $piece ) . ') ORDER BY id ASC' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- a whole number and quoted values.
			foreach ( (array) $wpdb->get_results( $statement, ARRAY_A ) as $row ) {
				$found[ (string) $row['subject_key'] ][] = self::shape( $row );
			}
		}
		return $found;
	}

	/** Writes a person's decision onto a recommendation. $status: new, approved or rejected. */
	public function decide( int $recommendation_id, string $status, int $user_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Schema::table( 'recommendations' ),
			array(
				'status'     => $status,
				'decided_by' => 'new' === $status ? 0 : $user_id,
				'decided_at' => 'new' === $status ? null : current_time( 'mysql', true ),
				'sent_ref'   => '',
				'sent_note'  => '',
			),
			array( 'id' => $recommendation_id )
		);
	}

	/** Marks a recommendation as handed on, with what the other plugin called it and said about it. */
	public function mark_sent( int $recommendation_id, string $reference, string $note = '' ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			Schema::table( 'recommendations' ),
			array(
				'status'    => 'sent',
				'sent_ref'  => mb_substr( $reference, 0, 191, 'UTF-8' ),
				'sent_note' => mb_substr( $note, 0, 191, 'UTF-8' ),
			),
			array( 'id' => $recommendation_id )
		);
	}

	/**
	 * Writes the decisions people made earlier onto the recommendations of a scan, so a new
	 * scan does not ask again about what was already approved, rejected or sent.
	 */
	public function apply_decisions( int $run_id ): void {
		Sql::run(
			'UPDATE ' . Schema::table( 'recommendations' ) . ' r JOIN ' . Schema::table( 'decisions' ) . " d ON d.type = r.type AND d.subject_key = r.subject_key
			SET r.status = d.status, r.decided_by = d.decided_by, r.decided_at = d.decided_at, r.sent_ref = d.sent_ref, r.sent_note = d.sent_note
			WHERE r.run_id = {$run_id} AND d.status IN ('approved','rejected','sent')"
		); // A whole number only.
	}

	/** How many recommendations of each type a scan made. @return array<string,int> */
	public function counts( int $run_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT type, COUNT(*) n FROM ' . Schema::table( 'recommendations' ) . ' WHERE run_id = %d AND type <> %s GROUP BY type', $run_id, self::HIERARCHY ) );
		$out  = array_fill_keys( self::TYPES, 0 );
		foreach ( $rows as $row ) {
			$out[ (string) $row->type ] = (int) $row->n;
		}
		return $out;
	}

	/** Removes the recommendations of one type from a scan. */
	public function delete_type( int $run_id, string $type ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete(
			Schema::table( 'recommendations' ),
			array(
				'run_id' => $run_id,
				'type'   => $type,
			)
		);
	}

	/**
	 * One recommendation of a scan, by its type and key.
	 *
	 * @return array<string,mixed>|null
	 */
	public function by_key( int $run_id, string $type, string $subject_key ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::table( 'recommendations' ) . ' WHERE run_id = %d AND type = %s AND subject_key = %s ORDER BY id ASC LIMIT 1', $run_id, $type, $subject_key ), ARRAY_A );
		return is_array( $row ) ? self::shape( $row ) : null;
	}

	public function delete_run( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'recommendations' ), array( 'run_id' => $run_id ) );
	}

	/**
	 * The contract's array for a recommendation, without this plugin's own notes.
	 *
	 * @param array<string,mixed> $row A row from page(), find() or get().
	 * @return array<string,mixed>
	 */
	public static function to_contract( array $row ): array {
		// Contract 5.5, version 1.3.0: who wrote it, and what the site does not hold for it.
		$row['origin']       = 'manual' === ( $row['details']['origin'] ?? '' ) ? 'manual' : 'scan';
		$row['missing_data'] = array_values( array_map( 'strval', (array) ( $row['details']['missing_data'] ?? array() ) ) );
		if ( self::HIERARCHY === $row['type'] ) {
			$row['type'] = 'discovery_card';
		}
		unset( $row['details'], $row['subject_key'], $row['placement'], $row['decided_by'], $row['decided_at'], $row['sent_ref'], $row['sent_note'] );
		return $row;
	}

	/**
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function shape( array $row ): array {
		return array(
			'schema'            => self::SCHEMA,
			'recommendation_id' => (int) $row['id'],
			'run_id'            => (int) $row['run_id'],
			'type'              => (string) $row['type'],
			'title'             => (string) $row['title'],
			'score'             => (int) $row['score'],
			'signals'           => (array) json_decode( (string) $row['signals'], true ),
			'evidence'          => (array) json_decode( (string) $row['evidence'], true ),
			'proposal'          => (array) json_decode( (string) $row['proposal'], true ),
			'status'            => (string) $row['status'],
			'details'           => (array) json_decode( (string) $row['details'], true ),
			'subject_key'       => (string) $row['subject_key'],
			'placement'         => (string) ( $row['placement'] ?? '' ),
			'decided_by'        => (int) ( $row['decided_by'] ?? 0 ),
			'decided_at'        => (string) ( $row['decided_at'] ?? '' ),
			'sent_ref'          => (string) ( $row['sent_ref'] ?? '' ),
			'sent_note'         => (string) ( $row['sent_note'] ?? '' ),
		);
	}
}
