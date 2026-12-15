<?php
namespace ScoutingMemories\Analysis\Application\Api;

use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What other code may ask this plugin (shared contract, section 6.3).
 *
 * One job: the three read-only methods reached with apply_filters( 'sm_analysis_api', null ).
 * It hands out plain arrays, writes nothing and throws nothing.
 */
final class AnalysisApi {

	public function __construct(
		private RunRepository $runs,
		private RecommendationRepository $recommendations
	) {}

	public function contract_version(): string {
		return SMA_CONTRACT;
	}

	/**
	 * The newest scan.
	 *
	 * @return array{run_id:int,status:string,finished_at:string,documents:int,public_documents:int}|null Null when there has never been a scan.
	 */
	public function latest_run(): ?array {
		$run = $this->runs->latest();
		if ( ! $run ) {
			return null;
		}
		return array(
			'run_id'           => (int) $run['id'],
			'status'           => (string) $run['status'],
			'finished_at'      => (string) ( $run['finished_at'] ?? '' ),
			'documents'        => (int) $run['documents'],
			'public_documents' => (int) $run['public_documents'],
		);
	}

	/**
	 * The recommendations of the newest finished scan, highest score first.
	 *
	 * @param array{type?:string,status?:string,limit?:int,offset?:int} $args
	 * @return array<int,array<string,mixed>> Each in the shape "sm-hds/recommendation/1".
	 */
	public function recommendations( array $args = array() ): array {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return array();
		}
		$page = $this->recommendations->page(
			(int) $run['id'],
			array(
				'type'   => (string) ( $args['type'] ?? '' ),
				'status' => (string) ( $args['status'] ?? '' ),
				'limit'  => max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) ),
				'offset' => max( 0, (int) ( $args['offset'] ?? 0 ) ),
			)
		);
		return array_map( array( RecommendationRepository::class, 'to_contract' ), $page['rows'] );
	}
}
