<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Matching\FuzzyPhraseMatcher;
use ScoutingMemories\Taxonomy\Domain\Matching\NearWordIndex;
use ScoutingMemories\Taxonomy\Domain\Matching\PhraseAutomaton;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;
use ScoutingMemories\Taxonomy\Domain\Text\WordForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything one classification run works with: the subjects in play and their rules.
 *
 * One job: be built once and used for every memory of a run. It gathers every phrase the
 * run looks for (each subject's names, its supporting and ruling-out words, each of those in
 * its plural and its singular, and the phrases the rules name) into one matcher, and it knows
 * which subject sits under which.
 */
final class RuleSet {

	/** @var array<string,Entry> By entry key. */
	private array $entries = array();

	/** @var Rule[] */
	private array $rules = array();

	/** @var array<string,string[]> Parent key => child keys. */
	private array $children = array();

	/** @var array<string,int> Phrase (words joined by spaces) => its number in the matcher. */
	private array $phrases = array();

	/** @var array<string,string> A name or word of a subject => its other number (plural or singular). */
	private array $forms = array();

	private ?PhraseAutomaton $automaton = null;

	private ?NearWordIndex $near_words = null;

	/**
	 * @param Entry[] $entries
	 * @param Rule[]  $rules      Rules for subjects that are not in $entries are left out.
	 * @param mixed[] $classifier What else decides a run's answers: the classifier's version and its numbers.
	 */
	public function __construct( array $entries, array $rules, private array $classifier = array() ) {
		foreach ( $entries as $entry ) {
			$this->entries[ $entry->entry_key ] = $entry;
		}
		foreach ( $this->entries as $entry ) {
			if ( '' !== $entry->parent_entry_key && isset( $this->entries[ $entry->parent_entry_key ] ) ) {
				$this->children[ $entry->parent_entry_key ][] = $entry->entry_key;
			}
		}
		foreach ( $rules as $rule ) {
			if ( isset( $this->entries[ $rule->entry_key ] ) ) {
				$this->rules[] = $rule;
			}
		}
	}

	/** @return array<string,Entry> */
	public function entries(): array {
		return $this->entries;
	}

	public function entry( string $entry_key ): ?Entry {
		return $this->entries[ $entry_key ] ?? null;
	}

	/** @return Rule[] */
	public function rules(): array {
		return $this->rules;
	}

	/** @return Entry[] The subjects directly under a subject. */
	public function children_of( string $entry_key ): array {
		return array_map( fn( string $key ): Entry => $this->entries[ $key ], $this->children[ $entry_key ] ?? array() );
	}

	/** Whether one subject sits somewhere above the other (or they are the same). */
	public function related( string $one, string $other ): bool {
		return $one === $other || $this->is_above( $one, $other ) || $this->is_above( $other, $one );
	}

	/** True for two different subjects that hang under the same parent (two editions of one event). */
	public function siblings( string $one, string $other ): bool {
		$parent = isset( $this->entries[ $one ] ) ? $this->entries[ $one ]->parent_entry_key : '';
		return $one !== $other && '' !== $parent && isset( $this->entries[ $other ] ) && $parent === $this->entries[ $other ]->parent_entry_key;
	}

	public function is_above( string $ancestor, string $entry_key ): bool {
		$seen = array();
		while ( isset( $this->entries[ $entry_key ] ) && ! isset( $seen[ $entry_key ] ) ) {
			$seen[ $entry_key ] = true;
			$entry_key          = $this->entries[ $entry_key ]->parent_entry_key;
			if ( $entry_key === $ancestor ) {
				return true;
			}
		}
		return false;
	}

	/** The matcher's number for a phrase, or null when the run does not look for it. */
	public function phrase_id( string $phrase ): ?int {
		$this->automaton();
		return $this->phrases[ Tokenizer::key( $phrase ) ] ?? null;
	}

	/**
	 * The matcher's number for the other number of a subject's name or word ("conclaves" for
	 * "Conclave"), or null: the phrase has none, or somebody typed that form as a name or word
	 * of its own, and then it belongs to whoever typed it.
	 */
	public function other_number_id( string $phrase ): ?int {
		$this->automaton();
		$form = $this->forms[ Tokenizer::key( $phrase ) ] ?? null;
		return null === $form ? null : ( $this->phrases[ $form ] ?? null );
	}

	/**
	 * The words that near-spelling conditions look for first, for one pass over a text. Only
	 * for a phrase with one wrong letter allowed and no word that must be spelled right; the
	 * others are looked for phrase by phrase (see ConditionEvaluator).
	 */
	public function near_words(): NearWordIndex {
		if ( null !== $this->near_words ) {
			return $this->near_words;
		}
		$this->near_words = new NearWordIndex();
		foreach ( $this->rules as $rule ) {
			foreach ( array_merge( $rule->conditions['all'], $rule->conditions['any'], $rule->conditions['none'] ) as $condition ) {
				if ( 'fuzzy' !== $condition['type'] || 1 !== max( 1, min( 2, (int) $condition['max_edits'] ) ) ) {
					continue;
				}
				foreach ( $condition['value'] as $phrase ) {
					$words = Tokenizer::words( $phrase );
					$pivot = FuzzyPhraseMatcher::pivot( $words );
					if ( null !== $pivot ) {
						$this->near_words->add( $words[ $pivot ] );
					}
				}
			}
		}
		return $this->near_words;
	}

	/** The one matcher for every phrase of the run. */
	public function automaton(): PhraseAutomaton {
		if ( null !== $this->automaton ) {
			return $this->automaton;
		}
		$this->automaton = new PhraseAutomaton();
		$typed           = array();

		foreach ( $this->entries as $entry ) {
			foreach ( array_merge( $entry->names(), $entry->supporting_terms, $entry->exclusion_terms ) as $phrase ) {
				$key = $this->add_phrase( $phrase );
				if ( '' !== $key ) {
					$typed[ $key ] = true;
				}
			}
		}
		// Each name and word also in its other number, unless somebody typed that form already.
		foreach ( array_keys( $typed ) as $key ) {
			$form = WordForms::other_number( $key );
			if ( null !== $form && ! isset( $typed[ $form ] ) ) {
				$this->add_phrase( $form );
				$this->forms[ $key ] = $form;
			}
		}
		foreach ( $this->rules as $rule ) {
			foreach ( array_merge( $rule->conditions['all'], $rule->conditions['any'], $rule->conditions['none'] ) as $condition ) {
				if ( in_array( $condition['type'], array( 'phrase', 'near' ), true ) ) {
					foreach ( array_merge( $condition['value'], $condition['with'] ?? array() ) as $phrase ) {
						$this->add_phrase( $phrase );
					}
				}
			}
		}
		return $this->automaton;
	}

	/**
	 * A fingerprint of the run's subjects and rules, and of the classifier that reads them.
	 * When it and a memory's own fingerprint are both unchanged, classifying the memory again
	 * would give the same answer.
	 */
	public function hash(): string {
		$parts = $this->classifier ? array( $this->classifier ) : array();
		foreach ( $this->entries as $entry ) {
			$parts[] = $entry->to_array();
		}
		foreach ( $this->rules as $rule ) {
			$parts[] = array( $rule->rule_key, $rule->version, $rule->status, $rule->auto_apply );
		}
		return sha1( (string) json_encode( $parts, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}

	/** @return string The phrase as the matcher knows it: its words joined by single spaces. */
	private function add_phrase( string $phrase ): string {
		$words = Tokenizer::words( $phrase );
		$key   = implode( ' ', $words );
		if ( '' !== $key && ! isset( $this->phrases[ $key ] ) ) {
			$this->phrases[ $key ] = count( $this->phrases );
			$this->automaton->add( $this->phrases[ $key ], $words );
		}
		return $key;
	}
}
