<?php
namespace ScoutingMemories\Discovery\Domain\Subject;

/**
 * One term of a taxonomy (a historical subject, a category), as a pointer.
 *
 * One job: the term's identity and the few words a page shows. The term itself stays where
 * it is; this is never saved anywhere and nothing here can change it.
 */
final class SubjectTerm {

	public function __construct(
		public readonly string $taxonomy,
		public readonly int $term_id,
		public readonly string $slug,
		public readonly string $name,
		public readonly int $parent_id = 0,
		public readonly string $description = ''
	) {}

	/** The letter the term is filed under: A to Z, or # for anything else. */
	public function initial(): string {
		$first = strtoupper( substr( ltrim( $this->name ), 0, 1 ) );
		return ( $first >= 'A' && $first <= 'Z' ) ? $first : '#';
	}
}
