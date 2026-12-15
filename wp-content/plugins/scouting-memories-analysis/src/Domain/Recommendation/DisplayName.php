<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds how the archive itself writes a phrase.
 *
 * One job: phrases are counted in lower case ("noac 2022", "order of the arrow"). To show
 * one to a person, look at titles and Subject values that hold it and take the spelling
 * used most ("NOAC 2022", "Order of the Arrow"). A long spelling all in capitals is turned
 * into ordinary capitals. When no text holds it, each word simply gets a capital.
 */
final class DisplayName {

	/**
	 * @param string   $phrase The counted phrase, lower case.
	 * @param string[] $texts  Titles and Subject values to look in.
	 */
	public static function from( string $phrase, array $texts ): string {
		$words = array_map( static fn( string $word ): string => preg_quote( $word, '/' ), explode( ' ', $phrase ) );
		// Between two words: spaces. After a word: perhaps the 's that counting cut off.
		$pattern = '/(?<![\p{L}\p{N}])' . implode( "(?:'s|\u{2019}s)?\\s+", $words ) . '(?![\p{L}\p{N}])/iu';

		$seen = array();
		foreach ( $texts as $text ) {
			if ( preg_match_all( $pattern, (string) $text, $found ) ) {
				foreach ( $found[0] as $spelling ) {
					$spelling          = (string) preg_replace( '/\s+/u', ' ', trim( $spelling ) );
					$seen[ $spelling ] = ( $seen[ $spelling ] ?? 0 ) + 1;
				}
			}
		}
		if ( ! $seen ) {
			return ProposalFactory::title_case( $phrase );
		}

		// Most used first; among equals, one that is not all capitals, then A to Z.
		$spellings = array_keys( $seen );
		usort(
			$spellings,
			static function ( $a, $b ) use ( $seen ): int {
				$a = (string) $a;
				$b = (string) $b;
				return array( $seen[ $b ], self::shouts( $a ) ? 1 : 0, $a ) <=> array( $seen[ $a ], self::shouts( $b ) ? 1 : 0, $b );
			}
		);
		$best = (string) $spellings[0];

		if ( self::shouts( $best ) && ( str_contains( $best, ' ' ) || mb_strlen( $best, 'UTF-8' ) > 5 ) ) {
			return ProposalFactory::title_case( mb_strtolower( $best, 'UTF-8' ) );
		}
		return $best;
	}

	/** True when a spelling has letters and all of them are capitals. */
	private static function shouts( string $spelling ): bool {
		return (bool) preg_match( '/\p{L}/u', $spelling ) && mb_strtoupper( $spelling, 'UTF-8' ) === $spelling && mb_strtolower( $spelling, 'UTF-8' ) !== $spelling;
	}
}
