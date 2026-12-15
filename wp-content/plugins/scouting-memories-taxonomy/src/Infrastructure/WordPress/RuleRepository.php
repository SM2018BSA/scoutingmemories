<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The classification rules, in the plugin's own table wp_smt_rules.
 *
 * One job: keep and find rules. Every change to a rule is kept as a new row with the next
 * version number; no row is ever changed or removed, so a result can always be traced back
 * to the exact rule that made it.
 */
final class RuleRepository {

	/**
	 * The newest version of every rule.
	 *
	 * @param string[] $statuses Only rules in these states; all when empty.
	 * @return Rule[]
	 */
	public function current( array $statuses = array() ): array {
		global $wpdb;
		$rules   = Schema::table( 'rules' );
		$entries = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table names.
		$rows = (array) $wpdb->get_results(
			"SELECT r.*, e.entry_key FROM {$rules} r
			JOIN ( SELECT rule_key, MAX(version) version FROM {$rules} GROUP BY rule_key ) newest
				ON newest.rule_key = r.rule_key AND newest.version = r.version
			LEFT JOIN {$entries} e ON e.id = r.entry_id
			ORDER BY r.rule_key",
			ARRAY_A
		);
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! $statuses || in_array( (string) $row['status'], $statuses, true ) ) {
				$out[] = self::rule( $row );
			}
		}
		return $out;
	}

	public function find_current( string $rule_key ): ?Rule {
		$versions = $this->versions( $rule_key, 1 );
		return $versions[0] ?? null;
	}

	/** @return Rule[] Newest first. */
	public function versions( string $rule_key, int $limit = 100 ): array {
		global $wpdb;
		$rules   = Schema::table( 'rules' );
		$entries = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT r.*, e.entry_key FROM {$rules} r LEFT JOIN {$entries} e ON e.id = r.entry_id WHERE r.rule_key = %s ORDER BY r.version DESC LIMIT %d", $rule_key, $limit ), ARRAY_A );
		return array_map( array( self::class, 'rule' ), $rows );
	}

	/** Who made each version, and when: version => array( user_id, created_at ). */
	public function history( string $rule_key ): array {
		global $wpdb;
		$rules = Schema::table( 'rules' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT version, status, auto_apply, created_by, created_at FROM {$rules} WHERE rule_key = %s ORDER BY version DESC LIMIT 100", $rule_key ), ARRAY_A );
		return $rows;
	}

	/** One exact version of a rule, by its row number. */
	public function find_by_id( int $id ): ?Rule {
		global $wpdb;
		$rules   = Schema::table( 'rules' );
		$entries = Schema::table( 'entries' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT r.*, e.entry_key FROM {$rules} r LEFT JOIN {$entries} e ON e.id = r.entry_id WHERE r.id = %d", $id ), ARRAY_A );
		return $row ? self::rule( $row ) : null;
	}

	/**
	 * Keep a rule as its next version.
	 *
	 * @return Rule The rule as kept, with its version and row number.
	 */
	public function add_version( Rule $rule, int $entry_id, int $user_id ): Rule {
		global $wpdb;
		$table = Schema::table( 'rules' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$version = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(version) FROM {$table} WHERE rule_key = %s", $rule->rule_key ) );
		$kept    = $rule->with( $version, $rule->status, $rule->auto_apply );

		$wpdb->insert(
			$table,
			array(
				'rule_key'   => $kept->rule_key,
				'entry_id'   => $entry_id,
				'version'    => $version,
				'status'     => $kept->status,
				'auto_apply' => $kept->auto_apply ? 1 : 0,
				'definition' => wp_json_encode( $kept->to_array() ),
				'created_by' => $user_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		return Rule::from_array( array( 'id' => (int) $wpdb->insert_id ) + $kept->to_array(), Config::default_scoring() );
	}

	/**
	 * Remove every version of every rule of one entry. Only for an entry that is itself being
	 * removed (a candidate merged into another): a rule cannot outlive its entry.
	 *
	 * @return int How many versions were removed.
	 */
	public function delete_for_entry( int $entry_id ): int {
		global $wpdb;
		return $entry_id > 0 ? (int) $wpdb->delete( Schema::table( 'rules' ), array( 'entry_id' => $entry_id ) ) : 0;
	}

	/** @param array<string,mixed> $row */
	private static function rule( array $row ): Rule {
		$definition = json_decode( (string) $row['definition'], true );
		return Rule::from_array(
			array(
				'id'         => (int) $row['id'],
				'rule_key'   => (string) $row['rule_key'],
				'entry_key'  => (string) ( $row['entry_key'] ?? ( $definition['entry_key'] ?? '' ) ),
				'version'    => (int) $row['version'],
				'status'     => (string) $row['status'],
				'auto_apply' => (bool) $row['auto_apply'],
			) + ( is_array( $definition ) ? $definition : array() ),
			Config::default_scoring()
		);
	}
}
