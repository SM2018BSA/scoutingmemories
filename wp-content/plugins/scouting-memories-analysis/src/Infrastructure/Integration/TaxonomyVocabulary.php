<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The approved vocabulary of the Scouting Memories Taxonomy plugin, when that plugin is on.
 *
 * One job: read dictionary entries through the contract's hook "sm_taxonomy_api" and
 * nothing else. When the plugin is off, its contract version does not fit, or the call goes
 * wrong, the answer is simply "not available" and the scan carries on without it.
 */
final class TaxonomyVocabulary {

	public function __construct( private ContractApi $api ) {}

	/** "on", "off" or "version" (on, but its contract version does not fit). */
	public function state(): string {
		return $this->api->state();
	}

	public function reported_version(): string {
		return $this->api->reported_version();
	}

	/**
	 * One page of approved entries (shared contract, section 5.2).
	 *
	 * @return array<int,array<string,mixed>>|null Null when the vocabulary is not available.
	 */
	public function approved( int $limit, int $offset ): ?array {
		return $this->entries( 'approved', $limit, $offset );
	}

	/**
	 * One page of the entries in one state: "approved" or "candidate".
	 *
	 * @return array<int,array<string,mixed>>|null Null when the vocabulary is not available.
	 */
	public function entries( string $status, int $limit, int $offset ): ?array {
		$entries = $this->api->call(
			'vocabulary',
			array(
				'status' => $status,
				'limit'  => $limit,
				'offset' => $offset,
			)
		);
		if ( ! is_array( $entries ) ) {
			return null;
		}
		return array_values( array_filter( $entries, static fn( $entry ): bool => is_array( $entry ) && ! empty( $entry['entry_key'] ) ) );
	}

	/**
	 * One entry of the dictionary, approved or not.
	 *
	 * @return array<string,mixed>|null Null when there is no such entry, or the dictionary is not available.
	 */
	public function find_entry( string $entry_key ): ?array {
		$entry = $this->api->call( 'find_entry', $entry_key );
		return is_array( $entry ) && ! empty( $entry['entry_key'] ) ? $entry : null;
	}
}
