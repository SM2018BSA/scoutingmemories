<?php
namespace ScoutingMemories\Taxonomy\Domain\Matching;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds every one of many phrases in a list of words, in a single pass (Aho-Corasick).
 *
 * One job: given the whole vocabulary once, say where each of its phrases appears in a
 * text's words. It works on whole words, so a phrase is only ever found on word boundaries:
 * "camp" is not found inside "camporee". The time taken grows with the length of the text,
 * not with the number of phrases.
 */
final class PhraseAutomaton {

	/** @var array<int,array<string,int>> State => word => next state. */
	private array $next = array( array() );

	/** @var int[] State => the state to fall back to when the next word does not fit. */
	private array $fallback = array( 0 );

	/** @var array<int,int[]> State => the phrases that end here. */
	private array $ending = array( array() );

	/** @var int[] Phrase number => how many words it has. */
	private array $lengths = array();

	private bool $built = false;

	/**
	 * Add one phrase.
	 *
	 * @param int      $id    The caller's number for the phrase.
	 * @param string[] $words Its words, lower case.
	 */
	public function add( int $id, array $words ): void {
		if ( ! $words ) {
			return;
		}
		$state = 0;
		foreach ( $words as $word ) {
			if ( ! isset( $this->next[ $state ][ $word ] ) ) {
				$this->next[]                  = array();
				$this->fallback[]              = 0;
				$this->ending[]                = array();
				$this->next[ $state ][ $word ] = count( $this->next ) - 1;
			}
			$state = $this->next[ $state ][ $word ];
		}
		$this->ending[ $state ][] = $id;
		$this->lengths[ $id ]     = count( $words );
		$this->built              = false;
	}

	public function is_empty(): bool {
		return ! $this->lengths;
	}

	/**
	 * Every place a phrase appears.
	 *
	 * @param string[] $words The text's words, lower case.
	 * @return array<int,array{0:int,1:int,2:int}> Each: phrase number, first word, last word.
	 */
	public function search( array $words ): array {
		if ( ! $this->lengths ) {
			return array();
		}
		if ( ! $this->built ) {
			$this->build();
		}

		$found = array();
		$state = 0;
		foreach ( $words as $position => $word ) {
			while ( $state && ! isset( $this->next[ $state ][ $word ] ) ) {
				$state = $this->fallback[ $state ];
			}
			$state = $this->next[ $state ][ $word ] ?? 0;
			foreach ( $this->ending[ $state ] as $id ) {
				$found[] = array( $id, $position - $this->lengths[ $id ] + 1, $position );
			}
		}
		return $found;
	}

	/** Work out, level by level, where to fall back to from each state. */
	private function build(): void {
		$queue = array();
		foreach ( $this->next[0] as $state ) {
			$this->fallback[ $state ] = 0;
			$queue[]                  = $state;
		}
		for ( $at = 0; $at < count( $queue ); $at++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall, Squiz.PHP.DisallowSizeFunctionsInLoops -- the queue grows as it is read.
			$state = $queue[ $at ];
			foreach ( $this->next[ $state ] as $word => $target ) {
				$back = $this->fallback[ $state ];
				while ( $back && ! isset( $this->next[ $back ][ $word ] ) ) {
					$back = $this->fallback[ $back ];
				}
				$this->fallback[ $target ] = $this->next[ $back ][ $word ] ?? 0;
				if ( $this->fallback[ $target ] === $target ) {
					$this->fallback[ $target ] = 0;
				}
				$this->ending[ $target ] = array_merge( $this->ending[ $target ], $this->ending[ $this->fallback[ $target ] ] );
				$queue[]                 = $target;
			}
		}
		$this->built = true;
	}
}
