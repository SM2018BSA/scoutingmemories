<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Application\Recommendation\RecommendationSender;
use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Hierarchy\Verdict;
use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A historian's decisions about the lines of the recommended hierarchy.
 *
 * One job: Approve, Not now, and taking either back, for one line; and, for an approved
 * line that needs a subject, proposing that subject and its rule to the historical
 * dictionary. A decision is kept by the line's key, so it stays when a new scan works the
 * tree out again. Nothing outside this plugin's own tables is written here: the Taxonomy
 * plugin writes its own candidate entry and draft rule when it is asked to.
 */
final class HierarchyDecisions {

	public function __construct(
		private RunRepository $runs,
		private HierarchyStore $store,
		private RecommendationRepository $recommendations,
		private DecisionStore $decisions,
		private RecommendationSender $sender,
		private DiscoveryCollections $collections
	) {}

	/**
	 * @param string $decision "approved", "rejected" (shown as "Not now") or "new" (taken back).
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,line?:array<string,mixed>,proposal?:array<string,mixed>|null}
	 */
	public function decide( string $key, string $decision, int $user_id ): array {
		$line = $this->current( $key );
		if ( ! $line ) {
			return self::no_line();
		}
		$refusal = Decision::refusal( (string) $line['status'], $decision );
		if ( '' !== $refusal ) {
			return Answer::refusal( Decision::is_choice( $decision ) ? 'conflict' : 'invalid', $refusal );
		}
		// A line a historian wrote is held to the same rule as a line of the scan.
		if ( Decision::APPROVED === $decision && Verdict::RECOMMENDED !== ( $line['details']['verdict'] ?? '' ) ) {
			return Answer::refusal( 'conflict', 'Only a recommended line can be approved. This one is listed with what it lacks.' );
		}
		if ( $decision !== $line['status'] ) {
			$this->recommendations->decide( (int) $line['recommendation_id'], $decision, $user_id );
			if ( Decision::UNDECIDED === $decision ) {
				$this->decisions->clear( HierarchyStore::TYPE, (string) $line['subject_key'] );
			} else {
				$this->decisions->set( HierarchyStore::TYPE, (string) $line['subject_key'], (string) $line['title'], $decision, $user_id );
			}
		}
		// As with a single candidate: approving hands the subject it needs to the dictionary at once.
		$proposal = null;
		if ( Decision::APPROVED === $decision && 'subject' === ( $line['details']['needs']['kind'] ?? '' ) ) {
			$proposal = $this->propose( $key, $user_id );
		}
		return Answer::ok(
			array(
				'line'     => (array) $this->current( $key ),
				'proposal' => $proposal,
			)
		);
	}

	/**
	 * A line whose collection was made from here and removed since (it is in the bin or
	 * deleted) is set back to "Approved", so that "Create the draft collections" makes its
	 * collection anew. Refused while the collection is there, as a draft or published.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,line?:array<string,mixed>}
	 */
	public function make_again( string $key, int $user_id ): array {
		$line = $this->current( $key );
		if ( ! $line ) {
			return self::no_line();
		}
		$sent = (string) $line['sent_ref'];
		$id   = str_starts_with( $sent, 'collection:' ) ? (int) substr( $sent, 11 ) : 0;
		if ( Decision::SENT !== $line['status'] || 0 === $id ) {
			return Answer::refusal( 'conflict', 'No collection was made for this line from here, so there is nothing to make again.' );
		}
		$state = $this->collections->state_of( $id );
		if ( CollectionState::GONE !== $state ) {
			return Answer::refusal( 'conflict', CollectionState::sentence( $state, $id ) . ' It is not made a second time.' );
		}
		$this->recommendations->decide( (int) $line['recommendation_id'], Decision::APPROVED, $user_id );
		$this->decisions->set( HierarchyStore::TYPE, (string) $line['subject_key'], (string) $line['title'], Decision::APPROVED, $user_id );
		return Answer::ok( array( 'line' => (array) $this->current( $key ) ) );
	}

	/**
	 * Proposes the subject an approved line needs, and the rule that finds its memories, to
	 * the historical dictionary: a CANDIDATE entry and a DRAFT rule. People approve them there.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,line?:array<string,mixed>,entry?:array<string,mixed>,rule?:array<string,mixed>}
	 */
	public function propose( string $key, int $user_id ): array {
		$line = $this->current( $key );
		if ( ! $line ) {
			return self::no_line();
		}
		$needs = (array) ( $line['details']['needs'] ?? array() );
		if ( 'subject' !== ( $needs['kind'] ?? '' ) || empty( $needs['entry'] ) || empty( $needs['rule'] ) ) {
			return Answer::refusal( 'conflict', 'This line needs no subject: the memories already carry the terms it lists.' );
		}
		if ( ! in_array( $line['status'], array( Decision::APPROVED, Decision::SENT ), true ) ) {
			return Answer::refusal( 'conflict', 'Approve the line first. Then its subject and its rule can be proposed.' );
		}
		$entry_key = (string) $needs['entry_key'];
		$title     = (string) $line['title'];
		$entry     = $this->hand_on( 'subject', $entry_key, $title, (array) $needs['entry'], $user_id );
		if ( ! $entry['ok'] ) {
			return $entry;
		}
		$rule = $this->hand_on( 'classification_rule', $entry_key, $title, (array) $needs['rule'], $user_id );
		return array(
			'ok'     => $rule['ok'],
			'errors' => $rule['errors'],
			'line'   => (array) $this->current( $key ),
			'entry'  => $entry,
			'rule'   => $rule,
		);
	}

	/**
	 * Sends one proposal the way a single candidate's is sent, and remembers it under the
	 * same type and key, so the tab of single candidates knows the subject was sent too.
	 *
	 * @param array<string,mixed> $proposal
	 * @return array<string,mixed>
	 */
	private function hand_on( string $type, string $entry_key, string $title, array $proposal, int $user_id ): array {
		$kept = $this->decisions->get( $type, $entry_key );
		if ( ! $kept || Decision::REJECTED === $kept['status'] ) {
			$this->decisions->set( $type, $entry_key, $title, Decision::APPROVED, $user_id );
			$kept = $this->decisions->get( $type, $entry_key );
		}
		return $this->sender->send(
			array(
				'recommendation_id' => 0,
				'type'              => $type,
				'subject_key'       => $entry_key,
				'title'             => $title,
				'status'            => (string) ( $kept['status'] ?? Decision::APPROVED ),
				'sent_ref'          => (string) ( $kept['sent_ref'] ?? '' ),
				'proposal'          => $proposal,
			)
		);
	}

	/** @return array<string,mixed>|null The line of the newest finished scan. */
	private function current( string $key ): ?array {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run || HierarchyBuilder::ACCOUNT === $key ) {
			return null;
		}
		return $this->store->line( (int) $run['id'], $key );
	}

	/** @return array{ok:bool,errors:array<int,array{code:string,message:string}>} */
	public static function no_line(): array {
		return Answer::refusal( 'not_found', 'The newest finished scan has no such line. Load the page again: a new scan may have finished.' );
	}
}
