<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's own tables.
 *
 * One job: name the twelve tables (all begin with the site's prefix + "sma_") and make them
 * once. They are the only tables this plugin ever writes to. Switching the plugin off
 * deletes nothing.
 *
 * Nine tables hold what a scan counted and are emptied of old scans by the scan itself;
 * among them "filings" (what each memory is filed under) and "coverage" (the distinct
 * public memories of each council, camp, lodge, state and approved subject).
 * Three hold what a person decided and outlive every scan: "decisions" (a recommendation
 * approved, rejected or sent on), "everyday_words" (a word a historian set aside as
 * "not a subject") and "manual" (a recommendation a historian wrote by hand).
 *
 * The phrase columns are compared letter for letter (collation utf8mb4_bin), so "jamboree"
 * and "jamborée" are two phrases here exactly as they are in PHP.
 */
final class Schema {

	public const VERSION        = '4';
	public const VERSION_OPTION = 'sma_db_version';

	private const TABLES = array( 'runs', 'documents', 'terms', 'term_documents', 'cooccurrence', 'subject_values', 'recommendations', 'decisions', 'everyday_words', 'filings', 'coverage', 'manual' );

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'sma_' . $name;
	}

	/** @return string[] The full names of all twelve tables. */
	public static function tables(): array {
		return array_map( array( self::class, 'table' ), self::TABLES );
	}

	/** Makes the tables when they are missing or older than this code. Asked on every load; does its work once. */
	public static function ensure(): void {
		if ( self::VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$exact   = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_bin';

		$runs            = self::table( 'runs' );
		$documents       = self::table( 'documents' );
		$terms           = self::table( 'terms' );
		$term_documents  = self::table( 'term_documents' );
		$cooccurrence    = self::table( 'cooccurrence' );
		$subject_values  = self::table( 'subject_values' );
		$recommendations = self::table( 'recommendations' );
		$decisions       = self::table( 'decisions' );
		$everyday_words  = self::table( 'everyday_words' );
		$filings         = self::table( 'filings' );
		$coverage        = self::table( 'coverage' );
		$manual          = self::table( 'manual' );

		dbDelta(
			"CREATE TABLE {$runs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mode varchar(20) NOT NULL DEFAULT 'full',
			sources longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'running',
			stage varchar(30) NOT NULL DEFAULT '',
			cursor_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			stage_cursor bigint(20) unsigned NOT NULL DEFAULT 0,
			documents int(10) unsigned NOT NULL DEFAULT 0,
			public_documents int(10) unsigned NOT NULL DEFAULT 0,
			settings longtext NOT NULL,
			lock_until datetime DEFAULT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			finished_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$documents} (
			run_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			content_hash char(40) NOT NULL DEFAULT '',
			is_public tinyint(1) NOT NULL DEFAULT 0,
			tokens int(10) unsigned NOT NULL DEFAULT 0,
			has_subject tinyint(1) NOT NULL DEFAULT 0,
			has_ocr tinyint(1) NOT NULL DEFAULT 0,
			coverage smallint(5) unsigned NOT NULL DEFAULT 0,
			disagreements smallint(5) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (run_id,post_id),
			KEY run_public (run_id,is_public)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$terms} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL,
			term varchar(160) {$exact} NOT NULL,
			words tinyint(3) unsigned NOT NULL DEFAULT 1,
			typed tinyint(1) NOT NULL DEFAULT 0,
			document_frequency int(10) unsigned NOT NULL DEFAULT 0,
			public_document_frequency int(10) unsigned NOT NULL DEFAULT 0,
			total_frequency int(10) unsigned NOT NULL DEFAULT 0,
			best_tfidf decimal(8,4) NOT NULL DEFAULT 0,
			in_title int(10) unsigned NOT NULL DEFAULT 0,
			in_subject int(10) unsigned NOT NULL DEFAULT 0,
			in_ocr int(10) unsigned NOT NULL DEFAULT 0,
			matched_entry_key varchar(191) NOT NULL DEFAULT '',
			known_as varchar(20) NOT NULL DEFAULT '',
			passing_documents int(10) unsigned NOT NULL DEFAULT 0,
			public_passing_documents int(10) unsigned NOT NULL DEFAULT 0,
			passing_frequency int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY run_term (run_id,term),
			KEY run_frequency (run_id,document_frequency)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$term_documents} (
			term_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			frequency int(10) unsigned NOT NULL DEFAULT 0,
			fields tinyint(3) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (term_id,post_id),
			KEY post_term (post_id,term_id)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$cooccurrence} (
			run_id bigint(20) unsigned NOT NULL,
			term_a bigint(20) unsigned NOT NULL,
			term_b bigint(20) unsigned NOT NULL,
			documents int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (run_id,term_a,term_b),
			KEY run_b (run_id,term_b)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$subject_values} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL,
			raw_value varchar(191) {$exact} NOT NULL,
			normalized_value varchar(191) {$exact} NOT NULL,
			documents int(10) unsigned NOT NULL DEFAULT 0,
			public_documents int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY run_raw (run_id,raw_value),
			KEY run_normalized (run_id,normalized_value)
			) ENGINE=InnoDB {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$recommendations} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL,
			type varchar(30) NOT NULL DEFAULT '',
			subject_key varchar(191) NOT NULL DEFAULT '',
			title varchar(191) NOT NULL DEFAULT '',
			score tinyint(3) unsigned NOT NULL DEFAULT 0,
			signals longtext NOT NULL,
			evidence longtext NOT NULL,
			proposal longtext NOT NULL,
			details longtext NOT NULL,
			placement varchar(30) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'new',
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			decided_at datetime DEFAULT NULL,
			sent_ref varchar(191) NOT NULL DEFAULT '',
			sent_note varchar(191) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY run_type (run_id,type,score),
			KEY run_subject (run_id,subject_key)
			) ENGINE=InnoDB {$charset};"
		);

		// What a person decided about a recommendation. Kept apart from the scans, so a
		// decision is still there after the scan it was made on has been removed.
		dbDelta(
			"CREATE TABLE {$decisions} (
			type varchar(30) NOT NULL DEFAULT '',
			subject_key varchar(191) NOT NULL DEFAULT '',
			title varchar(191) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
			decided_at datetime DEFAULT NULL,
			sent_ref varchar(191) NOT NULL DEFAULT '',
			sent_note varchar(191) NOT NULL DEFAULT '',
			PRIMARY KEY  (type,subject_key)
			) ENGINE=InnoDB {$charset};"
		);

		// Words a historian set aside as "an everyday word, not a subject".
		dbDelta(
			"CREATE TABLE {$everyday_words} (
			phrase varchar(160) {$exact} NOT NULL,
			subject_key varchar(191) NOT NULL DEFAULT '',
			title varchar(191) NOT NULL DEFAULT '',
			added_by bigint(20) unsigned NOT NULL DEFAULT 0,
			added_at datetime NOT NULL,
			PRIMARY KEY  (phrase),
			KEY subject_key (subject_key)
			) ENGINE=InnoDB {$charset};"
		);

		// What each memory is filed under: one row per memory and term (and per decade).
		// "name_key" is the name the rows are counted under: two terms that stand for the
		// same name (New York as "336" and as "NY") share it.
		dbDelta(
			"CREATE TABLE {$filings} (
			run_id bigint(20) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL DEFAULT '',
			slug varchar(191) {$exact} NOT NULL,
			name_key varchar(191) {$exact} NOT NULL,
			term_name varchar(191) NOT NULL DEFAULT '',
			is_public tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (run_id,post_id,kind,slug),
			KEY run_kind_name (run_id,kind,name_key)
			) ENGINE=InnoDB {$charset};"
		);

		// The distinct public memories of each name, split by category, decade and state.
		dbDelta(
			"CREATE TABLE {$coverage} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			run_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL DEFAULT '',
			name_key varchar(191) {$exact} NOT NULL,
			label varchar(191) NOT NULL DEFAULT '',
			slugs longtext NOT NULL,
			public_documents int(10) unsigned NOT NULL DEFAULT 0,
			passing_documents int(10) unsigned NOT NULL DEFAULT 0,
			kind_share decimal(5,4) NOT NULL DEFAULT 0,
			by_category longtext NOT NULL,
			by_decade longtext NOT NULL,
			by_state longtext NOT NULL,
			notes longtext NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY run_kind_name (run_id,kind,name_key),
			KEY run_kind_documents (run_id,kind,public_documents)
			) ENGINE=InnoDB {$charset};"
		);

		// Recommendations a historian wrote by hand. They outlive every scan.
		dbDelta(
			"CREATE TABLE {$manual} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tree_key varchar(191) NOT NULL DEFAULT '',
			parent_key varchar(191) NOT NULL DEFAULT '',
			title varchar(191) NOT NULL DEFAULT '',
			presentation varchar(40) NOT NULL DEFAULT '',
			source longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY tree_key (tree_key)
			) ENGINE=InnoDB {$charset};"
		);

		// Recommendations stored before the "placement" column existed get it from their own notes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table; no values from outside.
		$wpdb->query( "UPDATE {$recommendations} SET placement = JSON_UNQUOTE( JSON_EXTRACT( details, '$.placement' ) ) WHERE placement = '' AND JSON_VALID( details ) AND JSON_EXTRACT( details, '$.placement' ) IS NOT NULL" );

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}

	/**
	 * How many rows each of the plugin's tables holds.
	 *
	 * @return array<string,int> Table name => rows.
	 */
	public static function row_counts(): array {
		global $wpdb;
		$counts = array();
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table names.
			$counts[ $table ] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}
		return $counts;
	}

	/** True when every table is there. */
	public static function is_complete(): bool {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return false;
			}
		}
		return true;
	}
}
