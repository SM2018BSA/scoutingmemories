<?php
namespace ScoutingMemories\Taxonomy\Application\Api;

use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Application\Dictionary\DictionaryService;
use ScoutingMemories\Taxonomy\Application\Queue\JobService;
use ScoutingMemories\Taxonomy\Application\Rules\RuleService;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What other plugins may ask this plugin (contract 6.1).
 *
 * One job: answer the eight questions of the contract, in the contract's shapes. Reached
 * with apply_filters( 'sm_taxonomy_api', null ) from "init" priority 20 on. The three
 * methods that write check the caller's right themselves and write only this plugin's own
 * tables: a candidate entry, a draft rule, a queued job.
 */
final class TaxonomyApi {

	public function __construct(
		private EntryRepository $entries,
		private DocumentBuilder $documents,
		private ClassificationService $classification,
		private DictionaryService $dictionary,
		private RuleService $rules,
		private JobService $queue
	) {}

	public function contract_version(): string {
		return SMT_CONTRACT;
	}

	/**
	 * Dictionary entries (contract 5.2). Approved ones unless another status is asked for.
	 *
	 * @param array<string,mixed> $args domain, parent_entry_key, status (default approved), search, limit, offset.
	 * @return array<int,array<string,mixed>>
	 */
	public function vocabulary( array $args = array() ): array {
		$args['status'] = $args['status'] ?? Entry::APPROVED;
		$args['limit']  = max( 1, min( 500, (int) ( $args['limit'] ?? 100 ) ) );
		return array_map( static fn( Entry $entry ): array => $entry->to_array(), $this->entries->find_all( $args ) );
	}

	/** @return array<string,mixed>|null */
	public function find_entry( string $entry_key ): ?array {
		$entry = $this->entries->find_by_key( strtolower( trim( $entry_key ) ) );
		return $entry ? $entry->to_array() : null;
	}

	/** @return array<string,mixed>|null A document (contract 5.1); null when the number is not a memory. */
	public function build_document( int $post_id, bool $with_ocr = true ): ?array {
		return $this->documents->build( $post_id, $with_ocr );
	}

	/**
	 * Results (contract 5.4) for a document. Nothing is saved.
	 *
	 * @param array<string,mixed> $document A document (contract 5.1).
	 * @param array<string,mixed> $options  entry_keys (string[]), include_drafts (bool).
	 * @return array<int,array<string,mixed>>
	 */
	public function classify( array $document, array $options = array() ): array {
		$keys = array_values( array_filter( array_map( 'strval', (array) ( $options['entry_keys'] ?? array() ) ) ) );
		return $this->classification->classify( $document, $this->classification->rule_set( ! empty( $options['include_drafts'] ), $keys ) );
	}

	/**
	 * @param array<string,mixed> $entry An entry (contract 5.2). It is always kept as a candidate, unverified.
	 * @return array<string,mixed> An answer (contract 5.7) with entry_key.
	 */
	public function propose_entry( array $entry ): array {
		return $this->dictionary->propose( $entry );
	}

	/**
	 * @param array<string,mixed> $rule A rule (contract 5.3). It is always kept as a draft.
	 * @return array<string,mixed> An answer (contract 5.7) with rule_key and version.
	 */
	public function propose_rule( array $rule ): array {
		return $this->rules->propose( $rule );
	}

	/**
	 * @param array<string,mixed> $scope mode, post_ids, collection_id, dry_run (default true), batch_size.
	 * @return array<string,mixed> An answer (contract 5.7) with job_id.
	 */
	public function enqueue_scan( array $scope ): array {
		return $this->queue->enqueue( $scope );
	}
}
