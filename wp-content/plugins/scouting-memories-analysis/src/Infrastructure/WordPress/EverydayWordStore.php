<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words a historian set aside as "an everyday word, not a subject" (table
 * sma_everyday_words).
 *
 * One job: keep that list. "Meeting", "Wood" and "Book" are in hundreds of titles, and
 * counting cannot tell them from a subject; a person can. A word set aside is hidden in
 * the Laboratory at once and is no longer a candidate from the next scan on. The list in
 * config/general-words.php is the same idea, fixed in a file; this one is the historians'.
 */
final class EverydayWordStore {

	/** Sets a phrase aside. Doing it twice changes nothing. */
	public function add( string $phrase, string $subject_key, string $title, int $user_id ): void {
		global $wpdb;
		if ( '' === $phrase ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO ' . Schema::table( 'everyday_words' ) . ' (phrase,subject_key,title,added_by,added_at) VALUES (%s,%s,%s,%d,%s)',
				mb_substr( $phrase, 0, 160, 'UTF-8' ),
				mb_substr( $subject_key, 0, 191, 'UTF-8' ),
				mb_substr( $title, 0, 191, 'UTF-8' ),
				$user_id,
				current_time( 'mysql', true )
			)
		);
	}

	/** Puts a phrase back. @return bool True when it was on the list. */
	public function remove( string $phrase ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->delete( Schema::table( 'everyday_words' ), array( 'phrase' => $phrase ) );
	}

	public function has( string $phrase ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . Schema::table( 'everyday_words' ) . ' WHERE phrase = %s', $phrase ) );
	}

	/**
	 * The whole list, A to Z.
	 *
	 * @return array<int,array{phrase:string,subject_key:string,title:string,added_by:int,added_at:string}>
	 */
	public function all(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table name.
		$rows = (array) $wpdb->get_results( 'SELECT phrase, subject_key, title, added_by, added_at FROM ' . Schema::table( 'everyday_words' ) . ' ORDER BY phrase ASC LIMIT 5000', ARRAY_A );
		return array_map(
			static fn( array $row ): array => array(
				'phrase'      => (string) $row['phrase'],
				'subject_key' => (string) $row['subject_key'],
				'title'       => (string) $row['title'],
				'added_by'    => (int) $row['added_by'],
				'added_at'    => (string) $row['added_at'],
			),
			$rows
		);
	}

	/** @return string[] Only the phrases. */
	public function phrases(): array {
		return array_column( $this->all(), 'phrase' );
	}

	public function count(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the plugin's own table name.
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::table( 'everyday_words' ) );
	}
}
