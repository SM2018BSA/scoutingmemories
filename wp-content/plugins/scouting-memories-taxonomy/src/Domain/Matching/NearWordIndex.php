<?php
namespace ScoutingMemories\Taxonomy\Domain\Matching;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Says, for any word of a text, which of the looked-for words it is within one wrong letter of.
 *
 * One job: make looking for many near-spellings cost one look per word of the text, however
 * many words are looked for. Each looked-for word is kept with every spelling that has one
 * letter left out; a word of the text is near it exactly when the two share one of those
 * spellings and FuzzyPhraseMatcher agrees. So a run with three hundred near-spelling rules
 * reads a long PDF about as fast as a run with three.
 */
final class NearWordIndex {

	private const REMEMBERED = 100000;

	/** @var array<string,string[]> A spelling with at most one letter left out => the looked-for words it comes from. */
	private array $spellings = array();

	/** @var array<string,string[]> A word of some text => the looked-for words near it (mostly none). */
	private array $known = array();

	private int $longest = 0;

	/** Look for this word (lower case). A word FuzzyPhraseMatcher wants spelled right is left out. */
	public function add( string $word ): void {
		if ( ! FuzzyPhraseMatcher::may_be_misspelled( $word ) || isset( $this->spellings[ $word ] ) && in_array( $word, $this->spellings[ $word ], true ) ) {
			return;
		}
		$this->spellings[ $word ][] = $word;
		for ( $at = strlen( $word ) - 1; $at >= 0; $at-- ) {
			$short = substr_replace( $word, '', $at, 1 );
			if ( ! in_array( $word, $this->spellings[ $short ] ?? array(), true ) ) {
				$this->spellings[ $short ][] = $word;
			}
		}
		$this->longest = max( $this->longest, strlen( $word ) );
		$this->known   = array();
	}

	public function is_empty(): bool {
		return ! $this->spellings;
	}

	public function has( string $word ): bool {
		return in_array( $word, $this->spellings[ $word ] ?? array(), true );
	}

	/**
	 * Where in a text a looked-for word stands, spelled right or with one wrong letter.
	 *
	 * @param string[] $words The text's words, lower case.
	 * @return array<int,string[]> Place in the text => the looked-for words near the word there.
	 */
	public function among( array $words ): array {
		$found = array();
		foreach ( $words as $place => $word ) {
			$near = $this->known[ $word ] ?? $this->look( $word );
			if ( $near ) {
				$found[ $place ] = $near;
			}
		}
		return $found;
	}

	/** @return string[] */
	private function look( string $word ): array {
		$near   = array();
		$length = strlen( $word );
		if ( $length >= 3 && $length <= $this->longest + 1 ) {
			$candidates = $this->spellings[ $word ] ?? array();
			for ( $at = $length - 1; $at >= 0; $at-- ) {
				$short = substr_replace( $word, '', $at, 1 );
				if ( isset( $this->spellings[ $short ] ) ) {
					$candidates = array_merge( $candidates, $this->spellings[ $short ] );
				}
			}
			foreach ( array_unique( $candidates ) as $wanted ) {
				if ( FuzzyPhraseMatcher::distance( $wanted, $word ) <= 1 ) {
					$near[] = $wanted;
				}
			}
		}
		if ( count( $this->known ) >= self::REMEMBERED ) {
			$this->known = array();
		}
		$this->known[ $word ] = $near;
		return $near;
	}
}
