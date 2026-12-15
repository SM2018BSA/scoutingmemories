<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hands a proposal to the Scouting Memories Taxonomy plugin (shared contract, section 6.1).
 *
 * One job: call "propose_entry" (which adds a CANDIDATE entry to the historical dictionary)
 * and "propose_rule" (which adds a DRAFT rule). Both write only to the Taxonomy plugin's
 * own data, through its own API, and only when the signed-in person holds the Taxonomy
 * plugin's right for it; that plugin checks. Nothing proposed here is approved, verified
 * or filed: a historian does that in the Taxonomy plugin.
 */
final class TaxonomyProposals {

	public function __construct( private ContractApi $api ) {}

	/**
	 * @param array<string,mixed> $entry Contract 5.2, status "candidate".
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,entry_key?:string}
	 */
	public function propose_entry( array $entry ): array {
		return $this->api->ask( 'propose_entry', $entry );
	}

	/**
	 * @param array<string,mixed> $rule Contract 5.3, status "draft".
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}
	 */
	public function propose_rule( array $rule ): array {
		return $this->api->ask( 'propose_rule', $rule );
	}

	/**
	 * Why nothing can be handed over right now; null when it can.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}|null
	 */
	public function why_unavailable( string $method ): ?array {
		return $this->api->why_unavailable( $method );
	}
}
