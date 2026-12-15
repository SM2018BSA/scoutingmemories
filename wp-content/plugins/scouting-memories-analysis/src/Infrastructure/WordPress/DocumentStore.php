<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a scan read of each memory (table sma_documents).
 *
 * One job: one row per memory per scan: its fingerprint, whether the public may see it,
 * how many words it held, whether it has a Subject field and PDF text, which taxonomies it
 * is filed under ("coverage", one bit per taxonomy) and where its terms and its settings
 * disagree ("disagreements", two bits per place or year). The memory itself is not copied.
 */
final class DocumentStore {

	/**
	 * @param array<int,array{post_id:int,content_hash:string,is_public:bool,tokens:int,has_subject:bool,coverage:int,disagreements:int}> $rows
	 */
	public function add( int $run_id, array $rows ): void {
		$values = array();
		foreach ( $rows as $row ) {
			$values[] = '(' . $run_id . ',' . (int) $row['post_id'] . ',' . Sql::quote( (string) $row['content_hash'] ) . ',' . ( $row['is_public'] ? 1 : 0 ) . ','
				. (int) $row['tokens'] . ',' . ( $row['has_subject'] ? 1 : 0 ) . ',0,' . (int) $row['coverage'] . ',' . (int) $row['disagreements'] . ')';
		}
		Sql::write_rows(
			'INSERT INTO ' . Schema::table( 'documents' ) . ' (run_id,post_id,content_hash,is_public,tokens,has_subject,has_ocr,coverage,disagreements) VALUES',
			$values,
			'ON DUPLICATE KEY UPDATE content_hash = VALUES(content_hash), is_public = VALUES(is_public), tokens = VALUES(tokens), has_subject = VALUES(has_subject), coverage = VALUES(coverage), disagreements = VALUES(disagreements)'
		);
	}

	/** Notes that a memory's PDF text was read: more words, and a fingerprint that includes the PDF text. */
	public function note_pdf_text( int $run_id, int $post_id, int $words, string $content_hash ): void {
		global $wpdb;
		Sql::run(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is this plugin's own.
			$wpdb->prepare(
				'UPDATE ' . Schema::table( 'documents' ) . ' SET has_ocr = 1, tokens = tokens + %d, content_hash = %s WHERE run_id = %d AND post_id = %d',
				$words,
				$content_hash,
				$run_id,
				$post_id
			)
		);
	}

	/** @return array<int,true> The public memories of a scan (post numbers as keys). */
	public function public_ids( int $run_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM ' . Schema::table( 'documents' ) . ' WHERE run_id = %d AND is_public = 1', $run_id ) );
		return array_fill_keys( array_map( 'intval', $ids ), true );
	}

	/** @return array{documents:int,public_documents:int} */
	public function totals( int $run_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) n, COALESCE(SUM(is_public),0) p FROM ' . Schema::table( 'documents' ) . ' WHERE run_id = %d', $run_id ) );
		return array(
			'documents'        => (int) ( $row->n ?? 0 ),
			'public_documents' => (int) ( $row->p ?? 0 ),
		);
	}

	/**
	 * How the memories of a scan are filed: for each taxonomy, how many have at least one
	 * term, and how many of those are public; the same for the Subject field and PDF text.
	 *
	 * @return array<string,array{all:int,public:int}> Keys: each taxonomy name, plus "subject_field", "pdf_text", "words".
	 */
	public function coverage( int $run_id ): array {
		global $wpdb;
		$sums = array( 'SUM(has_subject) subject_field_all', 'SUM(has_subject AND is_public) subject_field_public', 'SUM(has_ocr) pdf_text_all', 'SUM(has_ocr AND is_public) pdf_text_public', 'SUM(tokens) words_all', 'SUM(IF(is_public,tokens,0)) words_public' );
		foreach ( array_keys( Config::taxonomy_labels() ) as $taxonomy ) {
			$bit    = Config::taxonomy_bit( $taxonomy );
			$sums[] = "SUM((coverage & {$bit}) <> 0) {$taxonomy}_all";
			$sums[] = "SUM((coverage & {$bit}) <> 0 AND is_public) {$taxonomy}_public";
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the sums are built from configured names and whole numbers.
		$row = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', $sums ) . ' FROM ' . Schema::table( 'documents' ) . ' WHERE run_id = %d', $run_id ), ARRAY_A );

		$out = array();
		foreach ( array_merge( array_keys( Config::taxonomy_labels() ), array( 'subject_field', 'pdf_text', 'words' ) ) as $key ) {
			$out[ $key ] = array(
				'all'    => (int) ( $row[ $key . '_all' ] ?? 0 ),
				'public' => (int) ( $row[ $key . '_public' ] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Memories of a scan that fit a condition on their flags, lowest number first.
	 *
	 * @param string $condition One of the conditions made by flags_condition() or disagreement_condition().
	 * @return array{total:int,rows:array<int,array{post_id:int,is_public:bool,coverage:int,disagreements:int,has_subject:bool,has_ocr:bool}>}
	 */
	public function matching( int $run_id, string $condition, int $limit, int $offset ): array {
		global $wpdb;
		$table = Schema::table( 'documents' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- the condition is built from whole numbers by this class.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE run_id = %d AND {$condition}", $run_id ) );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, is_public, coverage, disagreements, has_subject, has_ocr FROM {$table} WHERE run_id = %d AND {$condition} ORDER BY post_id ASC LIMIT %d OFFSET %d",
				$run_id,
				max( 1, $limit ),
				max( 0, $offset )
			),
			ARRAY_A
		);
		// phpcs:enable
		return array(
			'total' => $total,
			'rows'  => array_map(
				static fn( array $row ): array => array(
					'post_id'       => (int) $row['post_id'],
					'is_public'     => (bool) $row['is_public'],
					'coverage'      => (int) $row['coverage'],
					'disagreements' => (int) $row['disagreements'],
					'has_subject'   => (bool) $row['has_subject'],
					'has_ocr'       => (bool) $row['has_ocr'],
				),
				$rows
			),
		);
	}

	/** "None of these taxonomies has a term", and (when asked) "and the Subject field is empty". */
	public static function unfiled_condition( int $taxonomy_bits, bool $and_no_subject_field ): string {
		return '(coverage & ' . $taxonomy_bits . ') = 0' . ( $and_no_subject_field ? ' AND has_subject = 0' : '' );
	}

	/** "Terms and settings disagree": anywhere when $mask is 0, else in the two bits of one place or year. */
	public static function disagreement_condition( int $mask ): string {
		return $mask > 0 ? '(disagreements & ' . $mask . ') <> 0' : 'disagreements <> 0';
	}

	/**
	 * How many memories disagree at each position, by kind of disagreement.
	 *
	 * @param int $positions How many places and years are compared.
	 * @return array<int,array<int,int>> Position => kind (1, 2, 3) => memories.
	 */
	public function disagreement_counts( int $run_id, int $positions ): array {
		global $wpdb;
		$sums = array();
		for ( $position = 0; $position < $positions; $position++ ) {
			foreach ( array( 1, 2, 3 ) as $kind ) {
				$sums[] = 'SUM(((disagreements >> ' . ( $position * 2 ) . ") & 3) = {$kind}) p{$position}k{$kind}";
			}
		}
		if ( ! $sums ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$row = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', $sums ) . ' FROM ' . Schema::table( 'documents' ) . ' WHERE run_id = %d', $run_id ), ARRAY_A );
		$out = array();
		for ( $position = 0; $position < $positions; $position++ ) {
			foreach ( array( 1, 2, 3 ) as $kind ) {
				$out[ $position ][ $kind ] = (int) ( $row[ "p{$position}k{$kind}" ] ?? 0 );
			}
		}
		return $out;
	}

	/**
	 * How many memories changed since an earlier scan (a different fingerprint, or new).
	 */
	public function changed_since( int $run_id, int $earlier_run_id ): int {
		global $wpdb;
		$table = Schema::table( 'documents' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} n LEFT JOIN {$table} o ON o.run_id = %d AND o.post_id = n.post_id
				WHERE n.run_id = %d AND ( o.post_id IS NULL OR o.content_hash <> n.content_hash )",
				$earlier_run_id,
				$run_id
			)
		);
	}

	/** Removes a slice of a scan's rows. @return bool True when rows are left. */
	public function delete_slice( int $run_id, int $slice ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$gone = Sql::run( $wpdb->prepare( 'DELETE FROM ' . Schema::table( 'documents' ) . ' WHERE run_id = %d LIMIT %d', $run_id, max( 1, $slice ) ) );
		return $gone >= $slice;
	}
}
