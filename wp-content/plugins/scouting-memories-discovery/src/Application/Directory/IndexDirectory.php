<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Domain\Navigation\IndexEntry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One view of the General Index, ready to draw: the names on this page and what the
 * visitor chose.
 */
final class IndexDirectory {

	/**
	 * @param array<string,array{title:string,total:int,with_memories:int}> $kinds   The directories the site has, by kind.
	 * @param string                                                         $kind    The directory chosen; '' = all of them.
	 * @param IndexEntry[]                                                   $entries The names on this page.
	 * @param string[]                                                       $letters The first letters that lead somewhere.
	 */
	public function __construct(
		public readonly array $kinds,
		public readonly string $kind,
		public readonly string $search,
		public readonly string $letter,
		public readonly array $entries,
		public readonly array $letters,
		public readonly int $matching,
		public readonly int $page,
		public readonly int $pages,
		public readonly int $per_page
	) {}

	public function first_number(): int {
		return $this->matching < 1 ? 0 : ( $this->page - 1 ) * $this->per_page + 1;
	}

	public function last_number(): int {
		return $this->matching < 1 ? 0 : $this->first_number() + count( $this->entries ) - 1;
	}

	/** The choices in the address, for a link that keeps them. */
	public function choices(): array {
		return array_filter(
			array(
				'smd_kind'   => $this->kind,
				'smd_q'      => rawurlencode( $this->search ),
				'smd_letter' => rawurlencode( $this->letter ),
			),
			static fn( string $value ): bool => '' !== $value
		);
	}
}
