<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classification results and their evidence, in the plugin's own table wp_smt_results.
 *
 * One job: keep and find results, as plain arrays. A result is a suggestion with its
 * evidence and what a historian decided about it; keeping one changes no memory.
 */
final class ResultRepository {

	/** Characters one result's evidence may take in its statement. */
	private const EVIDENCE_ROOM = 10000;

	public const PENDING  = 'pending';
	public const APPROVED = 'approved';
	public const REJECTED = 'rejected';
	public const AUTO     = 'auto';

	/** The review queues of the Historian Review screen: queue => the reason or relationship it shows. */
	public const QUEUES = array( 'suggested', 'unknown', 'ambiguous', 'date_conflict', 'fuzzy', 'incidental', 'all' );

	/**
	 * @param array<string,mixed> $result A result in the contract's shape.
	 * @return int The stored result's number.
	 */
	public function add( int $job_id, array $result, int $entry_id, int $rule_id, string $review_status ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'results' ),
			array(
				'job_id'        => $job_id,
				'post_id'       => (int) $result['post_id'],
				'entry_id'      => $entry_id,
				'rule_id'       => $rule_id,
				'rule_version'  => (int) $result['rule_version'],
				'score'         => (int) $result['score'],
				'relationship'  => (string) $result['relationship'],
				'needs_review'  => empty( $result['needs_review'] ) ? 0 : 1,
				'reasons'       => wp_json_encode( array_values( (array) $result['reasons'] ) ),
				'evidence'      => self::evidence_json( array_values( (array) $result['evidence'] ), (int) ( $result['matches'] ?? 0 ) ),
				'content_hash'  => (string) $result['content_hash'],
				'review_status' => $review_status,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * A result's evidence as it is kept. No SQL statement may pass 16,000 characters, so when
	 * the pieces of evidence together are too long, the last ones are left out. The counts of
	 * a find in the text only (the last piece) are kept: they are what the result's score rests on.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	private static function evidence_json( array $items, int $matches ): string {
		do {
			$json = (string) wp_json_encode(
				array(
					'items'   => $items,
					'matches' => $matches,
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			if ( strlen( addslashes( $json ) ) <= self::EVIDENCE_ROOM ) {
				return $json;
			}
			$last = array_pop( $items );
			if ( $items && 'counts' === ( $last['field'] ?? '' ) ) {
				array_pop( $items );
				$items[] = $last;
			}
		} while ( $items );

		return (string) wp_json_encode(
			array(
				'items'   => array(),
				'matches' => $matches,
			)
		);
	}

	/** @return array<string,mixed>|null */
	public function find( int $result_id ): ?array {
		$rows = $this->find_by_ids( array( $result_id ) );
		return $rows[0] ?? null;
	}

	/**
	 * @param int[] $result_ids
	 * @return array<int,array<string,mixed>>
	 */
	public function find_by_ids( array $result_ids ): array {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( array_values( array_unique( array_filter( array_map( 'intval', $result_ids ) ) ) ), Config::limit( 'ids_per_statement' ) ) as $chunk ) {
			$list = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			$out = array_merge( $out, array_map( array( self::class, 'result' ), (array) $wpdb->get_results( self::select() . " WHERE r.id IN ({$list}) ORDER BY r.id", ARRAY_A ) ) );
		}
		return $out;
	}

	/**
	 * A page of results.
	 *
	 * @param array<string,mixed> $args job_id, dry_run (bool), review_status, queue, entry_id, post_id, unfiled (bool), page, per_page.
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function query( array $args ): array {
		global $wpdb;

		// Every statement goes through prepare(), so a literal percent sign is written twice.
		$where  = array( 'r.id > %d' );
		$values = array( 0 );

		if ( ! empty( $args['job_id'] ) ) {
			$where[]  = 'r.job_id = %d';
			$values[] = (int) $args['job_id'];
		}
		if ( isset( $args['dry_run'] ) ) {
			// A result with no job is a subject a contributor chose in a form: it is a real one.
			$where[]  = 'COALESCE( j.dry_run, 0 ) = %d';
			$values[] = $args['dry_run'] ? 1 : 0;
		}
		if ( ! empty( $args['review_status'] ) ) {
			$where[]  = 'r.review_status = %s';
			$values[] = (string) $args['review_status'];
		}
		if ( ! empty( $args['entry_id'] ) ) {
			$where[]  = 'r.entry_id = %d';
			$values[] = (int) $args['entry_id'];
		}
		if ( ! empty( $args['post_id'] ) ) {
			$where[]  = 'r.post_id = %d';
			$values[] = (int) $args['post_id'];
		}
		if ( ! empty( $args['unfiled'] ) ) {
			$where[] = "r.batch_id = ''";
		}
		switch ( (string) ( $args['queue'] ?? 'all' ) ) {
			case 'suggested':
				$where[] = "r.relationship IN ('primary','secondary') AND r.reasons NOT LIKE '%%unknown_entity%%' AND r.reasons NOT LIKE '%%date_conflict%%' AND r.reasons NOT LIKE '%%fuzzy_match%%'";
				break;
			case 'unknown':
				$where[] = "r.reasons LIKE '%%unknown_entity%%'";
				break;
			case 'ambiguous':
				$where[] = "r.relationship = 'ambiguous'";
				break;
			case 'date_conflict':
				$where[] = "r.reasons LIKE '%%date_conflict%%'";
				break;
			case 'fuzzy':
				$where[] = "r.reasons LIKE '%%fuzzy_match%%'";
				break;
			case 'incidental':
				$where[] = "r.relationship = 'incidental'";
				break;
		}

		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$results  = Schema::table( 'results' );
		$jobs     = Schema::table( 'jobs' );
		$filter   = implode( ' AND ', $where );

		// A result is shown and counted only while its memory is there (the join with the posts).
		$count_sql = "SELECT COUNT(*) FROM {$results} r JOIN {$wpdb->posts} p ON p.ID = r.post_id LEFT JOIN {$jobs} j ON j.id = r.job_id WHERE {$filter}";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed pieces and placeholders only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) );

		$values[] = $per_page;
		$values[] = ( $page - 1 ) * $per_page;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( self::select() . " WHERE {$filter} ORDER BY r.score DESC, r.id ASC LIMIT %d OFFSET %d", $values ), ARRAY_A );

		return array(
			'items' => array_map( array( self::class, 'result' ), $rows ),
			'total' => $total,
		);
	}

	/**
	 * How many results wait in each review queue (real jobs only), and how many are approved but not yet filed.
	 *
	 * @return array<string,int>
	 */
	public function queue_counts(): array {
		$counts = array();
		foreach ( array( 'suggested', 'unknown', 'ambiguous', 'date_conflict', 'fuzzy', 'incidental' ) as $queue ) {
			$counts[ $queue ] = $this->query(
				array(
					'queue'         => $queue,
					'review_status' => self::PENDING,
					'dry_run'       => false,
					'per_page'      => 1,
				)
			)['total'];
		}
		$counts['approved_unfiled'] = $this->query(
			array(
				'review_status' => self::APPROVED,
				'dry_run'       => false,
				'unfiled'       => true,
				'per_page'      => 1,
			)
		)['total'];
		return $counts;
	}

	/** @return array<string,int> For one job: how many results per relationship. */
	public function job_summary( int $job_id ): array {
		global $wpdb;
		$table = Schema::table( 'results' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.relationship, COUNT(*) n FROM {$table} r JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE r.job_id = %d GROUP BY r.relationship", $job_id ), ARRAY_A );
		return array_map( 'intval', array_column( $rows, 'n', 'relationship' ) );
	}

	/** How many of a job's results still wait for a historian. */
	public function pending_in_job( int $job_id ): int {
		global $wpdb;
		$table = Schema::table( 'results' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} r JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE r.job_id = %d AND r.review_status = %s", $job_id, self::PENDING ) );
	}

	/**
	 * What was already decided about a memory and a subject by a person or by an automatic
	 * rule, in any real job or by the contributor in a form (a result with no job): the
	 * newest decided result, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public function decided( int $post_id, int $entry_id ): ?array {
		global $wpdb;
		$results = Schema::table( 'results' );
		$jobs    = Schema::table( 'jobs' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT r.id, r.review_status, r.content_hash, r.rule_version, r.rule_id FROM {$results} r LEFT JOIN {$jobs} j ON j.id = r.job_id WHERE r.post_id = %d AND r.entry_id = %d AND COALESCE( j.dry_run, 0 ) = 0 AND r.review_status <> %s ORDER BY r.id DESC LIMIT 1", $post_id, $entry_id, self::PENDING ), ARRAY_A );
		return $row ?: null;
	}

	/** Remove the undecided results a real job, or an undone form choice, left for a memory: it is being classified afresh. */
	public function forget_pending_for_post( int $post_id ): void {
		global $wpdb;
		$results = Schema::table( 'results' );
		$jobs    = Schema::table( 'jobs' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE r FROM {$results} r LEFT JOIN {$jobs} j ON j.id = r.job_id WHERE r.post_id = %d AND r.review_status = %s AND COALESCE( j.dry_run, 0 ) = 0", $post_id, self::PENDING ) );
	}

	/** Remove the undecided results for a subject (its entry was merged into another). */
	public function forget_pending_for_entry( int $entry_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'results' ),
			array(
				'entry_id'      => $entry_id,
				'review_status' => self::PENDING,
			)
		);
	}

	/** How many results, of any kind, name this entry. */
	public function count_for_entry( int $entry_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'results' ) . ' WHERE entry_id = %d', $entry_id ) );
	}

	/** Remove every result for an entry that is itself being removed (a candidate merged into another). */
	public function forget_for_entry( int $entry_id ): void {
		global $wpdb;
		if ( $entry_id > 0 ) {
			$wpdb->delete( Schema::table( 'results' ), array( 'entry_id' => $entry_id ) );
		}
	}

	/** Remove what one job stored for one memory (a step that is run again starts clean). */
	public function forget_for_job_post( int $job_id, int $post_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'results' ),
			array(
				'job_id'        => $job_id,
				'post_id'       => $post_id,
				'review_status' => self::PENDING,
			)
		);
	}

	/** Remove everything a dry run stored. A dry run's results are a report, never a decision. */
	public function forget_job( int $job_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'results' ), array( 'job_id' => $job_id ) );
	}

	/** @param array<string,mixed> $changes Column => value. */
	public function update( int $result_id, array $changes ): void {
		global $wpdb;
		foreach ( array( 'reasons' ) as $json ) {
			if ( isset( $changes[ $json ] ) && is_array( $changes[ $json ] ) ) {
				$changes[ $json ] = wp_json_encode( array_values( $changes[ $json ] ) );
			}
		}
		$wpdb->update( Schema::table( 'results' ), $changes, array( 'id' => $result_id ) );
	}

	/**
	 * Mark results as belonging to a filing batch, or as belonging to none.
	 *
	 * @param int[] $result_ids
	 */
	public function set_batch( array $result_ids, string $batch_id ): void {
		global $wpdb;
		$table = Schema::table( 'results' );
		foreach ( array_chunk( array_values( array_filter( array_map( 'intval', $result_ids ) ) ), Config::limit( 'ids_per_statement' ) ) as $chunk ) {
			$list = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET batch_id = %s WHERE id IN ({$list})", $batch_id ) );
		}
	}

	/** After an undo: the batch's results wait for a historian again. */
	public function reopen_batch( string $batch_id ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'results' ),
			array(
				'batch_id'      => '',
				'review_status' => self::PENDING,
			),
			array( 'batch_id' => $batch_id )
		);
	}

	/** A memory was deleted for good: nothing that was found in it is kept. */
	public function forget_for_post( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'results' ), array( 'post_id' => $post_id ) );
	}

	/**
	 * Results of memories that are no longer there (deleted before this plugin listened, or
	 * by a tool that tells nobody) are removed.
	 *
	 * @return int How many were removed.
	 */
	public function forget_gone(): int {
		global $wpdb;
		$table = Schema::table( 'results' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table name of this plugin's own.
		return (int) $wpdb->query( "DELETE r FROM {$table} r LEFT JOIN {$wpdb->posts} p ON p.ID = r.post_id WHERE p.ID IS NULL" );
	}

	private static function select(): string {
		global $wpdb;
		$results = Schema::table( 'results' );
		$jobs    = Schema::table( 'jobs' );
		$entries = Schema::table( 'entries' );
		$rules   = Schema::table( 'rules' );
		return "SELECT r.*, j.dry_run, e.entry_key, e.canonical_name, e.status entry_status, e.term_id, ru.rule_key
			FROM {$results} r
			JOIN {$wpdb->posts} p ON p.ID = r.post_id
			LEFT JOIN {$jobs} j ON j.id = r.job_id
			LEFT JOIN {$entries} e ON e.id = r.entry_id
			LEFT JOIN {$rules} ru ON ru.id = r.rule_id";
	}

	/**
	 * A stored row as a result in the contract's shape, with what the review screens also need.
	 *
	 * @param array<string,mixed> $row
	 * @return array<string,mixed>
	 */
	private static function result( array $row ): array {
		$evidence = json_decode( (string) $row['evidence'], true ) ?: array();
		$approved = 'approved' === (string) ( $row['entry_status'] ?? '' );
		return array(
			'schema'         => 'sm-hds/classification-result/1',
			'post_id'        => (int) $row['post_id'],
			'entry_key'      => (string) ( $row['entry_key'] ?? '' ),
			'taxonomy'       => 'sm_subject',
			'term_slug'      => $approved ? (string) $row['entry_key'] : '',
			'rule_key'       => (string) ( $row['rule_key'] ?? '' ),
			'rule_version'   => (int) $row['rule_version'],
			'score'          => (int) $row['score'],
			'relationship'   => (string) $row['relationship'],
			'needs_review'   => (bool) $row['needs_review'],
			'reasons'        => json_decode( (string) $row['reasons'], true ) ?: array(),
			'evidence'       => (array) ( $evidence['items'] ?? array() ),
			'content_hash'   => (string) $row['content_hash'],
			'matches'        => (int) ( $evidence['matches'] ?? 0 ),
			'result_id'      => (int) $row['id'],
			'job_id'         => (int) $row['job_id'],
			'dry_run'        => (bool) ( $row['dry_run'] ?? false ),
			'entry_id'       => (int) $row['entry_id'],
			'entry_name'     => (string) ( $row['canonical_name'] ?? '' ),
			'entry_approved' => $approved,
			'term_id'        => (int) ( $row['term_id'] ?? 0 ),
			'review_status'  => (string) $row['review_status'],
			'reviewed_by'    => (int) $row['reviewed_by'],
			'reviewed_at'    => (string) ( $row['reviewed_at'] ?? '' ),
			'batch_id'       => (string) $row['batch_id'],
		);
	}
}
