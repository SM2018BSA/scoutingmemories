<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

use ScoutingMemories\Taxonomy\Domain\Document\FieldText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weighs a subject that is found only in a memory's text, not in its title or Subject field.
 *
 * One job: tell a document that is plainly about a subject from one that mentions it in
 * passing, by counting. It counts how many times the subject is found and on how many of the
 * memory's PDF pages, and adds to the score when the subject is found often for the length
 * of the document, and when it is found on many of its pages. A camp staff handbook names
 * the camp staff on most pages; a council history names it once.
 *
 * The numbers come from the plugin's configuration ("text_weight"):
 *   often_at       at least this many finds, and
 *   often_pages    at least one find for every so many PDF pages, earn often_bonus;
 *   spread_pages   finds on at least this many PDF pages, and
 *   spread_share   on at least one PDF page in so many, earn spread_bonus.
 */
final class TextWeight {

	public const FIELD = 'counts';

	/** @param array<string,int> $numbers */
	public function __construct( private array $numbers ) {}

	/**
	 * @param Hit[]       $hits   Every find of the subject, all in the text.
	 * @param FieldText[] $fields The memory's pieces of text.
	 * @return array{occurrences:int,pages:int,pages_read:int} How many times, on how many PDF
	 *         pages, out of how many PDF pages that hold words.
	 */
	public static function counts( array $hits, array $fields ): array {
		// Finds that share words (a short name inside a longer one) are one find.
		usort( $hits, static fn( Hit $a, Hit $b ): int => array( $a->field, $a->first_word, $b->last_word ) <=> array( $b->field, $b->first_word, $a->last_word ) );
		$occurrences = 0;
		$pages       = array();
		$field       = -1;
		$covered     = -1;
		foreach ( $hits as $hit ) {
			if ( $hit->field !== $field || $hit->first_word > $covered ) {
				++$occurrences;
				$covered = $hit->last_word;
			} else {
				$covered = max( $covered, $hit->last_word );
			}
			$field = $hit->field;
			if ( 'ocr' === $fields[ $hit->field ]->field ) {
				$pages[ $hit->field ] = true;
			}
		}
		$read = 0;
		foreach ( $fields as $piece ) {
			if ( 'ocr' === $piece->field && $piece->tokens()->count() ) {
				++$read;
			}
		}
		return array(
			'occurrences' => $occurrences,
			'pages'       => count( $pages ),
			'pages_read'  => $read,
		);
	}

	/**
	 * What the counts add to the score.
	 *
	 * @param array{occurrences:int,pages:int,pages_read:int} $counts
	 */
	public function bonus( array $counts ): int {
		$n     = $this->numbers;
		$bonus = 0;
		if ( $counts['occurrences'] >= $n['often_at'] && $counts['occurrences'] * $n['often_pages'] >= $counts['pages_read'] ) {
			$bonus += $n['often_bonus'];
		}
		if ( $counts['pages'] >= $n['spread_pages'] && $counts['pages'] * $n['spread_share'] >= $counts['pages_read'] ) {
			$bonus += $n['spread_bonus'];
		}
		return $bonus;
	}

	/**
	 * The counts as one piece of evidence a historian reads (contract 5.4: an entry of the
	 * plugin's own). It is no place in the text: it has no offset and marks no words.
	 *
	 * @param array{occurrences:int,pages:int,pages_read:int} $counts
	 * @return array<string,mixed>
	 */
	public static function evidence( array $counts ): array {
		return array(
			'field'       => self::FIELD,
			'page'        => null,
			'offset'      => 0,
			'length'      => 0,
			'matched'     => '',
			'snippet'     => self::sentence( $counts ),
			'role'        => self::FIELD,
			'kind'        => 'fact',
			'occurrences' => $counts['occurrences'],
			'pages'       => $counts['pages'],
			'pages_read'  => $counts['pages_read'],
		);
	}

	/** @param array{occurrences:int,pages:int,pages_read:int} $counts */
	public static function sentence( array $counts ): string {
		$times = 1 === $counts['occurrences'] ? 'Found once' : sprintf( 'Found %d times', $counts['occurrences'] );
		if ( ! $counts['pages_read'] ) {
			return $times . ' in the text, and not in the title or the Subject field.';
		}
		if ( ! $counts['pages'] ) {
			return $times . ' in the text, on none of the PDF pages, and not in the title or the Subject field.';
		}
		return sprintf(
			'%1$s in the text, on %2$d of %3$d PDF %4$s, and not in the title or the Subject field.',
			$times,
			$counts['pages'],
			$counts['pages_read'],
			1 === $counts['pages_read'] ? 'page' : 'pages'
		);
	}
}
