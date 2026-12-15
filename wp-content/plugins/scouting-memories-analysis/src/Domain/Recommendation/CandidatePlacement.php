<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says where a candidate card belongs (shared contract, section 5.6 "placement").
 *
 * One job: the rule, first that fits wins:
 *
 *   index_entry          it is a lodge, camp, council or state the index already lists
 *   filter               it is one of the archival categories (a kind of memory, not a subject)
 *   duplicate_candidate  an existing term or collection already holds almost the same memories
 *   nested               it sits inside a wider candidate ("national jamboree" inside "jamboree")
 *   future               too few public memories name it yet: it needs more content
 *   related              most memories that name it also name a stronger candidate that does not contain it
 *   primary              many memories and a good score: a main card
 *   secondary            everything else
 */
final class CandidatePlacement {

	public const PLACEMENTS = array( 'primary', 'secondary', 'nested', 'index_entry', 'filter', 'related', 'future', 'duplicate_candidate' );

	/**
	 * @param array{in_index:bool,is_category:bool,is_duplicate:bool,has_parent:bool,is_related:bool,primary:int,score:int} $facts
	 * @param array{card_minimum:int,primary_card_minimum:int}                                                             $limits
	 */
	public static function decide( array $facts, array $limits ): string {
		if ( ! empty( $facts['in_index'] ) ) {
			return 'index_entry';
		}
		if ( ! empty( $facts['is_category'] ) ) {
			return 'filter';
		}
		if ( ! empty( $facts['is_duplicate'] ) ) {
			return 'duplicate_candidate';
		}
		if ( ! empty( $facts['has_parent'] ) ) {
			return 'nested';
		}
		if ( (int) $facts['primary'] < (int) $limits['card_minimum'] ) {
			return 'future';
		}
		if ( ! empty( $facts['is_related'] ) ) {
			return 'related';
		}
		if ( (int) $facts['primary'] >= (int) $limits['primary_card_minimum'] && (int) $facts['score'] >= 60 ) {
			return 'primary';
		}
		return 'secondary';
	}

	/** @return array<string,string> Placement => the words a person reads. */
	public static function labels(): array {
		return array(
			'primary'             => 'A main card',
			'secondary'           => 'A smaller card',
			'nested'              => 'Inside another card',
			'index_entry'         => 'Already in the lodge, camp and council index',
			'filter'              => 'A kind of memory, not a subject',
			'related'             => 'Belongs with another card',
			'future'              => 'Needs more content first',
			'duplicate_candidate' => 'Much the same as something that exists',
		);
	}

	public static function label( string $placement ): string {
		return self::labels()[ $placement ] ?? $placement;
	}
}
