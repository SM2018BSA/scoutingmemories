<?php
namespace ScoutingMemories\Discovery\Domain\Subject;

/**
 * Reads the terms of a taxonomy (a port).
 *
 * One job: answer the questions a list of terms asks: which terms sit straight under this
 * one, which one has this address word, is it somewhere under that one, and what is the
 * chain of terms above it. Read-only: nothing behind this port creates, renames or files.
 */
interface SubjectTermProvider {

	/** True when the taxonomy exists on this site and memories can be filed under it. */
	public function supports( string $taxonomy ): bool;

	/** The taxonomy's name for one and for many of its terms, in small letters: subject / subjects. */
	public function words( string $taxonomy ): array;

	/**
	 * The terms straight under a term (0 = the taxonomy's top level), by name.
	 *
	 * @return SubjectTerm[]
	 */
	public function children( string $taxonomy, int $parent_id ): array;

	/**
	 * Every term beneath a term, at any depth (0 = every term of the taxonomy), by name.
	 *
	 * @return SubjectTerm[]
	 */
	public function descendants( string $taxonomy, int $parent_id ): array;

	public function find( string $taxonomy, int $term_id ): ?SubjectTerm;

	public function find_by_slug( string $taxonomy, string $slug ): ?SubjectTerm;

	/**
	 * The terms above a term, top first, stopping below $stop_at (0 = go to the top).
	 * Null when the term does not sit under $stop_at at all.
	 *
	 * @return SubjectTerm[]|null
	 */
	public function trail( SubjectTerm $term, int $stop_at ): ?array;
}
