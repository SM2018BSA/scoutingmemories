<?php
namespace ScoutingMemories\Analysis\Application\Recommendation;

use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Domain\Recommendation\LeftOutTerms;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryDrafts;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyProposals;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hands an approved recommendation to the plugin that owns what it proposes.
 *
 * One job: send each approved recommendation once, and remember that it was sent.
 *   a subject or a term   becomes a CANDIDATE entry in the Taxonomy plugin's dictionary;
 *   a rule                becomes a DRAFT rule there;
 *   a discovery card      becomes a DRAFT collection in the Discovery plugin.
 * Nothing sent is approved, verified, filed or published: people do that in those plugins.
 * This plugin itself writes only to its own tables; the other plugin writes its own data
 * through its own API and checks the person's rights itself.
 *
 * Order matters: a subject inside a wider subject needs the wider one in the dictionary
 * first, and a rule needs its subject there first. When something is missing the answer
 * says what to approve first, and the recommendation stays "approved".
 *
 * The dictionary's key wins: when the dictionary already holds a subject's name in an
 * entry with another key, nothing is added, the subject is remembered under that key, and
 * the rule and the narrower subjects that follow use it. The dictionary is asked for the
 * name before anything else is asked of the person, so nobody adds a wider subject only
 * to learn that the narrower one was there all along. Should the name be taken between
 * that look and the sending, the Taxonomy plugin says so itself (contract 6.1, "conflict"
 * with "entry_key") and the result is the same.
 *
 * A card's "description" is the card text a visitor reads on the card. It is written anew
 * from the card's name when the card is sent, so a card of an older scan never carries the
 * reason for the recommendation to the public.
 *
 * When the other plugin answers that what was sent is not valid ("invalid"), the person
 * did nothing wrong and can change nothing here: the answer then says what could not be
 * sent, that it is a fault to report, and what the other plugin said. When it answers
 * that this person may not do it ("not_allowed"), the answer adds what happens next.
 */
final class RecommendationSender {

	/** What a key of the dictionary looks like. */
	private const KEY = '/^[a-z0-9][a-z0-9-]*$/';

	public function __construct(
		private RecommendationRepository $recommendations,
		private DecisionStore $decisions,
		private TaxonomyVocabulary $vocabulary,
		private TaxonomyProposals $taxonomy,
		private DiscoveryDrafts $discovery,
		private DictionaryLookup $dictionary,
		private ProposalFactory $proposals
	) {}

	/**
	 * @param array<string,mixed> $recommendation A row from RecommendationRepository.
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,reference?:string,already_there?:bool,held_under?:string,edit_url?:string,skipped_terms?:array<int,array{taxonomy:string,slug:string}>}
	 */
	public function send( array $recommendation ): array {
		$status = (string) $recommendation['status'];
		if ( Decision::SENT === $status ) {
			return array(
				'ok'            => true,
				'errors'        => array(),
				'reference'     => (string) $recommendation['sent_ref'],
				'already_there' => true,
			);
		}
		if ( Decision::APPROVED !== $status ) {
			return Answer::refusal( 'conflict', 'Only an approved recommendation can be sent on. Approve it first.' );
		}
		switch ( (string) $recommendation['type'] ) {
			case 'subject':
			case 'taxonomy_term':
				return $this->send_entry( $recommendation );
			case 'classification_rule':
				return $this->send_rule( $recommendation );
			case 'discovery_card':
			case RecommendationRepository::HIERARCHY:
				return $this->send_card( $recommendation );
		}
		return Answer::refusal( 'invalid', 'This kind of recommendation cannot be sent on.' );
	}

	/**
	 * The key the dictionary knows a candidate's subject by: the one the Taxonomy plugin
	 * gave when the subject was sent, or the candidate's own key when it was not sent here.
	 */
	public function entry_key_of( string $subject_key ): string {
		foreach ( array( 'subject', 'taxonomy_term' ) as $type ) {
			$decision = $this->decisions->get( $type, $subject_key );
			if ( $decision && str_starts_with( $decision['sent_ref'], 'entry:' ) ) {
				return substr( $decision['sent_ref'], 6 );
			}
		}
		return $subject_key;
	}

	/** @param array<string,mixed> $recommendation */
	private function send_entry( array $recommendation ): array {
		$unavailable = $this->taxonomy->why_unavailable( 'propose_entry' );
		if ( $unavailable ) {
			return $unavailable;
		}
		$entry = $this->proposals->with_domain( (array) $recommendation['proposal'] );
		$key   = (string) ( $entry['entry_key'] ?? '' );
		if ( '' === $key ) {
			return Answer::refusal( 'invalid', 'This recommendation has no entry key, so it cannot be sent.' );
		}
		if ( $this->vocabulary->find_entry( $key ) ) {
			// It is in the dictionary already (sent before, or added there by hand): nothing to add.
			return $this->sent( $recommendation, 'entry:' . $key, array( 'already_there' => true ) );
		}
		// Does another entry hold this name already? Asked before the wider subject is asked
		// for: a subject that is in the dictionary needs nothing approved first.
		$names = array_merge( array( $entry['canonical_name'] ?? '' ), is_array( $entry['aliases'] ?? null ) ? $entry['aliases'] : array() );
		$held  = $this->dictionary->holder_of( $names );
		if ( 1 === preg_match( self::KEY, $held ) ) {
			return $this->held( $recommendation, $held );
		}

		$parent = (string) ( $entry['parent_entry_key'] ?? '' );
		if ( '' !== $parent ) {
			$parent_key = $this->entry_key_of( $parent );
			if ( ! $this->vocabulary->find_entry( $parent_key ) ) {
				return Answer::refusal( 'conflict', sprintf( 'The wider subject "%s" is not in the historical dictionary yet. Approve that one first, then send this one.', $parent ) );
			}
			$entry['parent_entry_key'] = $parent_key;
		}

		$answer = $this->taxonomy->propose_entry( $entry );
		if ( ! $answer['ok'] ) {
			// Contract 1.2.0: "conflict" with a key means the dictionary already holds this
			// name, in the entry with that key. Nothing was added; that entry is the one to
			// go on with. A "conflict" without a key (an older Taxonomy) stays a refusal.
			$held = is_string( $answer['entry_key'] ?? null ) ? trim( $answer['entry_key'] ) : '';
			if ( self::is_conflict( $answer ) && 1 === preg_match( self::KEY, $held ) ) {
				return $this->held( $recommendation, $held );
			}
			return self::not_taken( $answer, 'The historical dictionary', sprintf( 'the subject "%s"', (string) $recommendation['title'] ) );
		}
		return $this->sent( $recommendation, 'entry:' . (string) ( $answer['entry_key'] ?? $key ) );
	}

	/**
	 * The dictionary already holds this subject's name, in the entry with the key $held:
	 * nothing is added, and the subject is remembered under that key.
	 *
	 * @param array<string,mixed> $recommendation
	 */
	private function held( array $recommendation, string $held ): array {
		return $this->sent(
			$recommendation,
			'entry:' . $held,
			array(
				'already_there' => true,
				'held_under'    => $held,
			),
			Decision::NOTE_HELD
		);
	}

	/** @param array<string,mixed> $recommendation */
	private function send_rule( array $recommendation ): array {
		$unavailable = $this->taxonomy->why_unavailable( 'propose_rule' );
		if ( $unavailable ) {
			return $unavailable;
		}
		$rule      = (array) $recommendation['proposal'];
		$entry_key = $this->entry_key_of( (string) ( $rule['entry_key'] ?? '' ) );
		if ( '' === $entry_key || ! $this->vocabulary->find_entry( $entry_key ) ) {
			return Answer::refusal( 'conflict', sprintf( 'The subject "%s" is not in the historical dictionary yet. Approve the subject first, then send this rule.', (string) $recommendation['title'] ) );
		}
		// A rule's key begins with its subject's key: when the dictionary knows the subject
		// under another key than the one the rule was written for, the rule's key follows.
		$rule['rule_key']  = ProposalFactory::rule_key( $entry_key, (string) ( $rule['rule_key'] ?? '' ) );
		$rule['entry_key'] = $entry_key;

		$answer = $this->taxonomy->propose_rule( $rule );
		if ( ! $answer['ok'] ) {
			return self::not_taken( $answer, 'The historical dictionary', sprintf( 'the rule for "%s"', (string) $recommendation['title'] ) );
		}
		return $this->sent( $recommendation, 'rule:' . (string) ( $answer['rule_key'] ?? $rule['rule_key'] ?? '' ) );
	}

	/** @param array<string,mixed> $recommendation */
	private function send_card( array $recommendation ): array {
		$unavailable = $this->discovery->why_unavailable();
		if ( $unavailable ) {
			return $unavailable;
		}
		$card = $this->proposals->with_card_text( (array) $recommendation['proposal'] );

		// A card inside another recommended card goes inside that card's collection, once
		// that collection has been made.
		$parent_id = (int) ( $card['parent_recommendation_id'] ?? 0 );
		if ( $parent_id > 0 && 0 === (int) ( $card['parent_collection_id'] ?? 0 ) ) {
			$parent = $this->recommendations->get( $parent_id );
			if ( $parent && str_starts_with( (string) $parent['sent_ref'], 'collection:' ) ) {
				$card['parent_collection_id'] = (int) substr( (string) $parent['sent_ref'], 11 );
			}
		}

		$answer        = $this->discovery->create( $card );
		$collection_id = (int) ( $answer['collection_id'] ?? 0 );
		// Contract 6.2: the subjects of the card that do not exist on the site were left out
		// of the draft. The person is told, now and whenever the line is shown again.
		$left_out = LeftOutTerms::read( $answer['skipped_terms'] ?? array() );
		$more     = array(
			'edit_url'      => (string) ( $answer['edit_url'] ?? '' ),
			'skipped_terms' => $left_out,
		);
		if ( ! $answer['ok'] ) {
			// "conflict" with a number means a collection for this card is there already:
			// nothing new is made, and the card remembers the one that exists.
			if ( $collection_id > 0 && self::is_conflict( $answer ) ) {
				return $this->sent( $recommendation, 'collection:' . $collection_id, $more + array( 'already_there' => true ), LeftOutTerms::to_note( $left_out ) );
			}
			return self::not_taken( $answer, 'Scouting Memories Discovery', sprintf( 'the card "%s"', (string) $recommendation['title'] ) );
		}
		if ( $collection_id <= 0 ) {
			return Answer::refusal( 'invalid', 'Scouting Memories Discovery did not say which draft collection it made.' );
		}
		return $this->sent( $recommendation, 'collection:' . $collection_id, $more, LeftOutTerms::to_note( $left_out ) );
	}

	/** Added to the other plugin's "you may not": what happens to the line, and who can go on. */
	public const SOMEONE_ELSE = 'It stays approved here. A person who may do that can open this candidate and send it on from this line.';

	/**
	 * A refusal by the other plugin, in words for the person looking at a candidate.
	 *
	 * "invalid" (contract 5.7) means the other plugin would not take what this plugin
	 * wrote. Its own words name its own form ("Choose one of the listed domains."), which
	 * the person here cannot see or change, so the answer says what was not taken, that
	 * it is a fault to report, and then what the other plugin said (as it said it, with no
	 * quotation marks around it: its words may hold some of their own).
	 *
	 * "not_allowed" means the other plugin does not let this person do it. Its words say
	 * that ("You may not change classification rules."); what the page adds is that the
	 * approval stays and that somebody who may can send it on.
	 *
	 * Any other refusal (busy, another version) is passed on as it is.
	 *
	 * @param array{ok:bool,errors:array<int,array{code:string,message:string}>} $answer
	 * @param string                                                             $who  The other plugin, as the page names it.
	 * @param string                                                             $what What was sent: 'the subject "Guides"'.
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}
	 */
	private static function not_taken( array $answer, string $who, string $what ): array {
		$said = array();
		foreach ( $answer['errors'] as $error ) {
			if ( 'invalid' === $error['code'] ) {
				$said[] = $error['message'];
			}
		}
		if ( ! $said ) {
			foreach ( $answer['errors'] as $at => $error ) {
				if ( 'not_allowed' === $error['code'] ) {
					$answer['errors'][ $at ]['message'] = $error['message'] . ' ' . self::SOMEONE_ELSE;
				}
			}
			return $answer;
		}
		return Answer::refusal(
			'invalid',
			sprintf( '%s did not take %s as this plugin wrote it. That is a fault to report, not something you can put right on this page. Its answer was: %s', $who, $what, implode( ' ', $said ) )
		);
	}

	/**
	 * Whether a refusal says "this is there already" (code "conflict" of contract 5.7).
	 *
	 * @param array{ok:bool,errors:array<int,array{code:string,message:string}>} $answer
	 */
	private static function is_conflict( array $answer ): bool {
		foreach ( $answer['errors'] as $error ) {
			if ( 'conflict' === $error['code'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $recommendation
	 * @param array<string,mixed> $more
	 * @param string              $note What the other plugin said that the page must keep saying.
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,reference:string}
	 */
	private function sent( array $recommendation, string $reference, array $more = array(), string $note = '' ): array {
		$this->recommendations->mark_sent( (int) $recommendation['recommendation_id'], $reference, $note );
		$this->decisions->mark_sent( (string) $recommendation['type'], (string) $recommendation['subject_key'], $reference, $note );
		return array_merge(
			array(
				'ok'        => true,
				'errors'    => array(),
				'reference' => $reference,
			),
			$more
		);
	}
}
