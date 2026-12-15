<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Domain\Text\FieldFlags;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the phrases of a scan for the reports and the recommendations.
 *
 * One job: the SELECT statements over sma_terms and sma_term_documents. Nothing here
 * writes. Lists of numbers go in pieces of 500 at most.
 */
final class TermQueries {

	private const COLUMNS = 'id, term, words, typed, document_frequency, public_document_frequency, total_frequency, best_tfidf, in_title, in_subject, in_ocr, matched_entry_key, known_as, passing_documents, public_passing_documents';

	/** @return array<string,mixed>|null */
	public function find( int $run_id, string $phrase ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::shape( $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND term = %s', $run_id, $phrase ), ARRAY_A ) );
	}

	/** @return array<string,mixed>|null */
	public function get( int $run_id, int $term_id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::shape( $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND id = %d', $run_id, $term_id ), ARRAY_A ) );
	}

	/**
	 * Several phrases at once.
	 *
	 * @param string[] $phrases
	 * @return array<string,array<string,mixed>> Phrase => its row.
	 */
	public function find_many( int $run_id, array $phrases ): array {
		global $wpdb;
		$found = array();
		foreach ( Sql::pieces( array_map( array( Sql::class, 'quote' ), array_map( 'strval', $phrases ) ) ) as $piece ) {
			$statement = Sql::note( 'SELECT ' . self::COLUMNS . ' FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = ' . $run_id . ' AND term IN (' . implode( ',', $piece ) . ')' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $wpdb->get_results( $statement, ARRAY_A ) as $row ) {
				$found[ (string) $row['term'] ] = (array) self::shape( $row );
			}
		}
		return $found;
	}

	/**
	 * One page of the phrases of a scan.
	 *
	 * @param array{search?:string,words?:int,min_words?:int,seen?:string,min_typed?:int,in_subject?:bool,order?:string,limit?:int,offset?:int} $args
	 *        seen: "typed" (named in a title or the Subject field), "subject" (named in the Subject field), "pdf" (PDF text only), "approved" (an approved subject), "unknown" (not one), "new" (not an approved subject, not a name in the index, not an everyday word), or "" for all.
	 *        min_typed: named in a title or the Subject field of at least this many memories.
	 *        order: "evidence" (titles and Subject field first, then weight), "memories", "weight" or "phrase".
	 * @return array{total:int,rows:array<int,array<string,mixed>>}
	 */
	public function page( int $run_id, array $args ): array {
		global $wpdb;
		$table = Schema::table( 'terms' );
		$where = array( 'run_id = ' . $run_id );

		$search = trim( mb_strtolower( (string) ( $args['search'] ?? '' ), 'UTF-8' ) );
		if ( '' !== $search ) {
			$where[] = 'term LIKE ' . Sql::quote( '%' . $wpdb->esc_like( $search ) . '%' );
		}
		$words = (int) ( $args['words'] ?? 0 );
		if ( $words >= 1 && $words <= 9 ) {
			$where[] = 'words = ' . $words;
		}
		if ( (int) ( $args['min_words'] ?? 0 ) > 1 ) {
			$where[] = 'words >= ' . min( 9, (int) $args['min_words'] );
		}
		switch ( (string) ( $args['seen'] ?? '' ) ) {
			case 'typed':
				$where[] = '(in_title + in_subject) > 0';
				break;
			case 'pdf':
				$where[] = 'typed = 0';
				break;
			case 'approved':
				$where[] = "matched_entry_key <> ''";
				break;
			case 'unknown':
				$where[] = "matched_entry_key = ''";
				break;
			case 'new':
				$where[] = "matched_entry_key = '' AND known_as = ''";
				break;
			case 'subject':
				$where[] = 'in_subject > 0';
				break;
		}
		if ( ! empty( $args['in_subject'] ) ) {
			$where[] = 'in_subject > 0';
		}
		if ( (int) ( $args['min_typed'] ?? 0 ) > 0 ) {
			$where[] = '(in_title + in_subject) >= ' . (int) $args['min_typed'];
		}

		$orders = array(
			'evidence' => '(in_title + in_subject) DESC, best_tfidf DESC, term ASC',
			'memories' => 'document_frequency DESC, term ASC',
			'weight'   => 'best_tfidf DESC, document_frequency DESC, term ASC',
			'phrase'   => 'term ASC',
		);
		$order  = $orders[ (string) ( $args['order'] ?? 'evidence' ) ] ?? $orders['evidence'];
		$limit  = max( 1, min( 500, (int) ( $args['limit'] ?? 50 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$filter = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- built from whole numbers, fixed words and one quoted value.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$filter}" );
		$rows  = (array) $wpdb->get_results( 'SELECT ' . self::COLUMNS . " FROM {$table} WHERE {$filter} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}", ARRAY_A );
		// phpcs:enable

		return array(
			'total' => $total,
			'rows'  => array_values( array_filter( array_map( array( self::class, 'shape' ), $rows ) ) ),
		);
	}

	/**
	 * The memories a phrase is listed against: title and Subject field first, then the
	 * most repeated.
	 *
	 * @return array{total:int,rows:array<int,array{post_id:int,frequency:int,fields:int,is_public:bool}>}
	 */
	public function memories_of( int $run_id, int $term_id, int $limit, int $offset, bool $public_only = false ): array {
		return $this->memories_of_any( $run_id, array( $term_id ), $limit, $offset, $public_only );
	}

	/**
	 * The memories some phrases are listed against, each memory once: a plural and its
	 * singular are one candidate, so a memory that holds both counts their times together
	 * and is "named in the title" when either is. Title and Subject field first, then the
	 * most repeated.
	 *
	 * @param int[] $term_ids The phrases' row numbers (20 at most are read).
	 * @return array{total:int,rows:array<int,array{post_id:int,frequency:int,fields:int,is_public:bool}>}
	 */
	public function memories_of_any( int $run_id, array $term_ids, int $limit, int $offset, bool $public_only = false ): array {
		global $wpdb;
		$pairs     = Schema::table( 'term_documents' );
		$documents = Schema::table( 'documents' );
		$public    = $public_only ? ' AND d.is_public = 1' : '';
		$ids       = implode( ',', array_slice( array_values( array_unique( array_filter( array_map( 'intval', $term_ids ), static fn( int $id ): bool => $id > 0 ) ) ), 0, 20 ) );
		if ( '' === $ids ) {
			return array(
				'total' => 0,
				'rows'  => array(),
			);
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $ids is whole numbers only.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT td.post_id) FROM {$pairs} td JOIN {$documents} d ON d.run_id = %d AND d.post_id = td.post_id WHERE td.term_id IN ({$ids}){$public}", $run_id ) );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT td.post_id, SUM(td.frequency) AS frequency, BIT_OR(td.fields) AS fields, MAX(d.is_public) AS is_public FROM {$pairs} td
				JOIN {$documents} d ON d.run_id = %d AND d.post_id = td.post_id
				WHERE td.term_id IN ({$ids}){$public}
				GROUP BY td.post_id
				ORDER BY (BIT_OR(td.fields) & %d) <> 0 DESC, SUM(td.frequency) DESC, td.post_id ASC LIMIT %d OFFSET %d",
				$run_id,
				FieldFlags::PRIMARY,
				max( 1, $limit ),
				max( 0, $offset )
			)
		);
		// phpcs:enable

		return array(
			'total' => $total,
			'rows'  => array_map(
				static fn( object $row ): array => array(
					'post_id'   => (int) $row->post_id,
					'frequency' => (int) $row->frequency,
					'fields'    => (int) $row->fields,
					'is_public' => (bool) $row->is_public,
				),
				$rows
			),
		);
	}

	/**
	 * The strongest phrases of a scan, for "found together": named in at least two titles or
	 * Subject fields, and not in too many memories to mean anything.
	 *
	 * @return int[] Row numbers, strongest first.
	 */
	public function strongest( int $run_id, int $limit, int $max_public_memories ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND typed = 1 AND (in_title + in_subject) >= 2 AND public_document_frequency <= %d
				ORDER BY (in_title + in_subject) DESC, best_tfidf DESC, term ASC LIMIT %d',
				$run_id,
				$max_public_memories,
				max( 1, min( Sql::MAX_NUMBERS, $limit ) )
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Phrases that could be a subject: named in the title or the Subject field of enough
	 * PUBLIC memories. Each row carries its counts among public memories only.
	 *
	 * @return array<int,array<string,mixed>> Rows with primary_public, secondary_public, typed_public and subject_public added.
	 */
	public function possible_subjects( int $run_id, int $min_primary, int $limit ): array {
		global $wpdb;
		$terms     = Schema::table( 'terms' );
		$pairs     = Schema::table( 'term_documents' );
		$documents = Schema::table( 'documents' );
		$columns   = 't.' . str_replace( ', ', ', t.', self::COLUMNS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$columns},
					SUM(d.is_public AND (td.fields & %d) <> 0) primary_public,
					SUM(d.is_public AND (td.fields & %d) = 0) secondary_public,
					SUM(d.is_public AND (td.fields & %d) <> 0) typed_public,
					SUM(d.is_public AND (td.fields & %d) <> 0) subject_public
				FROM {$terms} t
				JOIN {$pairs} td ON td.term_id = t.id
				JOIN {$documents} d ON d.run_id = t.run_id AND d.post_id = td.post_id
				WHERE t.run_id = %d AND t.typed = 1 AND (t.in_title + t.in_subject) >= %d
				GROUP BY t.id
				HAVING primary_public >= %d
				ORDER BY primary_public DESC, t.best_tfidf DESC, t.term ASC
				LIMIT %d",
				FieldFlags::PRIMARY,
				FieldFlags::PRIMARY,
				FieldFlags::TYPED,
				FieldFlags::SUBJECT,
				$run_id,
				$min_primary,
				$min_primary,
				max( 1, $limit )
			),
			ARRAY_A
		);

		$out = array();
		foreach ( $rows as $row ) {
			$shaped = (array) self::shape( $row );
			foreach ( array( 'primary_public', 'secondary_public', 'typed_public', 'subject_public' ) as $key ) {
				$shaped[ $key ] = (int) $row[ $key ];
			}
			$out[] = $shaped;
		}
		return $out;
	}

	/**
	 * The PUBLIC memories each of some phrases is listed against.
	 *
	 * @param int[] $term_ids
	 * @return array<int,array<int,array{0:int,1:int}>> Phrase row number => post number => [times, field flags].
	 */
	public function public_memories( int $run_id, array $term_ids ): array {
		global $wpdb;
		$pairs     = Schema::table( 'term_documents' );
		$documents = Schema::table( 'documents' );
		$found     = array();
		foreach ( Sql::number_pieces( $term_ids ) as $piece ) {
			$statement = Sql::note(
				"SELECT td.term_id, td.post_id, td.frequency, td.fields FROM {$pairs} td
				JOIN {$documents} d ON d.run_id = {$run_id} AND d.post_id = td.post_id AND d.is_public = 1
				WHERE td.term_id IN (" . implode( ',', $piece ) . ')'
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $wpdb->get_results( $statement ) as $row ) {
				$found[ (int) $row->term_id ][ (int) $row->post_id ] = array( (int) $row->frequency, (int) $row->fields );
			}
		}
		return $found;
	}

	/**
	 * The phrases that are names of one approved subject.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function of_entry( int $run_id, string $entry_key ): array {
		global $wpdb;
		if ( '' === $entry_key ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNS . ' FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d AND matched_entry_key = %s ORDER BY id ASC LIMIT 200', $run_id, $entry_key ), ARRAY_A );
		return array_values( array_filter( array_map( array( self::class, 'shape' ), $rows ) ) );
	}

	/**
	 * The phrases named most often in the titles and Subject fields of some memories.
	 *
	 * @param int[] $post_ids
	 * @return array<int,array{term:string,memories:int,matched_entry_key:string,known_as:string}> Most memories first.
	 */
	public function named_most_in( int $run_id, array $post_ids, int $limit ): array {
		global $wpdb;
		$pairs  = Schema::table( 'term_documents' );
		$terms  = Schema::table( 'terms' );
		$counts = array();
		foreach ( Sql::number_pieces( $post_ids ) as $piece ) {
			$statement = Sql::note(
				"SELECT td.term_id, COUNT(*) n FROM {$pairs} td JOIN {$terms} t ON t.id = td.term_id AND t.run_id = {$run_id}
				WHERE td.post_id IN (" . implode( ',', $piece ) . ') AND ( td.fields & ' . FieldFlags::PRIMARY . ' ) <> 0 GROUP BY td.term_id'
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $wpdb->get_results( $statement ) as $row ) {
				$counts[ (int) $row->term_id ] = ( $counts[ (int) $row->term_id ] ?? 0 ) + (int) $row->n;
			}
		}
		arsort( $counts, SORT_NUMERIC );
		$counts = array_slice( $counts, 0, max( 1, $limit ) * 6, true );
		$out    = array();
		foreach ( Sql::number_pieces( array_keys( $counts ) ) as $piece ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( (array) $wpdb->get_results( Sql::note( "SELECT id, term, matched_entry_key, known_as FROM {$terms} WHERE id IN (" . implode( ',', $piece ) . ')' ) ) as $row ) {
				$out[] = array(
					'term'              => (string) $row->term,
					'memories'          => $counts[ (int) $row->id ],
					'matched_entry_key' => (string) $row->matched_entry_key,
					'known_as'          => (string) ( $row->known_as ?? '' ),
				);
			}
		}
		usort( $out, static fn( array $a, array $b ): int => $b['memories'] <=> $a['memories'] ?: strcmp( $a['term'], $b['term'] ) );
		return $out;
	}

	/** How many phrases a scan kept. */
	public function total( int $run_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::table( 'terms' ) . ' WHERE run_id = %d', $run_id ) );
	}

	/**
	 * @param array<string,mixed>|null $row
	 * @return array<string,mixed>|null
	 */
	private static function shape( $row ): ?array {
		if ( ! is_array( $row ) ) {
			return null;
		}
		foreach ( array( 'id', 'words', 'typed', 'document_frequency', 'public_document_frequency', 'total_frequency', 'in_title', 'in_subject', 'in_ocr', 'passing_documents', 'public_passing_documents' ) as $number ) {
			$row[ $number ] = (int) $row[ $number ];
		}
		$row['best_tfidf']        = (float) $row['best_tfidf'];
		$row['term']              = (string) $row['term'];
		$row['matched_entry_key'] = (string) $row['matched_entry_key'];
		$row['known_as']          = (string) ( $row['known_as'] ?? '' );
		return $row;
	}
}
