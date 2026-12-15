<?php
namespace ScoutingMemories\Analysis\Domain\Recommendation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes what a recommendation proposes, in the shapes of the shared contract.
 *
 * One job: a dictionary entry (section 5.2), a classification rule (5.3) or a collection
 * recommendation (5.6) for a candidate subject. Everything proposed is a start for a
 * historian: the entry is a "candidate" and "unverified", the rule is a "draft" that never
 * files by itself, and the collection is only a recommendation. Nothing here saves anything.
 */
final class ProposalFactory {

	public const ENTRY_SCHEMA      = 'sm-hds/dictionary-entry/1';
	public const RULE_SCHEMA       = 'sm-hds/rule/1';
	public const COLLECTION_SCHEMA = 'sm-hds/collection-recommendation/1';
	public const TAXONOMY          = 'sm_subject';

	/** How many words apart a phrase and the word it must stand with may be. */
	private const NEAR = 6;

	/**
	 * @param array<string,string> $domain_hints   Words in a phrase => dictionary domain.
	 * @param string               $general_domain The domain of a subject that fits no hint.
	 */
	public function __construct( private array $domain_hints, private string $general_domain ) {}

	/** The fixed key of a subject: lower-case letters, digits and hyphens ("national-jamboree"). */
	public static function entry_key( string $phrase ): string {
		$key = strtolower( (string) preg_replace( '/[^a-z0-9]+/i', '-', $phrase ) );
		return trim( $key, '-' );
	}

	/**
	 * @param string[] $aliases          Other spellings found in the archive.
	 * @param string[] $supporting_terms Phrases often found with it.
	 * @param string   $source           Where the facts come from, in words.
	 * @param string   $entry_key        The key of the approved subject that already covers the
	 *                                   phrase (contract 5.6); '' when none does, and the key is
	 *                                   made from the phrase.
	 * @return array<string,mixed> Contract 5.2.
	 */
	public function dictionary_entry( string $phrase, string $name, string $parent_key, array $aliases, array $supporting_terms, string $source, string $entry_key = '' ): array {
		$year = self::year_in( $phrase );
		return array(
			'schema'              => self::ENTRY_SCHEMA,
			'entry_key'           => '' !== $entry_key ? $entry_key : self::entry_key( $phrase ),
			'domain'              => $this->domain_of( $phrase ),
			'canonical_name'      => $name,
			'parent_entry_key'    => $parent_key,
			'aliases'             => array_values( $aliases ),
			'ocr_variants'        => array(),
			'supporting_terms'    => array_values( $supporting_terms ),
			'exclusion_terms'     => array(),
			'date_start'          => $year,
			'date_end'            => $year,
			'places'              => array(),
			'source_refs'         => array( $source ),
			'verification_status' => 'unverified',
			'status'              => 'candidate',
			'taxonomy'            => self::TAXONOMY,
			'term_slug'           => '',
		);
	}

	/**
	 * A draft rule: the phrase anywhere is a start; in the title or the Subject field makes
	 * the memory "primary"; a mention only in the text stays below "secondary" unless
	 * supporting words are there too. Every result goes to review.
	 *
	 * @param string[] $phrases   The phrase and its other spellings.
	 * @param string   $entry_key The key of the approved subject that already covers the phrase;
	 *                            '' when none does.
	 * @param string[] $with      Words of which one must stand near a phrase; none for no such demand.
	 * @param string[] $patterns  Regular expressions for names written with a number.
	 * @return array<string,mixed> Contract 5.3.
	 */
	public function rule( string $phrase, array $phrases, string $entry_key = '', array $with = array(), array $patterns = array() ): array {
		$any = array(
			array(
				'type'  => $with ? 'near' : 'phrase',
				'field' => 'any',
				'value' => array_values( $phrases ),
			) + ( $with ? array(
				'with'     => array_values( $with ),
				'distance' => self::NEAR,
			) : array() ),
		);
		if ( $patterns ) {
			$any[] = array(
				'type'  => 'regex',
				'field' => 'any',
				'value' => array_values( $patterns ),
			);
		}
		$entry_key = '' !== $entry_key ? $entry_key : self::entry_key( $phrase );
		return array(
			'schema'     => self::RULE_SCHEMA,
			'rule_key'   => self::rule_key( $entry_key ),
			'entry_key'  => $entry_key,
			'version'    => 1,
			'status'     => 'draft',
			'auto_apply' => false,
			'conditions' => array(
				'all'  => array(),
				'any'  => $any,
				'none' => array(),
			),
			'scoring'    => array(
				'base'             => 30,
				'title_bonus'      => 45,
				'subject_bonus'    => 45,
				'proximity_bonus'  => 0,
				'supporting_bonus' => 15,
				'primary_at'       => 75,
				'secondary_at'     => 45,
			),
			'review'     => 'always',
		);
	}

	/**
	 * The key of the rule this plugin proposes for a subject. A rule's key begins with its
	 * subject's key and a slash.
	 */
	public static function rule_key( string $entry_key, string $proposed = '' ): string {
		$at = strpos( $proposed, '/' );
		return $entry_key . ( false === $at ? '/title-or-subject' : substr( $proposed, $at ) );
	}

	/**
	 * The "description" is the card text a visitor reads. None is sent (see NO_CARD_TEXT), never the reason
	 * for the recommendation.
	 *
	 * @param bool   $lists_subjects True when its page lists the subjects inside it first: narrower
	 *                               candidates sit inside it, or the approved subject that covers
	 *                               it has approved subjects under it.
	 * @param string $subject_slug   The slug of the approved subject that already covers the
	 *                               phrase; '' when none does, and the slug is made from the phrase.
	 * @return array<string,mixed> Contract 5.6.
	 */
	public function collection( string $phrase, string $name, string $placement, bool $lists_subjects, int $expected_public_count, string $subject_slug = '' ): array {
		return array(
			'schema'                => self::COLLECTION_SCHEMA,
			'title'                 => $name,
			'description'           => self::NO_CARD_TEXT,
			'placement'             => $placement,
			'parent_collection_id'  => 0,
			// Filled in by the builder when the card belongs inside another recommended card.
			'parent_recommendation_id' => 0,
			'collection_type'       => $lists_subjects ? 'taxonomy_term_directory' : 'taxonomy_collection',
			'source'                => array(
				'terms'       => array(
					array(
						'taxonomy' => self::TAXONOMY,
						'slug'     => '' !== $subject_slug ? $subject_slug : self::entry_key( $phrase ),
					),
				),
				'match'       => 'any',
				'entity_type' => '',
			),
			'show_categories'       => true,
			'expected_public_count' => $expected_public_count,
		);
	}

	/**
	 * A first guess at the domain: the first hint that fits, and the general domain when
	 * none does. Never '': the dictionary refuses an entry with no domain. A historian
	 * chooses a better one there.
	 */
	public function domain_of( string $phrase ): string {
		foreach ( $this->domain_hints as $words => $domain ) {
			if ( false !== strpos( ' ' . $phrase . ' ', ' ' . $words ) ) {
				return (string) $domain;
			}
		}
		return $this->general_domain;
	}

	/**
	 * A dictionary entry as it is sent: one that names no domain (written by a scan that
	 * ran before every entry named one) names the general domain.
	 *
	 * @param array<string,mixed> $entry
	 * @return array<string,mixed>
	 */
	public function with_domain( array $entry ): array {
		if ( '' === trim( (string) ( $entry['domain'] ?? '' ) ) ) {
			$entry['domain'] = $this->general_domain;
		}
		return $entry;
	}

	/**
	 * The card text sent with a recommendation (contract 5.6, "description"): none. The
	 * sentence a visitor reads on a card is a historian's to write, in the draft collection.
	 * This plugin makes no sentence up, and never sends the reason for the recommendation.
	 */
	public const NO_CARD_TEXT = '';

	/**
	 * A collection recommendation as it is sent: with no card text, whatever the scan that
	 * wrote it kept as its description (an older scan kept the finding, or a made-up sentence).
	 *
	 * @param array<string,mixed> $card
	 * @return array<string,mixed>
	 */
	public function with_card_text( array $card ): array {
		$card['description'] = self::NO_CARD_TEXT;
		return $card;
	}

	/** The one year a phrase names ("1937 national jamboree" gives "1937"), or ''. */
	public static function year_in( string $phrase ): string {
		preg_match_all( '/\b(1[89]\d\d|20\d\d)\b/', $phrase, $found );
		return 1 === count( $found[1] ) ? (string) $found[1][0] : '';
	}

	/**
	 * A name to show for a phrase when no spelling was found in the archive: each word with
	 * a capital, small words in the middle left small.
	 */
	public static function title_case( string $phrase ): string {
		$small = array( 'a', 'an', 'and', 'at', 'for', 'in', 'of', 'on', 'the', 'to' );
		$words = explode( ' ', $phrase );
		foreach ( $words as $position => $word ) {
			if ( $position > 0 && in_array( $word, $small, true ) ) {
				continue;
			}
			$words[ $position ] = mb_convert_case( $word, MB_CASE_TITLE, 'UTF-8' );
		}
		return implode( ' ', $words );
	}
}
