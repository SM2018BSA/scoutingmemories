<?php
namespace ScoutingMemories\Discovery\Infrastructure\Integration;

use ScoutingMemories\Discovery\Application\Api\DiscoveryApi;
use ScoutingMemories\Discovery\Application\Collection\CollectionMembers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * This plugin's side of the shared contract's named hooks.
 *
 *   sm_hds_contract_versions ........... says which contract version this plugin follows
 *   sm_discovery_api ................... hands out the API object (section 6.2)
 *   sm_taxonomy_collection_post_ids .... answers "which memories does this collection hold?"
 *
 * One job: connect those three names to the objects that do the work. The other plugins are
 * met only through these names and plain arrays; none of their classes, tables or files is
 * named anywhere in this plugin.
 */
final class ContractHooks {

	public const SLUG = 'scouting-memories-discovery';

	public function __construct(
		private DiscoveryApi $api,
		private CollectionMembers $members
	) {}

	public function register(): void {
		add_filter( 'sm_hds_contract_versions', array( $this, 'versions' ) );
		add_filter( 'sm_discovery_api', array( $this, 'api' ) );
		add_filter( 'sm_taxonomy_collection_post_ids', array( $this, 'collection_post_ids' ), 10, 2 );
	}

	/**
	 * @param mixed $versions
	 * @return array<string,string>
	 */
	public function versions( $versions ) {
		$versions               = is_array( $versions ) ? $versions : array();
		$versions[ self::SLUG ] = SMD_CONTRACT;
		return $versions;
	}

	/** @return DiscoveryApi */
	public function api() {
		return $this->api;
	}

	/**
	 * @param mixed $answer        null until somebody answers.
	 * @param mixed $collection_id
	 * @return int[]|mixed The memories' numbers; the value as it came when the number given is
	 *                     not a collection, so the caller knows nobody answered.
	 */
	public function collection_post_ids( $answer, $collection_id = 0 ) {
		try {
			$ids = is_scalar( $collection_id ) ? $this->members->post_ids( (int) $collection_id ) : null;
		} catch ( \Throwable $problem ) {
			$ids = null;
		}
		return null === $ids ? $answer : $ids;
	}
}
