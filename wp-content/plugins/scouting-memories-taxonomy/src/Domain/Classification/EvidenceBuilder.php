<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Document\FieldText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns finds into the evidence a historian reads (contract 5.4, "evidence").
 *
 * One job: for each find, say which piece of the memory it is in, on which page, where
 * (counted in characters from the start of that piece, or of that PDF page), the exact
 * words that matched, and a short line of the text around them.
 */
final class EvidenceBuilder {

	public function __construct(
		private int $most,
		private int $snippet_length
	) {}

	/**
	 * @param Hit[]       $hits
	 * @param FieldText[] $fields The memory's pieces of text.
	 * @param string      $role   'match', 'supporting' or 'unknown'.
	 * @param int|null    $most   How many to keep; the configured number when left out.
	 * @return array<int,array<string,mixed>>
	 */
	public function from_hits( array $hits, array $fields, string $role = 'match', ?int $most = null ): array {
		// Title first, then the Subject field, the text, the excerpt, and the PDF pages in order.
		usort( $hits, static fn( Hit $a, Hit $b ): int => array( $a->field, $a->start ) <=> array( $b->field, $b->start ) );

		$evidence = array();
		$seen     = array();
		foreach ( $hits as $hit ) {
			if ( isset( $seen[ $hit->key() ] ) ) {
				continue;
			}
			$seen[ $hit->key() ] = true;

			$field   = $fields[ $hit->field ];
			$tokens  = $field->tokens();
			$matched = substr( $tokens->text, $hit->start, $hit->end - $hit->start );
			$item    = array(
				'field'   => $field->field,
				'page'    => $field->page,
				'offset'  => $tokens->characters_before( $hit->start ),
				'length'  => mb_strlen( $matched, 'UTF-8' ),
				'matched' => $matched,
				'snippet' => $tokens->snippet( $hit->start, $hit->end, $this->snippet_length ),
				'role'    => $role,
				'kind'    => $hit->kind,
			);
			if ( null !== $field->document ) {
				$item['document'] = $field->document;
			}
			if ( $hit->other_number ) {
				$item['form'] = 'other_number'; // Found through the plural or the singular of a name, not the name as typed.
			}
			$evidence[] = $item;

			if ( count( $evidence ) >= ( $most ?? $this->most ) ) {
				break;
			}
		}
		return $evidence;
	}

	/**
	 * Evidence that is a fact about the memory, not a place in its text: a term it is filed
	 * under, its years, one of its places.
	 *
	 * @param string[] $facts
	 * @return array<int,array<string,mixed>>
	 */
	public function from_facts( string $field, array $facts ): array {
		$evidence = array();
		foreach ( $facts as $fact ) {
			$evidence[] = array(
				'field'   => $field,
				'page'    => null,
				'offset'  => 0,
				'length'  => 0,
				'matched' => $fact,
				'snippet' => $fact,
				'role'    => 'match',
				'kind'    => 'fact',
			);
		}
		return $evidence;
	}
}
