<?php
namespace ScoutingMemories\Discovery\Infrastructure\Integration;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Subject\SubjectFieldProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the fields of the approved subjects from the Taxonomy plugin (shared contract 6.1,
 * `sm_taxonomy_api`, vocabulary()). It only reads, and answers nothing when that plugin is
 * switched off.
 */
final class TaxonomyVocabularyAdapter implements SubjectFieldProvider {

	/** @var array<string,string[]>|null */
	private ?array $fields = null;

	public function slugs_by_field(): array {
		if ( null !== $this->fields ) {
			return $this->fields;
		}
		$this->fields = array();
		$api          = apply_filters( 'sm_taxonomy_api', null );
		if ( ! is_object( $api ) || ! method_exists( $api, 'vocabulary' ) ) {
			return $this->fields;
		}
		$offset = 0;
		do {
			$entries = $api->vocabulary(
				array(
					'status' => 'approved',
					'limit'  => 500,
					'offset' => $offset,
				)
			);
			$entries = is_array( $entries ) ? $entries : array();
			foreach ( $entries as $entry ) {
				if ( is_array( $entry ) && Config::subject_taxonomy() === ( $entry['taxonomy'] ?? '' ) && ! empty( $entry['term_slug'] ) && ! empty( $entry['domain'] ) ) {
					$this->fields[ (string) $entry['domain'] ][] = (string) $entry['term_slug'];
				}
			}
			$offset += 500;
		} while ( 500 === count( $entries ) && $offset < 20000 );

		return $this->fields;
	}
}
