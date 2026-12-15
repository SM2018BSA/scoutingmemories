<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Domain\Text\FieldFlags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phrases found together (table sma_cooccurrence).
 *
 * One job: for the strongest phrases of a scan, in how many memories people typed both of
 * them (title, Subject field, excerpt or description). PDF text is left out on purpose: a
 * long newsletter repeats hundreds of phrases, so every one of them would be "found with"
 * every other. Worked out inside the database from the plugin's own lists, a few phrases at
 * a time. A pair is kept once, with the lower row number first.
 */
final class CooccurrenceStore {

	/**
	 * Works out the pairs of some phrases with all the strongest phrases.
	 *
	 * @param int[] $some      The phrases to work out now (a few).
	 * @param int[] $strongest All the strongest phrases (500 at most).
	 */
	public function work_out( int $run_id, array $some, array $strongest, int $min_memories ): void {
		$some      = array_map( 'intval', $some );
		$strongest = array_slice( array_map( 'intval', $strongest ), 0, Sql::MAX_NUMBERS );
		if ( ! $some || ! $strongest ) {
			return;
		}
		$pairs     = Schema::table( 'term_documents' );
		$typed     = FieldFlags::TYPED;
		Sql::run(
			'INSERT INTO ' . Schema::table( 'cooccurrence' ) . " (run_id,term_a,term_b,documents)
			SELECT {$run_id}, a.term_id, b.term_id, COUNT(*) FROM {$pairs} a
			JOIN {$pairs} b ON b.post_id = a.post_id AND b.term_id > a.term_id
			WHERE a.term_id IN (" . implode( ',', $some ) . ') AND b.term_id IN (' . implode( ',', $strongest ) . ")
			AND (a.fields & {$typed}) <> 0 AND (b.fields & {$typed}) <> 0
			GROUP BY a.term_id, b.term_id HAVING COUNT(*) >= " . max( 1, $min_memories ) . '
			ON DUPLICATE KEY UPDATE documents = VALUES(documents)'
		); // Whole numbers only.
	}

	/**
	 * The phrases most often found with one phrase.
	 *
	 * @return array<int,array{term_id:int,term:string,memories:int}>
	 */
	public function partners( int $run_id, int $term_id, int $limit = 20 ): array {
		global $wpdb;
		$table = Schema::table( 'cooccurrence' );
		$terms = Schema::table( 'terms' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.id, t.term, c.documents FROM {$table} c JOIN {$terms} t ON t.id = IF( c.term_a = %d, c.term_b, c.term_a )
				WHERE c.run_id = %d AND ( c.term_a = %d OR c.term_b = %d ) ORDER BY c.documents DESC, t.term ASC LIMIT %d",
				$term_id,
				$run_id,
				$term_id,
				$term_id,
				max( 1, $limit )
			)
		);
		return array_map(
			static fn( object $row ): array => array(
				'term_id'  => (int) $row->id,
				'term'     => (string) $row->term,
				'memories' => (int) $row->documents,
			),
			$rows
		);
	}

	public function delete_run( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Schema::table( 'cooccurrence' ), array( 'run_id' => $run_id ) );
	}
}
