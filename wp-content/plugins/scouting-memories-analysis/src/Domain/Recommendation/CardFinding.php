<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Why a card is recommended, in one line for the person who decides.
 *
 * One job: the counts behind a candidate as a sentence. It is shown in the Card Discovery
 * Laboratory only. It is never sent on: the card text a visitor reads is written by
 * ProposalFactory::NO_CARD_TEXT.
 */
final class CardFinding {

	/**
	 * @param int $named    Public memories that name it in the title or the Subject field.
	 * @param int $repeated Public memories that repeat it in their description or PDF text.
	 */
	public static function in_words( string $name, int $named, int $repeated ): string {
		return sprintf(
			'%1$s "%2$s" in the title or the Subject field. %3$s in their description or PDF text.',
			1 === $named ? '1 public memory names' : number_format( $named ) . ' public memories name',
			$name,
			1 === $repeated ? '1 more repeats it' : number_format( $repeated ) . ' more repeat it'
		);
	}
}
