<?php
namespace ScoutingMemories\Taxonomy\Domain\Rule;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The two rules most subjects start with, written from an entry's names.
 *
 * One job: write them, as drafts in the contract's shape (5.3). The first finds a memory
 * that names the subject by any of its names. The second finds the same names with one wrong
 * letter, as a PDF is often read; what it finds always goes to a historian. They are ordinary
 * rules: a person can change, validate or retire them like any other.
 */
final class UsualRules {

	public const NAMES         = 'names';
	public const NEAR_SPELLING = 'near-spelling';

	/** A one-word name shorter than this is not looked for with a wrong letter: "troop" would also find "troops", "trooper" and "tromp". */
	private const LONG_WORD = 8;

	/**
	 * @return array<int,array<string,mixed>> One or two rules. The near-spelling rule is left
	 *         out when none of the entry's names is long enough for it to be safe.
	 */
	public static function for_entry( Entry $entry ): array {
		$rules = array(
			array(
				'rule_key'   => $entry->entry_key . '/' . self::NAMES,
				'entry_key'  => $entry->entry_key,
				'conditions' => array(
					'any' => array(
						array(
							'type'  => 'alias_of_entry',
							'field' => 'any',
							'value' => array(),
						),
					),
				),
				'review'     => 'always',
			),
		);

		$names = array_values( array_filter( array_merge( array( $entry->canonical_name ), $entry->aliases ), array( self::class, 'safe_with_a_wrong_letter' ) ) );
		if ( $names ) {
			$rules[] = array(
				'rule_key'   => $entry->entry_key . '/' . self::NEAR_SPELLING,
				'entry_key'  => $entry->entry_key,
				'conditions' => array(
					'any' => array(
						array(
							'type'      => 'fuzzy',
							'field'     => 'any',
							'value'     => $names,
							'max_edits' => 1,
						),
					),
				),
				// Weaker than the name spelled right, so it starts lower.
				'scoring'    => array( 'base' => 30 ),
				'review'     => 'always',
			);
		}
		return $rules;
	}

	/** A name of two words or more, or one long word: one wrong letter in it is still unlikely to be another word. */
	public static function safe_with_a_wrong_letter( string $name ): bool {
		$words = Tokenizer::words( $name );
		return count( $words ) > 1 || ( 1 === count( $words ) && strlen( $words[0] ) >= self::LONG_WORD );
	}
}
