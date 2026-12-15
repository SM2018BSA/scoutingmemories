<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PdfTextAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Which memories a queue job works through.
 *
 * One job: for a job's mode, count its memories and hand out the next few by number, in
 * rising order, so a job can stop anywhere and go on from the last number it finished. It
 * only reads, and never asks for more than a short list at a time.
 */
final class MemoryScope {

	/**
	 * @param array<string,mixed> $job
	 * @throws \RuntimeException When a collection job cannot learn the collection's memories.
	 */
	public function count( array $job ): int {
		global $wpdb;
		if ( JobMode::needs_post_ids( $job['mode'] ) ) {
			return count( self::listed( $job ) );
		}
		list( $join, $where ) = $this->narrowing( $job['mode'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- fixed pieces; the states come from the plugin's configuration.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} p {$join} WHERE p.post_type = 'post' AND p.post_status IN (" . self::statuses() . ") {$where}" );
	}

	/**
	 * The next memories after a number.
	 *
	 * @param array<string,mixed> $job
	 * @return int[]
	 */
	public function next( array $job, int $after_post_id, int $limit ): array {
		global $wpdb;
		$limit = max( 1, min( Config::limit( 'batch_size' ), $limit ) );

		if ( JobMode::needs_post_ids( $job['mode'] ) ) {
			$later = array_filter( self::listed( $job ), static fn( int $id ): bool => $id > $after_post_id );
			return array_slice( array_values( $later ), 0, $limit );
		}

		list( $join, $where ) = $this->narrowing( $job['mode'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p {$join} WHERE p.post_type = 'post' AND p.post_status IN (" . self::statuses() . ") {$where} AND p.ID > %d ORDER BY p.ID ASC LIMIT %d", $after_post_id, $limit ) );
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The memory numbers a job was handed, tidied: whole numbers, each once, rising.
	 *
	 * @param array<string,mixed> $job
	 * @return int[]
	 */
	private static function listed( array $job ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $job['scope']['post_ids'] ?? array() ) ) ) ) );
		sort( $ids );
		if ( $ids || JobMode::COLLECTION !== $job['mode'] ) {
			return $ids;
		}

		// A collection job that was handed no numbers asks which memories the collection holds,
		// afresh at every step, so the list is never kept in the job's row.
		$collection_id = (int) ( $job['scope']['collection_id'] ?? 0 );
		$held          = CollectionMemories::of( $collection_id );
		if ( null === $held ) {
			throw new \RuntimeException( sprintf( 'Nothing answers which memories collection %d holds. Switch Scouting Memories Discovery on, then press Retry.', $collection_id ) );
		}
		return $held;
	}

	/** @return array{0:string,1:string} What a mode adds to the question: a join and a condition. */
	private function narrowing( string $mode ): array {
		global $wpdb;
		switch ( $mode ) {
			case JobMode::OCR:
				return array( '', $wpdb->prepare( "AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s )", PdfTextAdapter::STORED_UNDER ) );

			case JobMode::UNCATEGORIZED:
				return array( '', $wpdb->prepare( "AND NOT EXISTS ( SELECT 1 FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tr.object_id = p.ID AND tt.taxonomy = %s )", SubjectTaxonomy::NAME ) );

			case JobMode::INCREMENTAL:
				$documents = Schema::table( 'documents' );
				return array( "LEFT JOIN {$documents} d ON d.post_id = p.ID", 'AND ( d.post_id IS NULL OR p.post_modified_gmt > d.classified_at )' );
		}
		return array( '', '' );
	}

	private static function statuses(): string {
		return "'" . implode( "','", array_map( 'esc_sql', Config::memory_statuses() ) ) . "'";
	}
}
