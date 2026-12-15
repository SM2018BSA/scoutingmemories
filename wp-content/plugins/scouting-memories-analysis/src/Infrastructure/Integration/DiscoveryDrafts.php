<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks the Scouting Memories Discovery plugin to make a draft collection (shared contract,
 * section 6.2, "create_draft_collection").
 *
 * One job: hand over a collection recommendation (contract 5.6). Discovery makes a DRAFT
 * collection from it, in its own data, when the signed-in person may edit collections; it
 * never publishes. When Discovery does not offer this, the answer says "not switched on"
 * and nothing happens.
 */
final class DiscoveryDrafts {

	public function __construct( private ContractApi $api ) {}

	/**
	 * @param array<string,mixed> $recommendation Contract 5.6.
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,collection_id?:int,edit_url?:string}
	 */
	public function create( array $recommendation ): array {
		return $this->api->ask( 'create_draft_collection', $recommendation );
	}

	/**
	 * Why no draft can be made right now; null when one can.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}|null
	 */
	public function why_unavailable(): ?array {
		return $this->api->why_unavailable( 'create_draft_collection' );
	}
}
