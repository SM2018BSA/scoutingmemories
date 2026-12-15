<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Domain\Document\FieldText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where every phrase of a run was found in one memory.
 *
 * One job: read the memory's words once, with the run's one matcher, and then answer
 * "where is this phrase?" for any rule without reading the text again.
 */
final class DocumentMatches {

	/**
	 * @param FieldText[]                                  $fields The memory's pieces of text.
	 * @param array<int,Hit[]>                             $found  Phrase number => where it was found.
	 * @param array<string,array<int,array{0:int,1:int}>> $near   A word near-spelling conditions look for => where it,
	 *                                                             or a word one letter off, stands: piece of text, place.
	 */
	private function __construct(
		public readonly Document $document,
		public readonly array $fields,
		public readonly RuleSet $set,
		private array $found,
		private array $near
	) {}

	public static function scan( Document $document, RuleSet $set ): self {
		$fields     = $document->fields();
		$found      = array();
		$near       = array();
		$automaton  = $set->automaton();
		$near_words = $set->near_words();

		foreach ( $fields as $number => $field ) {
			$tokens = $field->tokens();
			if ( ! $automaton->is_empty() ) {
				foreach ( $automaton->search( $tokens->words ) as $match ) {
					$found[ $match[0] ][] = new Hit( $number, $match[1], $match[2], $tokens->starts[ $match[1] ], $tokens->ends[ $match[2] ] );
				}
			}
			if ( ! $near_words->is_empty() ) {
				foreach ( $near_words->among( $tokens->words ) as $place => $wanted ) {
					foreach ( $wanted as $word ) {
						$near[ $word ][] = array( $number, $place );
					}
				}
			}
		}
		return new self( $document, $fields, $set, $found, $near );
	}

	/**
	 * Where a word that near-spelling conditions look for stands, spelled right or one letter off.
	 *
	 * @return array<int,array{0:int,1:int}> Each: piece of text, place of the word in it.
	 */
	public function near_word( string $word ): array {
		return $this->near[ $word ] ?? array();
	}

	/**
	 * Where any of some phrases was found, in the pieces of text a condition looks at.
	 *
	 * @param string[] $phrases
	 * @param string   $field   'any', 'title', 'subject', 'content' or 'ocr'.
	 * @param bool     $forms   Also each phrase's other number (plural or singular). For a
	 *                          subject's own names and words; words typed into a rule are
	 *                          looked for as typed.
	 * @return Hit[]
	 */
	public function of( array $phrases, string $field = 'any', bool $forms = false ): array {
		$hits = array();
		foreach ( $phrases as $phrase ) {
			$id = $this->set->phrase_id( $phrase );
			foreach ( null === $id ? array() : ( $this->found[ $id ] ?? array() ) as $hit ) {
				if ( $this->fields[ $hit->field ]->is( $field ) ) {
					$hits[ $hit->key() ] = $hit;
				}
			}
			$other = $forms ? $this->set->other_number_id( $phrase ) : null;
			foreach ( null === $other ? array() : ( $this->found[ $other ] ?? array() ) as $hit ) {
				if ( ! isset( $hits[ $hit->key() ] ) && $this->fields[ $hit->field ]->is( $field ) ) {
					$hits[ $hit->key() ] = $hit->as_other_number();
				}
			}
		}
		return array_values( $hits );
	}
}
