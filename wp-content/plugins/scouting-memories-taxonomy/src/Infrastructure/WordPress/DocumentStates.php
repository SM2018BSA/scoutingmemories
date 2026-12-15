<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What each memory looked like the last time it was classified, in the plugin's own table
 * wp_smt_documents.
 *
 * One job: remember a memory's fingerprint and the fingerprint of the rules it was
 * classified with, so the queue can skip a memory when neither has changed.
 */
final class DocumentStates {

	/**
	 * @param int[] $post_ids
	 * @return array<int,array{content_hash:string,rule_set_hash:string}> By memory number.
	 */
	public function get( array $post_ids ): array {
		global $wpdb;
		$table = Schema::table( 'documents' );
		$out   = array();
		foreach ( array_chunk( array_values( array_filter( array_map( 'intval', $post_ids ) ) ), Config::limit( 'ids_per_statement' ) ) as $chunk ) {
			$list = implode( ',', $chunk );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- whole numbers only.
			foreach ( (array) $wpdb->get_results( "SELECT post_id, content_hash, rule_set_hash FROM {$table} WHERE post_id IN ({$list})", ARRAY_A ) as $row ) {
				$out[ (int) $row['post_id'] ] = array(
					'content_hash'  => (string) $row['content_hash'],
					'rule_set_hash' => (string) $row['rule_set_hash'],
				);
			}
		}
		return $out;
	}

	public function remember( int $post_id, string $content_hash, string $rule_set_hash ): void {
		global $wpdb;
		$wpdb->replace(
			Schema::table( 'documents' ),
			array(
				'post_id'       => $post_id,
				'content_hash'  => $content_hash,
				'rule_set_hash' => $rule_set_hash,
				'classified_at' => current_time( 'mysql', true ),
			)
		);
	}
	/** A memory was deleted for good: the note that it was read goes with it. */
	public function forget( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'documents' ), array( 'post_id' => $post_id ) );
	}

	/** @return int How many notes about memories that are no longer there were removed. */
	public function forget_gone(): int {
		global $wpdb;
		$table = Schema::table( 'documents' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- a table name of this plugin's own.
		return (int) $wpdb->query( "DELETE d FROM {$table} d LEFT JOIN {$wpdb->posts} p ON p.ID = d.post_id WHERE p.ID IS NULL" );
	}
}
