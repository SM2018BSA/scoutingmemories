<?php
namespace ScoutingMemories\Analysis\Application\Recommendation;

use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One decision for everything a person ticked in the Card Discovery Laboratory.
 *
 * One job: take the ticked candidates (25 at most) and do the same thing to each of them:
 * approve, reject or take back everything suggested for it, or set it aside as an everyday
 * word; or put the ticked everyday words back. It decides nothing itself. Every single step
 * goes through DecisionService, so the rules are those of the single buttons: what was sent
 * on stays as it is, a subject goes before its rule, a wider subject before a narrower one.
 * It stops after 20 seconds and says which candidates it did not reach, so a press of the
 * button never runs longer than one step of a scan.
 *
 * Every method answers in the shape of the shared contract, section 5.7.
 */
final class TickedDecisions {

	/** The most candidates, or words, one press of a button takes. */
	public const MOST = 25;

	/** The most seconds one press of a button works. */
	public const SECONDS = 20.0;

	public const APPROVE   = 'approve';
	public const REJECT    = 'reject';
	public const TAKE_BACK = 'take_back';
	public const SET_ASIDE = 'set_aside';

	public const ACTIONS = array( self::APPROVE, self::REJECT, self::TAKE_BACK, self::SET_ASIDE );

	/** The order in which the suggestions of one candidate are approved. */
	private const ORDER = array(
		'subject'             => 0,
		'taxonomy_term'       => 0,
		'classification_rule' => 1,
		'discovery_card'      => 2,
	);

	public function __construct(
		private RunRepository $runs,
		private RecommendationRepository $recommendations,
		private DecisionService $decisions
	) {}

	/**
	 * @param int[]  $recommendation_ids One recommendation of each ticked candidate.
	 * @param string $action             One of ACTIONS.
	 * @return array<string,mixed> ok, errors, and: candidates (how many were worked on),
	 *                             changed (suggestions, or for "set_aside" candidates, that changed),
	 *                             left (suggestions left as they were), sent, waiting, reasons
	 *                             (why some wait, five at most), not_reached (the numbers it had no time for).
	 */
	public function apply( array $recommendation_ids, string $action, int $user_id ): array {
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			return Answer::refusal( 'invalid', 'The ticked candidates can be approved, rejected, taken back or set aside as everyday words.' );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $recommendation_ids ), static fn( int $id ): bool => $id > 0 ) ) );
		if ( ! $ids ) {
			return Answer::refusal( 'invalid', 'Tick at least one candidate first.' );
		}
		if ( count( $ids ) > self::MOST ) {
			return Answer::refusal( 'invalid', sprintf( 'At most %1$d candidates at a time. %2$d were ticked.', self::MOST, count( $ids ) ) );
		}
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return Answer::refusal( 'not_found', 'No scan has finished yet, so there are no candidates.' );
		}
		$run_id = (int) $run['id'];

		// The ticked candidates, a wider subject before the subjects inside it.
		$ticked = array();
		foreach ( $ids as $id ) {
			$one = $this->recommendations->find( $run_id, $id );
			if ( $one ) {
				$ticked[ (string) $one['subject_key'] ] = $one;
			}
		}
		if ( ! $ticked ) {
			return Answer::refusal( 'not_found', 'The newest finished scan has none of the ticked candidates. Load the page again: a new scan may have finished.' );
		}
		uasort(
			$ticked,
			static fn( array $a, array $b ): int => ( '' === (string) ( $a['details']['parent_phrase'] ?? '' ) ? 0 : 1 ) <=> ( '' === (string) ( $b['details']['parent_phrase'] ?? '' ) ? 0 : 1 )
		);
		$suggested = $this->recommendations->of_candidates( $run_id, array_map( 'strval', array_keys( $ticked ) ) );

		$started = microtime( true );
		$out     = array(
			'candidates'  => 0,
			'changed'     => 0,
			'left'        => 0,
			'sent'        => 0,
			'waiting'     => 0,
			'reasons'     => array(),
			'not_reached' => array(),
		);
		foreach ( $ticked as $key => $one ) {
			if ( microtime( true ) - $started > self::SECONDS ) {
				$out['not_reached'][] = (int) $one['recommendation_id'];
				continue;
			}
			++$out['candidates'];
			if ( self::SET_ASIDE === $action ) {
				$out['changed'] += $this->decisions->set_aside( (int) $one['recommendation_id'], $user_id )['ok'] ? 1 : 0;
				continue;
			}
			$lines = (array) ( $suggested[ $key ] ?? array() );
			usort( $lines, static fn( array $a, array $b ): int => ( self::ORDER[ (string) $a['type'] ] ?? 9 ) <=> ( self::ORDER[ (string) $b['type'] ] ?? 9 ) );
			foreach ( $lines as $line ) {
				$this->one( $line, $action, $user_id, $out );
			}
		}
		return Answer::ok( $out );
	}

	/**
	 * Puts the ticked everyday words back.
	 *
	 * @param string[] $phrases
	 * @return array<string,mixed> ok, errors, and changed (how many were put back).
	 */
	public function put_back( array $phrases ): array {
		$phrases = array_values( array_unique( array_filter( array_map( 'strval', $phrases ), static fn( string $phrase ): bool => '' !== $phrase ) ) );
		if ( ! $phrases ) {
			return Answer::refusal( 'invalid', 'Tick at least one word first.' );
		}
		if ( count( $phrases ) > self::MOST ) {
			return Answer::refusal( 'invalid', sprintf( 'At most %1$d words at a time. %2$d were ticked.', self::MOST, count( $phrases ) ) );
		}
		$changed = 0;
		foreach ( $phrases as $phrase ) {
			$changed += $this->decisions->put_back( $phrase )['ok'] ? 1 : 0;
		}
		return Answer::ok( array( 'changed' => $changed ) );
	}

	/**
	 * One suggestion of one ticked candidate.
	 *
	 * @param array<string,mixed> $line   The stored recommendation.
	 * @param array<string,mixed> $out    The counts so far.
	 */
	private function one( array $line, string $action, int $user_id, array &$out ): void {
		$status = (string) $line['status'];
		$wanted = array(
			self::APPROVE   => Decision::APPROVED,
			self::REJECT    => Decision::REJECTED,
			self::TAKE_BACK => Decision::UNDECIDED,
		)[ $action ];

		// Approve and reject touch only what is not decided yet; take back only what was decided and not sent.
		$touch = self::TAKE_BACK === $action
			? in_array( $status, array( Decision::APPROVED, Decision::REJECTED ), true )
			: Decision::UNDECIDED === $status;
		if ( ! $touch ) {
			$out['left'] += Decision::UNDECIDED === $status ? 0 : 1;
			return;
		}

		$answer = $this->decisions->decide( (int) $line['recommendation_id'], $wanted, $user_id );
		if ( ! $answer['ok'] ) {
			++$out['left'];
			return;
		}
		++$out['changed'];
		$sending = $answer['sending'] ?? null;
		if ( ! is_array( $sending ) ) {
			return;
		}
		if ( ! empty( $sending['ok'] ) ) {
			++$out['sent'];
			return;
		}
		++$out['waiting'];
		if ( count( $out['reasons'] ) < 5 ) {
			$out['reasons'][] = array(
				'title'   => (string) $line['title'],
				'message' => (string) ( $sending['errors'][0]['message'] ?? 'It could not be sent on.' ),
			);
		}
	}
}
