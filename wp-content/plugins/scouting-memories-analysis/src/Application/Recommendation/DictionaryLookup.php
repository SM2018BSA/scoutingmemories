<?php
namespace ScoutingMemories\Analysis\Application\Recommendation;

use ScoutingMemories\Analysis\Domain\Recommendation\NameHolder;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Asks the historical dictionary whether it already holds a name.
 *
 * One job: read the dictionary's entries through the contract's "vocabulary" (the
 * candidates and the approved ones, a page at a time) and say which entry holds one of
 * the given names. It reads only; nothing is proposed. The contract does not say what
 * "search" matches, so every entry is read and compared here, by the rule of
 * Domain\Recommendation\NameHolder.
 */
final class DictionaryLookup {

	/** The dictionary is read in pages of this size, and no more than this many pages of each state. */
	private const PAGE  = 100;
	private const PAGES = 50;

	/** The states whose entries hold a name (a deprecated entry holds nothing). */
	private const STATES = array( 'approved', 'candidate' );

	public function __construct( private TaxonomyVocabulary $vocabulary ) {}

	/**
	 * The key of the entry that holds one of the names; '' when none does, or when the
	 * dictionary cannot be read.
	 *
	 * @param string[] $names
	 */
	public function holder_of( array $names ): string {
		foreach ( self::STATES as $state ) {
			for ( $page = 0; $page < self::PAGES; $page++ ) {
				$entries = $this->vocabulary->entries( $state, self::PAGE, $page * self::PAGE );
				if ( ! $entries ) {
					break;
				}
				$key = NameHolder::among( $names, $entries );
				if ( '' !== $key ) {
					return $key;
				}
				if ( count( $entries ) < self::PAGE ) {
					break;
				}
			}
		}
		return '';
	}
}
