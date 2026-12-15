<?php
namespace ScoutingMemories\Taxonomy\Domain\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A piece of text cut into words, with where each word sits in the original.
 *
 * One job: answer "which words, and where". The original text is kept exactly as it was
 * given; only the list of words is lower-cased. Positions inside this class are in bytes;
 * what is handed out for a person or another program is in characters.
 */
final class TokenizedText {

	/**
	 * @param string   $text   The text as given.
	 * @param string[] $words  Its words in order, lower case.
	 * @param int[]    $starts Where each word begins in the text (bytes).
	 * @param int[]    $ends   Where each word ends in the text (bytes, one past its last byte).
	 */
	public function __construct(
		public readonly string $text,
		public readonly array $words,
		public readonly array $starts,
		public readonly array $ends
	) {}

	public function count(): int {
		return count( $this->words );
	}

	/** The original text from word $from to word $to, both included. */
	public function slice( int $from, int $to ): string {
		return substr( $this->text, $this->starts[ $from ], $this->ends[ $to ] - $this->starts[ $from ] );
	}

	/** The word at or after a byte position, or the last word when there is none after it. */
	public function word_at( int $byte ): int {
		$low  = 0;
		$high = count( $this->ends ) - 1;
		while ( $low < $high ) {
			$middle = intdiv( $low + $high, 2 );
			if ( $this->ends[ $middle ] <= $byte ) {
				$low = $middle + 1;
			} else {
				$high = $middle;
			}
		}
		return max( 0, $low );
	}

	/** How many characters come before a byte position. */
	public function characters_before( int $byte ): int {
		return mb_strlen( substr( $this->text, 0, $byte ), 'UTF-8' );
	}

	/**
	 * The text around a match, for a person to read: one line, at most $length characters,
	 * with "…" where it was cut.
	 */
	public function snippet( int $start_byte, int $end_byte, int $length ): string {
		$matched = mb_strlen( substr( $this->text, $start_byte, $end_byte - $start_byte ), 'UTF-8' );
		$around  = max( 0, intdiv( $length - 2 - $matched, 2 ) );

		// Step back and forward by characters, never through the middle of one.
		$before = mb_substr( substr( $this->text, max( 0, $start_byte - $around * 4 ), min( $start_byte, $around * 4 ) ), -$around, null, 'UTF-8' );
		$after  = mb_substr( substr( $this->text, $end_byte, $around * 4 ), 0, $around, 'UTF-8' );
		$before = false === $before ? '' : mb_scrub( $before, 'UTF-8' );
		$after  = mb_scrub( $after, 'UTF-8' );

		$lead  = strlen( $before ) < $start_byte ? '…' : '';
		$trail = $end_byte + strlen( $after ) < strlen( $this->text ) ? '…' : '';
		$line  = $lead . $before . substr( $this->text, $start_byte, $end_byte - $start_byte ) . $after . $trail;
		$line  = trim( (string) preg_replace( '/\s+/u', ' ', $line ) );

		return mb_strlen( $line, 'UTF-8' ) > $length ? mb_substr( $line, 0, $length - 1, 'UTF-8' ) . '…' : $line;
	}
}
