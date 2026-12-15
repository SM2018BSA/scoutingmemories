<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which state of a memory's PDF text it was last queued for, in the plugin's own table
 * wp_smt_pdf_text_jobs.
 *
 * One job: remember, per memory, a fingerprint of how far its PDFs were read when the
 * plugin queued it, and the job it made, so the same complete text queues a memory once.
 * Nothing is kept on the memory itself.
 */
final class PdfTextJobs {

	/** @return array{signature:string,job_id:int,queued_at:string}|null */
	public function get( int $post_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'pdf_text_jobs' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the plugin's own table name.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT signature, job_id, queued_at FROM {$table} WHERE post_id = %d", $post_id ), ARRAY_A );
		return $row ? array(
			'signature' => (string) $row['signature'],
			'job_id'    => (int) $row['job_id'],
			'queued_at' => (string) $row['queued_at'],
		) : null;
	}

	public function signature( int $post_id ): string {
		return $this->get( $post_id )['signature'] ?? '';
	}

	public function remember( int $post_id, string $signature, int $job_id ): void {
		global $wpdb;
		$wpdb->replace(
			Schema::table( 'pdf_text_jobs' ),
			array(
				'post_id'   => $post_id,
				'signature' => $signature,
				'job_id'    => $job_id,
				'queued_at' => current_time( 'mysql', true ),
			)
		);
	}

	public function forget( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'pdf_text_jobs' ), array( 'post_id' => $post_id ) );
	}
}
