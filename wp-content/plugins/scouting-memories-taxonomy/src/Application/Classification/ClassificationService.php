<?php
namespace ScoutingMemories\Taxonomy\Application\Classification;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Classification\RuleSet;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\RuleRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classifying memories with the dictionary and rules as they stand.
 *
 * One job: gather the subjects and rules for a run, and run the classifier over a memory.
 * It stores nothing and files nothing: what comes back is a list of results for the caller
 * to show, to keep, or to throw away.
 */
final class ClassificationService {

	private ?Classifier $classifier = null;

	public function __construct(
		private EntryRepository $entries,
		private RuleRepository $rules,
		private DocumentBuilder $documents
	) {}

	/**
	 * The subjects and rules for a run.
	 *
	 * @param bool     $include_drafts Also candidate entries and draft rules (a dry run, a preview). Their results always need review.
	 * @param string[] $entry_keys     Only the rules of these subjects; every subject's when empty.
	 */
	public function rule_set( bool $include_drafts, array $entry_keys = array() ): RuleSet {
		$entry_statuses = $include_drafts ? array( Entry::APPROVED, Entry::CANDIDATE ) : array( Entry::APPROVED );
		$rule_statuses  = $include_drafts ? array( Rule::VALIDATED, Rule::DRAFT ) : array( Rule::VALIDATED );

		$rules = $this->rules->current( $rule_statuses );
		if ( $entry_keys ) {
			$rules = array_values( array_filter( $rules, static fn( Rule $rule ): bool => in_array( $rule->entry_key, $entry_keys, true ) ) );
		}
		return $this->rule_set_of( $this->entries->find_all( array( 'status' => $entry_statuses ) ), $rules );
	}

	/**
	 * A run made of the given subjects and rules (a preview of a rule that is not saved yet).
	 *
	 * @param Entry[] $entries
	 * @param Rule[]  $rules
	 */
	public function rule_set_of( array $entries, array $rules ): RuleSet {
		$set = new RuleSet( $entries, $rules, array( Classifier::VERSION, Config::text_weight() ) );

		// Looking for places in PDF text costs time; it is only done when a rule asks about a place.
		$asks_place = false;
		foreach ( $set->rules() as $rule ) {
			foreach ( array_merge( $rule->conditions['all'], $rule->conditions['any'], $rule->conditions['none'] ) as $condition ) {
				$asks_place = $asks_place || 'place_is' === $condition['type'];
			}
		}
		$this->documents->read_places_from_text( $asks_place );
		return $set;
	}

	/**
	 * @param array<string,mixed> $document A document in the contract's shape.
	 * @return array<int,array<string,mixed>> Results in the contract's shape.
	 */
	public function classify( array $document, RuleSet $set ): array {
		return $this->classifier()->classify( Document::from_array( $document ), $set );
	}

	/**
	 * Cut a document's text into words, ready for the rules (the queue's "normalizing" step).
	 *
	 * @param array<string,mixed> $document A document in the contract's shape.
	 */
	public function prepare( array $document ): Document {
		$prepared = Document::from_array( $document );
		foreach ( $prepared->fields() as $field ) {
			$field->tokens();
		}
		return $prepared;
	}

	/** @return array<int,array<string,mixed>> Results in the contract's shape (the queue's "matching" step). */
	public function classify_prepared( Document $document, RuleSet $set ): array {
		return $this->classifier()->classify( $document, $set );
	}

	private function classifier(): Classifier {
		if ( null === $this->classifier ) {
			$this->classifier = new Classifier(
				Config::limit( 'evidence_per_result' ),
				Config::limit( 'snippet_length' ),
				Config::limit( 'exclusion_distance' ),
				Config::limit( 'edition_year_distance' ),
				Config::text_weight()
			);
		}
		return $this->classifier;
	}
}
