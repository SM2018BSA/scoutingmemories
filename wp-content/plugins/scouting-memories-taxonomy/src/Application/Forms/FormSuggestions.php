<?php
namespace ScoutingMemories\Taxonomy\Application\Forms;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Application\Filing\FilingService;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Classification\RuleSet;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subjects for a memory that is being added through a form.
 *
 * One job: say which approved subjects fit what a person has typed so far, and, once the
 * memory exists, file it under the subjects that person ticked. Only approved subjects and
 * validated rules are used. A chosen subject is kept as a result the contributor approved,
 * and its link is logged in a batch like every other link, so Rollback can undo it.
 */
final class FormSuggestions {

	/** The most subjects shown in the box, and the most a person can choose for one memory. */
	public const MOST_SHOWN  = 8;
	public const MOST_CHOSEN = 10;

	/** The reason kept with a result that a contributor chose in the form. */
	public const CHOSEN = 'chosen_in_form';

	/** What the box posts with the form: the ticked subjects, and the code that shows the box was drawn for this person. */
	public const SENT_SUBJECTS = 'smt_form_subjects';
	public const SENT_CODE     = 'smt_form_token';
	public const CODE_ACTION   = 'smt_form_subjects';

	private ?RuleSet $set = null;

	public function __construct(
		private ClassificationService $classification,
		private DocumentBuilder $documents,
		private ResultRepository $results,
		private FilingService $filing
	) {}

	/** Whether there is anything to suggest: at least one validated rule of an approved subject. */
	public function has_subjects(): bool {
		foreach ( $this->set()->rules() as $rule ) {
			$entry = $this->set()->entry( $rule->entry_key );
			if ( $entry && $entry->term_id > 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The approved subjects that fit what was typed, strongest first.
	 *
	 * @param array<string,mixed> $typed See DocumentBuilder::build_typed().
	 * @return array<int,array{entry_key:string,name:string,relationship:string,ticked:bool,found:string,field:string}>
	 *         "ticked" says the box should come ticked: the memory is mainly or partly about the subject.
	 */
	public function suggest( array $typed ): array {
		$out = array();
		foreach ( $this->classification->classify( $this->documents->build_typed( $typed ), $this->set() ) as $result ) {
			$entry = $this->set()->entry( (string) $result['entry_key'] );
			if ( ! $entry || $entry->term_id < 1 ) {
				continue;
			}
			$first = (array) ( $result['evidence'][0] ?? array() );
			$out[] = array(
				'entry_key'    => $entry->entry_key,
				'name'         => $entry->canonical_name,
				'relationship' => (string) $result['relationship'],
				'ticked'       => in_array( $result['relationship'], array( Classifier::PRIMARY, Classifier::SECONDARY ), true ),
				'found'        => (string) ( $first['matched'] ?? '' ),
				'field'        => (string) ( $first['field'] ?? '' ),
			);
			if ( count( $out ) >= self::MOST_SHOWN ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * File a new memory under the subjects its contributor ticked in the form.
	 *
	 * The caller has made sure the memory was just made by that person's own submission. Each
	 * chosen subject must be approved; anything else is left out. What the rules find in what
	 * was sent is kept as the evidence; a subject the rules do not find is filed all the same,
	 * because the contributor chose it.
	 *
	 * @param string[]            $entry_keys
	 * @param array<string,mixed> $typed What was sent with the form; see DocumentBuilder::build_typed().
	 * @return array<string,mixed> As FilingService::file_chosen(); adds result_ids.
	 */
	public function file_chosen( int $post_id, array $entry_keys, int $user_id, array $typed = array() ): array {
		$entry_keys = array_slice( array_values( array_unique( array_filter( array_map( 'strval', $entry_keys ) ) ) ), 0, self::MOST_CHOSEN );
		if ( $post_id < 1 || ! $entry_keys ) {
			return Answer::error( Answer::INVALID, 'No subject was chosen.' );
		}

		$document = $this->documents->build_typed( $typed );
		$found    = array_column( $this->classification->classify( $document, $this->set() ), null, 'entry_key' );
		$rule_ids = array();
		foreach ( $this->set()->rules() as $rule ) {
			$rule_ids[ $rule->rule_key ] = $rule->id;
		}

		$result_ids = array();
		foreach ( $entry_keys as $entry_key ) {
			$entry = $this->set()->entry( $entry_key );
			if ( ! $entry || $entry->term_id < 1 ) {
				continue; // Not an approved subject: nothing can be filed under it.
			}
			$result = $found[ $entry_key ] ?? array(
				'rule_key'     => '',
				'rule_version' => 0,
				'score'        => 0,
				'relationship' => Classifier::SECONDARY,
				'reasons'      => array(),
				'evidence'     => array(),
				'content_hash' => (string) $document['content_hash'],
			);

			// The contributor said the memory is about the subject: a passing mention or an
			// unclear find becomes "partly about"; "mainly about" stays.
			if ( Classifier::PRIMARY !== $result['relationship'] ) {
				$result['relationship'] = Classifier::SECONDARY;
			}
			$result['post_id']      = $post_id;
			$result['needs_review'] = false;
			$result['reasons']      = array_values( array_unique( array_merge( array_diff( (array) $result['reasons'], array( 'ambiguous_match' ) ), array( self::CHOSEN ) ) ) );

			$result_id = $this->results->add( 0, $result, $entry->id, (int) ( $rule_ids[ (string) $result['rule_key'] ] ?? 0 ), ResultRepository::APPROVED );
			if ( $result_id ) {
				$this->results->update(
					$result_id,
					array(
						'reviewed_by' => $user_id,
						'reviewed_at' => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				$result_ids[] = $result_id;
			}
		}
		if ( ! $result_ids ) {
			return Answer::error( Answer::INVALID, 'None of the chosen subjects is approved.' );
		}
		return $this->filing->file_chosen( $result_ids, $user_id ) + array( 'result_ids' => $result_ids );
	}

	/** Approved subjects and validated rules only, read once per request. */
	private function set(): RuleSet {
		return $this->set ??= $this->classification->rule_set( false );
	}
}
