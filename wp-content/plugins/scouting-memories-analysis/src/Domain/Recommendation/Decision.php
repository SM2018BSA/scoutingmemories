<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The states of a recommendation and which changes a person may make (shared contract 5.5:
 * "new", "approved", "rejected", "sent").
 *
 * One job: the rules of deciding. A person may approve, reject, or take a decision back
 * ("new" again). Once a recommendation has been sent on to another plugin it can no longer
 * be changed here, because the other plugin now holds what was sent.
 */
final class Decision {

	public const UNDECIDED = 'new';
	public const APPROVED  = 'approved';
	public const REJECTED  = 'rejected';
	/**
	 * The note kept beside a sent subject when nothing was added because the dictionary
	 * already holds its name in an entry with another key (contract 6.1).
	 */
	public const NOTE_HELD = 'held';

	public const SENT      = 'sent';

	/** What a person may choose. */
	public const CHOICES = array( self::APPROVED, self::REJECTED, self::UNDECIDED );

	public static function is_choice( string $decision ): bool {
		return in_array( $decision, self::CHOICES, true );
	}

	/**
	 * Why a recommendation in state $current may not be given the decision $next; '' when it may.
	 */
	public static function refusal( string $current, string $next ): string {
		if ( ! self::is_choice( $next ) ) {
			return 'A recommendation can be approved, rejected, or set back to not decided.';
		}
		if ( self::SENT === $current ) {
			return 'This has already been sent on, so it can no longer be changed here. Change it where it was sent.';
		}
		return '';
	}

	/** True when the contract's action "sm_analysis_recommendation_decided" is fired for this decision. */
	public static function is_announced( string $decision ): bool {
		return self::APPROVED === $decision || self::REJECTED === $decision;
	}

	/** @return array<string,string> State => the words a person reads. */
	public static function labels(): array {
		return array(
			self::UNDECIDED => 'Not decided',
			self::APPROVED  => 'Approved',
			self::REJECTED  => 'Rejected',
			self::SENT      => 'Sent on',
		);
	}

	/**
	 * What each kind of recommendation suggests, in the words a person reads.
	 *
	 * @return array<string,string>
	 */
	public static function kinds(): array {
		return array(
			'subject'             => 'Add it to the historical dictionary',
			'taxonomy_term'       => 'Add it to the historical dictionary, inside a wider subject',
			'classification_rule' => 'A draft rule that finds its memories',
			'discovery_card'      => 'A discovery card',
		);
	}

	/** The kinds whose approval is handed to the Taxonomy plugin at once. */
	public static function goes_to_taxonomy( string $type ): bool {
		return in_array( $type, array( 'subject', 'taxonomy_term', 'classification_rule' ), true );
	}
}
