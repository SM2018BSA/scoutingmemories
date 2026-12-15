<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Domain\Recommendation\CandidatePlacement;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Candidate collections: the subjects the scan thinks could be a discovery card.
 *
 * One job: list the candidates with their score and where each would belong. Nothing is
 * created from here: a candidate is a suggestion a historian reads.
 */
final class CandidatesReport implements Report {

	public function __construct( private RecommendationRepository $recommendations ) {}

	public function key(): string {
		return 'candidates';
	}

	public function title(): string {
		return 'Candidate collections';
	}

	public function intro(): string {
		return 'Subjects that enough public memories name in their title or Subject field to be worth a discovery card, the highest score first. Only memories the public may see are counted. Click a candidate to see how its score was worked out, its phrases and its memories. A candidate is a suggestion: nothing is created.';
	}

	public function columns(): array {
		return array(
			'candidate' => 'Candidate',
			'score'     => 'Score',
			'belongs'   => 'Where it would belong',
			'public'    => 'Public memories',
			'primary'   => 'Name it in the title or Subject field',
			'secondary' => 'Repeat it elsewhere',
			'passing'   => 'Mention it in passing',
			'inside'    => 'Goes with',
			'curated'   => 'A Subject field value',
		);
	}

	public function choices(): array {
		return array_merge( array( '' => 'All candidates' ), CandidatePlacement::labels() );
	}

	public function has_search(): bool {
		return true;
	}

	public function page( array $run, array $args ): array {
		$show = (string) ( $args['show'] ?? '' );
		$all  = array();
		$from = 0;
		do {
			$page = $this->recommendations->page(
				(int) $run['id'],
				array(
					'type'   => 'discovery_card',
					'search' => (string) ( $args['search'] ?? '' ),
					'limit'  => 500,
					'offset' => $from,
				)
			);
			foreach ( $page['rows'] as $row ) {
				if ( '' === $show || ( $row['details']['placement'] ?? '' ) === $show ) {
					$all[] = $row;
				}
			}
			$from += 500;
		} while ( $from < $page['total'] );

		$rows = array();
		foreach ( array_slice( $all, max( 0, (int) ( $args['offset'] ?? 0 ) ), max( 1, (int) ( $args['limit'] ?? 50 ) ) ) as $row ) {
			$details = (array) $row['details'];
			$signals = (array) $row['signals'];
			$parent  = (string) ( $details['parent_phrase'] ?? '' );
			$rows[]  = array(
				'candidate' => array(
					'text' => (string) $row['title'],
					'view' => 'candidate',
					'id'   => (int) $row['recommendation_id'],
				),
				'score'     => (int) $row['score'],
				'belongs'   => CandidatePlacement::label( (string) ( $details['placement'] ?? '' ) ),
				'public'    => (int) ( $signals['public_documents'] ?? 0 ),
				'primary'   => (int) ( $signals['primary_documents'] ?? 0 ),
				'secondary' => (int) ( $signals['secondary_documents'] ?? 0 ),
				'passing'   => (int) ( $details['passing_mentions'] ?? 0 ),
				'inside'    => '' !== $parent ? $parent : (string) ( $details['related_to'] ?? '' ),
				'curated'   => ! empty( $details['is_subject_value'] ) ? 'Yes' : '',
			);
		}
		return array(
			'total' => count( $all ),
			'rows'  => $rows,
		);
	}
}
