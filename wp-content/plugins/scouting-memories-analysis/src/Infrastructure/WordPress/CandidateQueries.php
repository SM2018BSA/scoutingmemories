<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the candidates of a scan for the Card Discovery Laboratory.
 *
 * One job: one page of candidates, chosen by what a person asked to see. A candidate is
 * known by its "discovery_card" recommendation; the other recommendations stored for the
 * same candidate (a subject or term, a rule) share its key. Nothing here writes.
 */
final class CandidateQueries {

	/** What a person may ask to see. */
	public const SHOWS = array( 'open', 'approved', 'rejected', 'everyday', 'all' );

	/**
	 * @param array{show?:string,placement?:string,search?:string,limit?:int,offset?:int} $args
	 *        show: "open" (something about it is not decided yet; the default), "approved"
	 *        (something about it was approved or sent on), "rejected" (everything about it was
	 *        rejected), "everyday" (set aside as an everyday word), "all".
	 * @return array{total:int,ids:int[]} How many there are in all, and the numbers of this page's "discovery_card" recommendations, highest score first.
	 */
	public function page( int $run_id, array $args ): array {
		global $wpdb;
		$table    = Schema::table( 'recommendations' );
		$everyday = Schema::table( 'everyday_words' );
		$where    = array( 'r.run_id = ' . $run_id, "r.type = 'discovery_card'" );

		$other = "SELECT 1 FROM {$table} s WHERE s.run_id = r.run_id AND s.subject_key = r.subject_key";
		$show  = (string) ( $args['show'] ?? 'open' );
		switch ( in_array( $show, self::SHOWS, true ) ? $show : 'open' ) {
			case 'open':
				$where[] = 'e.phrase IS NULL';
				$where[] = "EXISTS ( {$other} AND s.status = 'new' )";
				break;
			case 'approved':
				$where[] = 'e.phrase IS NULL';
				$where[] = "EXISTS ( {$other} AND s.status IN ('approved','sent') )";
				break;
			case 'rejected':
				$where[] = 'e.phrase IS NULL';
				$where[] = "NOT EXISTS ( {$other} AND s.status <> 'rejected' )";
				break;
			case 'everyday':
				$where[] = 'e.phrase IS NOT NULL';
				break;
		}

		$placement = (string) ( $args['placement'] ?? '' );
		if ( '' !== $placement ) {
			$where[] = 'r.placement = ' . Sql::quote( $placement );
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( '' !== $search ) {
			$where[] = 'r.title LIKE ' . Sql::quote( '%' . $wpdb->esc_like( $search ) . '%' );
		}

		$limit  = max( 1, min( 200, (int) ( $args['limit'] ?? 25 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$from   = "{$table} r LEFT JOIN ( SELECT DISTINCT subject_key, 1 phrase FROM {$everyday} ) e ON e.subject_key = r.subject_key";
		$filter = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built from whole numbers, fixed words and quoted values.
		$total = (int) $wpdb->get_var( Sql::note( "SELECT COUNT(*) FROM {$from} WHERE {$filter}" ) );
		$ids   = array_map( 'intval', (array) $wpdb->get_col( Sql::note( "SELECT r.id FROM {$from} WHERE {$filter} ORDER BY r.score DESC, r.id ASC LIMIT {$limit} OFFSET {$offset}" ) ) );
		// phpcs:enable

		return array(
			'total' => $total,
			'ids'   => $ids,
		);
	}

	/**
	 * How many candidates of a scan are in each state.
	 *
	 * @return array{open:int,approved:int,rejected:int,everyday:int,all:int}
	 */
	public function counts( int $run_id ): array {
		$out = array();
		foreach ( self::SHOWS as $show ) {
			$out[ $show ] = $this->page(
				$run_id,
				array(
					'show'  => $show,
					'limit' => 1,
				)
			)['total'];
		}
		return $out;
	}
}
