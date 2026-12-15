<?php
namespace ScoutingMemories\Discovery\Domain\Navigation;

/**
 * One line of the general index: a name, where it leads, and a few words about it.
 *
 * One job: carry those three to the index template.
 */
final class IndexEntry {

	public function __construct(
		public readonly string $title,
		public readonly string $url,
		public readonly string $note = ''
	) {}

	/** The letter the entry is filed under: A to Z, or # for anything else (a year, a sign). */
	public function letter(): string {
		$first = strtoupper( substr( ltrim( $this->plain() ), 0, 1 ) );
		return 1 === preg_match( '/^[A-Z]$/', $first ) ? $first : '#';
	}

	/** The title in plain letters, for sorting: "Émile" sorts as "Emile". */
	public function plain(): string {
		$plain = function_exists( 'remove_accents' ) ? remove_accents( $this->title ) : $this->title;
		return trim( (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', $plain ) );
	}
}
