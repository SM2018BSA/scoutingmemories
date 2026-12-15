<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Domain\Text\FieldFlags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes the phrases of a scan (tables sma_terms and sma_term_documents).
 *
 * One job: store what a scan finds. While memories are being read, each phrase gets one
 * row, and each "this memory is about this phrase" gets one row; a passing mention in PDF
 * text only raises three counters on the phrase. When reading is over, the totals of every
 * phrase (in how many memories, how many of them public, in how many titles, its weight)
 * are worked out from those rows, a slice of phrases at a time.
 */
final class TermStore {

	/**
	 * Adds the phrases that are not there yet.
	 *
	 * @param string[] $phrases
	 * @param bool     $typed   True when the phrases come from a field a person typed.
	 */
	public function add( int $run_id, array $phrases, bool $typed ): void {
		$rows = array();
		foreach ( $phrases as $phrase ) {
			$phrase = (string) $phrase;
			$rows[] = '(' . $run_id . ',' . Sql::quote( $phrase ) . ',' . ( substr_count( $phrase, ' ' ) + 1 ) . ',' . ( $typed ? 1 : 0 ) . ')';
		}
		Sql::write_rows( 'INSERT IGNORE INTO ' . Schema::table( 'terms' ) . ' (run_id,term,words,typed) VALUES', $rows );
	}

	/**
	 * The row numbers of phrases.
	 *
	 * @param string[] $phrases
	 * @return array<string,int> Phrase => row number.
	 */
	public function ids( int $run_id, array $phrases ): array {
		global $wpdb;
		$ids = array();
		foreach ( Sql::pieces( array_map( array( Sql::class, 'quote' ), array_map( 'strval', $phrases ) ) ) as $piece ) {
			$statement = Sql::note( 'SELECT id, term FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = ' . $run_id . ' AND term IN (' . implode( ',', $piece ) . ')' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- every value was made safe by Sql::quote().
			foreach ( (array) $wpdb->get_results( $statement ) as $row ) {
				$ids[ (string) $row->term ] = (int) $row->id;
			}
		}
		return $ids;
	}

	/**
	 * Lists phrases against memories. A pair already listed gets the new times added and the
	 * new fields joined on.
	 *
	 * @param array<int,array{0:int,1:int,2:int,3:int}> $pairs Each: phrase row number, post number, times, field flags.
	 */
	public function list_against( array $pairs ): void {
		$rows = array();
		foreach ( $pairs as $pair ) {
			$rows[] = '(' . (int) $pair[0] . ',' . (int) $pair[1] . ',' . (int) $pair[2] . ',' . (int) $pair[3] . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'term_documents' ) . ' (term_id,post_id,frequency,fields) VALUES',
			$rows,
			'ON DUPLICATE KEY UPDATE frequency = frequency + VALUES(frequency), fields = fields | VALUES(fields)'
		);
	}

	/**
	 * Counts passing mentions in PDF text. The phrases are already there (they are known
	 * from typed fields), so only their counters rise.
	 *
	 * @param array<string,array{0:int,1:int,2:int}> $mentions Phrase => [memories, of them public, times].
	 */
	public function add_passing( int $run_id, array $mentions ): void {
		$rows = array();
		foreach ( $mentions as $phrase => $numbers ) {
			$phrase = (string) $phrase;
			$rows[] = '(' . $run_id . ',' . Sql::quote( $phrase ) . ',' . ( substr_count( $phrase, ' ' ) + 1 ) . ',1,' . (int) $numbers[0] . ',' . (int) $numbers[1] . ',' . (int) $numbers[2] . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'terms' ) . ' (run_id,term,words,typed,passing_documents,public_passing_documents,passing_frequency) VALUES',
			$rows,
			'ON DUPLICATE KEY UPDATE passing_documents = passing_documents + VALUES(passing_documents), public_passing_documents = public_passing_documents + VALUES(public_passing_documents), passing_frequency = passing_frequency + VALUES(passing_frequency)'
		);
	}

	/**
	 * Marks phrases as names of approved subjects, adding the ones no memory typed.
	 *
	 * @param array<string,string> $phrases Phrase => the subject's entry key.
	 */
	public function mark_as_vocabulary( int $run_id, array $phrases ): void {
		$rows = array();
		foreach ( $phrases as $phrase => $entry_key ) {
			$phrase = (string) $phrase;
			$rows[] = '(' . $run_id . ',' . Sql::quote( $phrase ) . ',' . ( substr_count( $phrase, ' ' ) + 1 ) . ',1,' . Sql::quote( (string) $entry_key ) . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'terms' ) . ' (run_id,term,words,typed,matched_entry_key) VALUES',
			$rows,
			'ON DUPLICATE KEY UPDATE typed = 1, matched_entry_key = VALUES(matched_entry_key)'
		);
	}

	/**
	 * Notes, on phrases the scan already holds, what the archive already knows them as:
	 * "index" (the name of a term memories are filed under) or "general" (an everyday word).
	 * A phrase that already carries a note keeps it. No phrase is added.
	 *
	 * @param string[] $phrases
	 */
	public function mark_known( int $run_id, array $phrases, string $kind ): void {
		$quoted = array_map( array( Sql::class, 'quote' ), array_values( array_unique( array_map( 'strval', $phrases ) ) ) );
		foreach ( Sql::pieces( $quoted, 500 ) as $piece ) {
			Sql::run( 'UPDATE ' . Schema::table( 'terms' ) . ' SET known_as = ' . Sql::quote( $kind ) . ' WHERE run_id = ' . $run_id . " AND known_as = '' AND term IN (" . implode( ',', $piece ) . ')' );
		}
	}

	/**
	 * Every phrase some memory names in a typed field, or that is an approved subject.
	 *
	 * @return array<string,true>
	 */
	public function typed_phrases( int $run_id ): array {
		global $wpdb;
		$found = array();
		$after = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, term FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND typed = 1 AND id > %d ORDER BY id ASC LIMIT 20000', $run_id, $after ) );
			foreach ( $rows as $row ) {
				$found[ (string) $row->term ] = true;
				$after                        = (int) $row->id;
			}
		} while ( count( $rows ) === 20000 );
		return $found;
	}

	/** The highest row number of the scan's phrases; 0 when it has none. */
	public function highest_id( int $run_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d', $run_id ) );
	}

	/** The first row number above a place marker; 0 when there is none. */
	public function next_id( int $run_id, int $after ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND id > %d', $run_id, $after ) );
	}

	/**
	 * Works out the totals of the phrases whose row numbers are in a range. The weight is
	 * the formula of Domain\Text\TfIdf, with the most times any one memory holds the phrase.
	 * Safe to run twice: it sets the totals, it does not add to them.
	 *
	 * STRAIGHT_JOIN: the phrases of the range are read first, then each one's memories.
	 * Left to itself the database starts from the memories and walks every phrase of every
	 * kept scan for each slice, which made one step of a full scan take 20 seconds.
	 */
	public function count_range( int $run_id, int $from, int $to, int $all_memories ): void {
		global $wpdb;
		$terms     = Schema::table( 'terms' );
		$pairs     = Schema::table( 'term_documents' );
		$documents = Schema::table( 'documents' );
		$all       = max( 1, $all_memories );

		Sql::run(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table names are this plugin's own.
			$wpdb->prepare(
				"UPDATE {$terms} t
				LEFT JOIN (
					SELECT STRAIGHT_JOIN td.term_id, COUNT(*) df, SUM(d.is_public) pdf, SUM(td.frequency) tf,
						SUM((td.fields & %d) <> 0) in_title, SUM((td.fields & %d) <> 0) in_subject, SUM((td.fields & %d) <> 0) in_ocr,
						MAX(td.frequency) most
					FROM {$pairs} td
					JOIN {$documents} d ON d.run_id = %d AND d.post_id = td.post_id
					WHERE td.term_id BETWEEN %d AND %d
					GROUP BY td.term_id
				) x ON x.term_id = t.id
				SET t.document_frequency = COALESCE(x.df,0) + t.passing_documents,
					t.public_document_frequency = COALESCE(x.pdf,0) + t.public_passing_documents,
					t.total_frequency = COALESCE(x.tf,0) + t.passing_frequency,
					t.in_title = COALESCE(x.in_title,0),
					t.in_subject = COALESCE(x.in_subject,0),
					t.in_ocr = COALESCE(x.in_ocr,0) + t.passing_documents,
					t.best_tfidf = IF( COALESCE(x.df,0) + t.passing_documents = 0, 0,
						ROUND( ( 1 + LN( GREATEST( COALESCE(x.most,1), 1 ) ) ) * LN( GREATEST( 1, %d / ( COALESCE(x.df,0) + t.passing_documents ) ) ), 4 ) )
				WHERE t.run_id = %d AND t.id BETWEEN %d AND %d",
				FieldFlags::TITLE,
				FieldFlags::SUBJECT,
				FieldFlags::OCR,
				$run_id,
				$from,
				$to,
				$all,
				$run_id,
				$from,
				$to
			)
		);
	}

	/**
	 * Drops the phrases in a range that are in too few memories, with their lists. A phrase
	 * that is the name of an approved subject is always kept.
	 */
	public function prune_range( int $run_id, int $from, int $to, int $min_memories ): void {
		global $wpdb;
		$terms = Schema::table( 'terms' );
		$pairs = Schema::table( 'term_documents' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		Sql::run(
			$wpdb->prepare(
				"DELETE td FROM {$pairs} td JOIN {$terms} t ON t.id = td.term_id
				WHERE t.run_id = %d AND t.id BETWEEN %d AND %d AND t.document_frequency < %d AND t.matched_entry_key = ''",
				$run_id,
				$from,
				$to,
				$min_memories
			)
		);
		Sql::run(
			$wpdb->prepare(
				"DELETE FROM {$terms} WHERE run_id = %d AND id BETWEEN %d AND %d AND document_frequency < %d AND matched_entry_key = ''",
				$run_id,
				$from,
				$to,
				$min_memories
			)
		);
		// phpcs:enable
	}

	/**
	 * Removes a slice of a scan's phrases and their lists (for clearing out an old scan).
	 *
	 * @return bool True when the scan still has phrases left.
	 */
	public function delete_slice( int $run_id, int $slice ): bool {
		global $wpdb;
		$terms = Schema::table( 'terms' );
		$pairs = Schema::table( 'term_documents' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$first = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM {$terms} WHERE run_id = %d", $run_id ) );
		if ( $first < 1 ) {
			return false;
		}
		$last = $first + max( 1, $slice ) - 1;
		Sql::run( $wpdb->prepare( "DELETE td FROM {$pairs} td JOIN {$terms} t ON t.id = td.term_id WHERE t.run_id = %d AND t.id BETWEEN %d AND %d", $run_id, $first, $last ) );
		Sql::run( $wpdb->prepare( "DELETE FROM {$terms} WHERE run_id = %d AND id BETWEEN %d AND %d", $run_id, $first, $last ) );
		// phpcs:enable
		return true;
	}
}
