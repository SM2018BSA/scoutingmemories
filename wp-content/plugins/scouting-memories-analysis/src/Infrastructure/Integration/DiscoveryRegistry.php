<?php
namespace ScoutingMemories\Analysis\Infrastructure\Integration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The names on record, as the Discovery plugin counts them (shared contract 6.2, version
 * 1.3.0: entity_sources()).
 *
 * One job: say, for councils, camps, lodges and states, how many names are on record, how
 * many of them have at least one public memory, and in which ways the names can be
 * grouped. Nothing is guessed: when Discovery does not offer this, the answer is null and
 * the screen says "not known yet". The number on record is never a reason for a
 * recommendation.
 */
final class DiscoveryRegistry {

	/** @var array<string,array{entity_type:string,label:string,total:int,with_public_documents:int,group_by:array<string,array{label:string,groups:int}>}>|null|false */
	private $sources = false;

	public function __construct( private ContractApi $api ) {}

	/** True when Discovery answers entity_sources(). */
	public function is_known(): bool {
		return null !== $this->sources();
	}

	/**
	 * @return array{entity_type:string,label:string,total:int,with_public_documents:int,group_by:array<string,array{label:string,groups:int}>}|null Null when it is not known.
	 */
	public function source( string $entity_type ): ?array {
		return $this->sources()[ $entity_type ] ?? null;
	}

	/** How many names with memories a way of grouping places in a group; 0 when Discovery does not say. */
	public function grouped_names( string $entity_type, string $method ): int {
		return (int) ( $this->source( $entity_type )['group_by'][ $method ]['names'] ?? 0 );
	}

	/** How many groups a way of grouping gives for a source; 0 when Discovery does not list it. */
	public function groups( string $entity_type, string $method ): int {
		return (int) ( $this->source( $entity_type )['group_by'][ $method ]['groups'] ?? 0 );
	}

	/**
	 * The groups of one way of grouping that have memories, as Discovery counts them.
	 *
	 * @return array<int,array{key:string,label:string,names:int,memories:int}>
	 */
	public function group_counts( string $entity_type, string $method ): array {
		$answer = $this->api->call(
			'group_counts',
			array(
				'terms'       => array(),
				'match'       => 'any',
				'entity_type' => $entity_type,
				'group_by'    => $method,
			)
		);
		$groups = array();
		foreach ( is_array( $answer ) ? $answer : array() as $group ) {
			if ( is_array( $group ) && isset( $group['group'] ) ) {
				$groups[] = array(
					'key'      => (string) $group['group'],
					'label'    => (string) ( $group['label'] ?? $group['group'] ),
					'names'    => (int) ( $group['names_with_documents'] ?? 0 ),
					'memories' => (int) ( $group['public_documents'] ?? 0 ),
				);
			}
		}
		return $groups;
	}

	/** @return array<string,array<string,mixed>>|null */
	private function sources(): ?array {
		if ( false !== $this->sources ) {
			return $this->sources;
		}
		$answer        = $this->api->call( 'entity_sources' );
		$this->sources = null;
		if ( ! is_array( $answer ) ) {
			return null;
		}
		$this->sources = array();
		foreach ( $answer as $source ) {
			if ( ! is_array( $source ) || empty( $source['entity_type'] ) ) {
				continue;
			}
			$methods = array();
			foreach ( (array) ( $source['group_by'] ?? array() ) as $method ) {
				if ( is_array( $method ) && ! empty( $method['method'] ) ) {
					$methods[ (string) $method['method'] ] = array(
						'label'  => (string) ( $method['label'] ?? $method['method'] ),
						'groups' => (int) ( $method['groups'] ?? 0 ),
						'names'  => (int) ( $method['names_with_documents'] ?? 0 ),
					);
				}
			}
			$this->sources[ (string) $source['entity_type'] ] = array(
				'entity_type'           => (string) $source['entity_type'],
				'label'                 => (string) ( $source['label'] ?? $source['entity_type'] ),
				'total'                 => (int) ( $source['total'] ?? 0 ),
				'with_public_documents' => (int) ( $source['with_public_documents'] ?? 0 ),
				'public_documents'      => (int) ( $source['public_documents'] ?? 0 ),
				'group_by'              => $methods,
			);
		}
		return $this->sources;
	}
}
