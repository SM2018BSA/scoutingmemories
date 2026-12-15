<?php
namespace ScoutingMemories\Analysis\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words left out of phrase counts.
 *
 * One job: answer "may a phrase begin or end with this word?". A stop word, and a word of
 * one letter, may not.
 */
final class StopWords {

	/** @var array<string,true> */
	private array $words = array();

	/** @param string[] $words Lower-case words. */
	public function __construct( array $words ) {
		foreach ( $words as $word ) {
			$word = mb_strtolower( trim( (string) $word ), 'UTF-8' );
			if ( '' !== $word ) {
				$this->words[ $word ] = true;
			}
		}
	}

	public function blocks( string $word ): bool {
		return isset( $this->words[ $word ] ) || ! isset( $word[1] );
	}
}
