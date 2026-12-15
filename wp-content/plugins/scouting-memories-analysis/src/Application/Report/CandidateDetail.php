<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidatePlacement;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything a scan says about one candidate collection.
 *
 * One job: the candidate's score with each part explained, its phrases, a sample of its
 * memories, what it overlaps (each existing term by the name a person knows it by), and
 * the recommendations stored for it (in the shape of the shared contract, section 5.5).
 */
final class CandidateDetail {

	public function __construct(
		private RecommendationRepository $recommendations,
		private MemoryTitles $titles,
		private ScoutingFormsIndex $index
	) {}

	/**
	 * @param array<string,mixed> $run
	 * @return array<string,mixed>|null
	 */
	public function by_title( array $run, string $title ): ?array {
		$page = $this->recommendations->page(
			(int) $run['id'],
			array(
				'type'   => 'discovery_card',
				'search' => $title,
				'limit'  => 200,
			)
		);
		foreach ( $page['rows'] as $row ) {
			if ( 0 === strcasecmp( (string) $row['title'], trim( $title ) ) ) {
				return $this->detail( $run, $row );
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $run
	 * @return array<string,mixed>|null
	 */
	public function by_key( array $run, string $subject_key ): ?array {
		$page = $this->recommendations->page(
			(int) $run['id'],
			array(
				'type'        => 'discovery_card',
				'subject_key' => $subject_key,
				'limit'       => 1,
			)
		);
		return $page['rows'] ? $this->detail( $run, $page['rows'][0] ) : null;
	}

	/**
	 * @param array<string,mixed> $run
	 * @return array<string,mixed>|null
	 */
	public function by_id( array $run, int $recommendation_id ): ?array {
		$row = $this->recommendations->find( (int) $run['id'], $recommendation_id );
		if ( ! $row ) {
			return null;
		}
		return 'discovery_card' === $row['type'] ? $this->detail( $run, $row ) : $this->by_key( $run, (string) $row['subject_key'] );
	}

	/**
	 * @param array<string,mixed> $run
	 * @param array<string,mixed> $card The candidate's "discovery_card" recommendation.
	 * @return array<string,mixed>
	 */
	private function detail( array $run, array $card ): array {
		$details = (array) $card['details'];
		$sample  = array_map( 'intval', (array) ( $card['evidence']['sample_post_ids'] ?? array() ) );
		$titles  = $this->titles->of( $sample );
		$rows    = array();
		foreach ( $sample as $post_id ) {
			$rows[] = array(
				'post_id' => $post_id,
				'title'   => $titles[ $post_id ]['title'] ?? 'Memory ' . $post_id,
				'url'     => $titles[ $post_id ]['url'] ?? '',
			);
		}
		$all = $this->recommendations->page(
			(int) $run['id'],
			array(
				'subject_key' => (string) $card['subject_key'],
				'limit'       => 10,
			)
		);
		// The existing terms that hold some of the same memories, named as a person knows them.
		$overlap = array();
		foreach ( (array) ( $details['overlapping_terms'] ?? array() ) as $term ) {
			$taxonomy  = (string) ( $term['taxonomy'] ?? '' );
			$overlap[] = array(
				'taxonomy' => (string) ( Config::taxonomy_labels()[ $taxonomy ] ?? $taxonomy ),
				'name'     => $this->index->term_label( $taxonomy, (string) ( $term['name'] ?? '' ) ),
				'shared'   => (int) ( $term['shared'] ?? 0 ),
				'memories' => (int) ( $term['memories'] ?? 0 ),
			);
		}
		return array(
			'recommendation_id' => (int) $card['recommendation_id'],
			'subject_key'       => (string) $card['subject_key'],
			'title'             => (string) $card['title'],
			'phrase'            => (string) ( $details['phrase'] ?? '' ),
			'term_id'           => (int) ( $details['term_id'] ?? 0 ),
			'score'             => (int) $card['score'],
			'score_parts'       => (array) ( $details['score_parts'] ?? array() ),
			'placement'         => (string) ( $details['placement'] ?? '' ),
			'placement_label'   => CandidatePlacement::label( (string) ( $details['placement'] ?? '' ) ),
			'signals'           => (array) $card['signals'],
			'phrases'           => (array) ( $card['evidence']['terms'] ?? array() ),
			'details'           => $details,
			'overlap_terms'     => $overlap,
			'sample'            => $rows,
			'recommendations'   => array_map( array( RecommendationRepository::class, 'to_contract' ), $all['rows'] ),
		);
	}
}
