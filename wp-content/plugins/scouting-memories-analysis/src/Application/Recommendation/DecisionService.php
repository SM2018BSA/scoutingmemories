<?php
namespace ScoutingMemories\Analysis\Application\Recommendation;

use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\EverydayWordStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A person decides a recommendation in the Card Discovery Laboratory.
 *
 * One job: approve, reject or take back a decision; set a word aside as an everyday word or
 * put it back. A decision is written on the recommendation of the newest finished scan and
 * remembered apart from the scans. Approving a subject, a term or a rule hands it to the
 * Taxonomy plugin at once (as a candidate entry or a draft rule); when that cannot be done
 * the recommendation simply stays "approved" and the answer says why. Approving a card
 * only marks it: its draft collection is made when the person asks for it.
 *
 * Every method answers in the shape of the shared contract, section 5.7.
 */
final class DecisionService {

	public function __construct(
		private RunRepository $runs,
		private RecommendationRepository $recommendations,
		private DecisionStore $decisions,
		private EverydayWordStore $everyday,
		private RecommendationSender $sender
	) {}

	/**
	 * @param string $decision "approved", "rejected" or "new" (take the decision back).
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,recommendation?:array<string,mixed>,sending?:array<string,mixed>|null}
	 */
	public function decide( int $recommendation_id, string $decision, int $user_id ): array {
		$found = $this->current( $recommendation_id );
		if ( ! $found['ok'] ) {
			return $found;
		}
		$recommendation = $found['recommendation'];
		$refusal        = Decision::refusal( (string) $recommendation['status'], $decision );
		if ( '' !== $refusal ) {
			return Answer::refusal( Decision::is_choice( $decision ) ? 'conflict' : 'invalid', $refusal );
		}

		$type    = (string) $recommendation['type'];
		$key     = (string) $recommendation['subject_key'];
		$changed = $decision !== $recommendation['status'];
		if ( $changed ) {
			$this->recommendations->decide( $recommendation_id, $decision, $user_id );
			if ( Decision::UNDECIDED === $decision ) {
				$this->decisions->clear( $type, $key );
			} else {
				$this->decisions->set( $type, $key, (string) $recommendation['title'], $decision, $user_id );
			}
		}

		$sending = null;
		if ( Decision::APPROVED === $decision && Decision::goes_to_taxonomy( $type ) ) {
			$sending = $this->sender->send( (array) $this->recommendations->get( $recommendation_id ) );
		}

		$recommendation = (array) $this->recommendations->get( $recommendation_id );
		if ( $changed && Decision::is_announced( $decision ) ) {
			/**
			 * Shared contract, section 7: a recommendation was approved or rejected.
			 *
			 * @param array  $recommendation Contract 5.5.
			 * @param string $decision       "approved" or "rejected".
			 */
			do_action( 'sm_analysis_recommendation_decided', RecommendationRepository::to_contract( $recommendation ), $decision );
		}

		return array(
			'ok'             => true,
			'errors'         => array(),
			'recommendation' => $recommendation,
			'sending'        => $sending,
		);
	}

	/**
	 * Sends an approved recommendation on: again after something was in the way, or, for a
	 * card, when the person asks for its draft collection.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,recommendation?:array<string,mixed>,sending?:array<string,mixed>}
	 */
	public function send( int $recommendation_id ): array {
		$found = $this->current( $recommendation_id );
		if ( ! $found['ok'] ) {
			return $found;
		}
		$sending = $this->sender->send( $found['recommendation'] );
		return array(
			'ok'             => $sending['ok'],
			'errors'         => $sending['errors'],
			'recommendation' => (array) $this->recommendations->get( $recommendation_id ),
			'sending'        => $sending,
		);
	}

	/**
	 * Sets the candidate of a recommendation aside as "an everyday word, not a subject".
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,phrase?:string}
	 */
	public function set_aside( int $recommendation_id, int $user_id ): array {
		$found = $this->current( $recommendation_id );
		if ( ! $found['ok'] ) {
			return $found;
		}
		$recommendation = $found['recommendation'];
		$phrase         = (string) ( $recommendation['details']['phrase'] ?? '' );
		if ( '' === $phrase ) {
			return Answer::refusal( 'invalid', 'This candidate has no phrase to set aside.' );
		}
		$this->everyday->add( $phrase, (string) $recommendation['subject_key'], (string) $recommendation['title'], $user_id );
		return array(
			'ok'     => true,
			'errors' => array(),
			'phrase' => $phrase,
		);
	}

	/** @return array{ok:bool,errors:array<int,array{code:string,message:string}>} */
	public function put_back( string $phrase ): array {
		if ( ! $this->everyday->remove( $phrase ) ) {
			return Answer::refusal( 'not_found', 'That word is not on the list of everyday words.' );
		}
		return array(
			'ok'     => true,
			'errors' => array(),
		);
	}

	/**
	 * A recommendation of the newest finished scan; older scans can no longer be decided.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,recommendation?:array<string,mixed>}
	 */
	private function current( int $recommendation_id ): array {
		$run            = $this->runs->latest_with_status( RunRepository::COMPLETED );
		$recommendation = $run ? $this->recommendations->find( (int) $run['id'], $recommendation_id ) : null;
		if ( ! $recommendation ) {
			return Answer::refusal( 'not_found', 'The newest finished scan has no such recommendation. Load the page again: a new scan may have finished.' );
		}
		return array(
			'ok'             => true,
			'errors'         => array(),
			'recommendation' => $recommendation,
		);
	}
}
