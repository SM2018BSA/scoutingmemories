<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's own tables.
 *
 * One job: make the tables once, and again when a newer version of the plugin needs a
 * change. Every table begins wp_smt_. Nothing here touches a table the site already had,
 * and nothing is ever dropped: switching the plugin off leaves every table as it is.
 */
final class Schema {

	public const VERSION        = '3';
	public const VERSION_OPTION = 'smt_db_version';

	public const TABLES = array( 'entries', 'entry_terms', 'rules', 'jobs', 'results', 'assignment_log', 'documents', 'locks', 'pdf_text_jobs' );

	/** The full name of one of the plugin's tables. */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'smt_' . $name;
	}

	/**
	 * Make or update the tables when the stored version is not this one.
	 *
	 * @return bool Whether the tables were brought up to date just now.
	 */
	public static function ensure(): bool {
		if ( self::VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::install();
			return true;
		}
		return false;
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'smt_';

		dbDelta(
			"CREATE TABLE {$p}entries (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_key varchar(100) NOT NULL,
			domain varchar(60) NOT NULL DEFAULT '',
			canonical_name varchar(255) NOT NULL DEFAULT '',
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			date_start varchar(10) NOT NULL DEFAULT '',
			date_end varchar(10) NOT NULL DEFAULT '',
			places longtext NULL,
			source_refs longtext NULL,
			verification_status varchar(20) NOT NULL DEFAULT 'unverified',
			status varchar(20) NOT NULL DEFAULT 'candidate',
			term_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY entry_key (entry_key),
			KEY status (status),
			KEY parent_id (parent_id)
			) $collate;"
		);

		dbDelta(
			"CREATE TABLE {$p}entry_terms (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NOT NULL,
			kind varchar(20) NOT NULL,
			value varchar(255) NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY entry_id (entry_id)
			) $collate;"
		);

		dbDelta(
			"CREATE TABLE {$p}rules (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rule_key varchar(190) NOT NULL,
			entry_id bigint(20) unsigned NOT NULL,
			version int(10) unsigned NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'draft',
			auto_apply tinyint(1) NOT NULL DEFAULT 0,
			definition longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY rule_version (rule_key,version),
			KEY entry_id (entry_id)
			) $collate;"
		);

		// Beyond document 04: cursor_post_id (where the job has got to), paused (a person
		// pressed Pause) and failed_posts (memory number => why it failed), so a job can be
		// stopped, gone on with and retried.
		dbDelta(
			"CREATE TABLE {$p}jobs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			mode varchar(20) NOT NULL,
			scope longtext NULL,
			dry_run tinyint(1) NOT NULL DEFAULT 1,
			status varchar(20) NOT NULL DEFAULT 'pending',
			batch_size int(10) unsigned NOT NULL DEFAULT 25,
			total int(10) unsigned NOT NULL DEFAULT 0,
			done int(10) unsigned NOT NULL DEFAULT 0,
			failed int(10) unsigned NOT NULL DEFAULT 0,
			rule_set_hash varchar(40) NOT NULL DEFAULT '',
			cursor_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			paused tinyint(1) NOT NULL DEFAULT 0,
			failed_posts longtext NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			started_at datetime NULL,
			finished_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status)
			) $collate;"
		);

		dbDelta(
			"CREATE TABLE {$p}results (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL,
			entry_id bigint(20) unsigned NOT NULL,
			rule_id bigint(20) unsigned NOT NULL DEFAULT 0,
			rule_version int(10) unsigned NOT NULL DEFAULT 0,
			score tinyint(3) unsigned NOT NULL DEFAULT 0,
			relationship varchar(20) NOT NULL DEFAULT '',
			needs_review tinyint(1) NOT NULL DEFAULT 1,
			reasons longtext NULL,
			evidence longtext NULL,
			content_hash varchar(40) NOT NULL DEFAULT '',
			review_status varchar(20) NOT NULL DEFAULT 'pending',
			reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
			reviewed_at datetime NULL,
			batch_id varchar(36) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY job_post (job_id,post_id),
			KEY post_entry (post_id,entry_id),
			KEY review_status (review_status),
			KEY batch_id (batch_id)
			) $collate;"
		);

		dbDelta(
			"CREATE TABLE {$p}assignment_log (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			batch_id varchar(36) NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			term_taxonomy_id bigint(20) unsigned NOT NULL,
			action varchar(10) NOT NULL,
			was_present_before tinyint(1) NOT NULL DEFAULT 0,
			result_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY batch_id (batch_id),
			KEY post_term (post_id,term_taxonomy_id)
			) $collate;"
		);

		dbDelta(
			"CREATE TABLE {$p}documents (
			post_id bigint(20) unsigned NOT NULL,
			content_hash varchar(40) NOT NULL DEFAULT '',
			rule_set_hash varchar(40) NOT NULL DEFAULT '',
			classified_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (post_id)
			) $collate;"
		);

		// Beyond document 04: the "one writer at a time" lock of contract section 9 needs a home.
		dbDelta(
			"CREATE TABLE {$p}locks (
			name varchar(64) NOT NULL,
			owner varchar(64) NOT NULL DEFAULT '',
			expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (name)
			) $collate;"
		);

		// Roadmap step F3: which state of a memory's PDF text it was last queued for (version 2).
		dbDelta(
			"CREATE TABLE {$p}pdf_text_jobs (
			post_id bigint(20) unsigned NOT NULL,
			signature varchar(40) NOT NULL DEFAULT '',
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			queued_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (post_id)
			) $collate;"
		);

		update_option( self::VERSION_OPTION, self::VERSION, false );
	}
}
