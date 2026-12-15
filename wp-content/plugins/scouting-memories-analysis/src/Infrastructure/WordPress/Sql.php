<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps every SQL statement short, and groups a step's writes into one transaction.
 *
 * One job: the live host drops any statement longer than 16,384 characters (shared
 * contract, section 9: none over 16,000). So long lists never go in one statement: rows
 * to insert and values of an IN ( ... ) list are cut into pieces that stay well under the
 * limit, and a list of numbers is never longer than 500.
 */
final class Sql {

	/** Room for the values of one statement; the words around them come on top. */
	public const MAX_VALUES_LENGTH = 12000;

	/** A list of numbers in one IN ( ... ) is never longer than this. */
	public const MAX_NUMBERS = 500;

	/** The longest statement this request has sent through this class (for the tests). */
	public static int $longest = 0;

	/**
	 * Runs "$head (row),(row),... $tail" as many times as needed.
	 *
	 * @param string   $head For example "INSERT INTO table (a,b) VALUES".
	 * @param string[] $rows Each one a finished "(1,'x')" piece, already made safe.
	 * @param string   $tail For example "ON DUPLICATE KEY UPDATE ...".
	 */
	public static function write_rows( string $head, array $rows, string $tail = '' ): void {
		foreach ( self::pieces( $rows ) as $piece ) {
			self::run( $head . ' ' . implode( ',', $piece ) . ( '' === $tail ? '' : ' ' . $tail ) );
		}
	}

	/**
	 * Runs one writing statement on this plugin's own tables. A statement that fails stops
	 * the step (the step's transaction is then undone), so a scan never carries on from
	 * half-written numbers.
	 *
	 * @param string $statement A finished statement; every value in it already made safe.
	 * @return int How many rows it changed.
	 * @throws \RuntimeException When the database refuses the statement.
	 */
	public static function run( string $statement ): int {
		global $wpdb;
		self::$longest = max( self::$longest, strlen( $statement ) );
		$changed       = $wpdb->query( $statement ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- made safe by the caller with prepare(), quote() or intval.
		if ( false === $changed ) {
			throw new \RuntimeException( 'The database refused a statement: ' . $wpdb->last_error );
		}
		return (int) $changed;
	}

	/**
	 * Cuts a list of finished values into pieces short enough for one statement.
	 *
	 * @param string[] $values
	 * @return array<int,string[]>
	 */
	public static function pieces( array $values, int $max_count = PHP_INT_MAX ): array {
		$pieces = array();
		$piece  = array();
		$length = 0;
		foreach ( $values as $value ) {
			$value = (string) $value;
			$size  = strlen( $value ) + 1;
			if ( $piece && ( $length + $size > self::MAX_VALUES_LENGTH || count( $piece ) >= $max_count ) ) {
				$pieces[] = $piece;
				$piece    = array();
				$length   = 0;
			}
			$piece[] = $value;
			$length += $size;
		}
		if ( $piece ) {
			$pieces[] = $piece;
		}
		return $pieces;
	}

	/**
	 * Cuts a list of numbers into pieces of 500 at most.
	 *
	 * @param array<int,int|string> $numbers
	 * @return array<int,int[]>
	 */
	public static function number_pieces( array $numbers ): array {
		$numbers = array_values( array_unique( array_map( 'intval', $numbers ) ) );
		return $numbers ? array_chunk( $numbers, self::MAX_NUMBERS ) : array();
	}

	/** A piece of text made safe and put in quotes. */
	public static function quote( string $text ): string {
		return "'" . esc_sql( $text ) . "'";
	}

	/** Remembers the length of a statement written by hand elsewhere, so the tests see it too. */
	public static function note( string $statement ): string {
		self::$longest = max( self::$longest, strlen( $statement ) );
		return $statement;
	}

	public static function begin(): void {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function commit(): void {
		global $wpdb;
		$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function roll_back(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
