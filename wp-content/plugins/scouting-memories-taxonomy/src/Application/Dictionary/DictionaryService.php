<?php
namespace ScoutingMemories\Taxonomy\Application\Dictionary;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Dictionary\EntryValidator;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\RuleRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectTaxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a person may do with the historical dictionary.
 *
 * One job: add, correct, approve, retire and merge dictionary entries, each time checking
 * the person's right first. A new entry is always a candidate and always unverified: only a
 * signed-in person can mark one verified, and only approving an entry makes its subject
 * term. Nothing here files a memory.
 */
final class DictionaryService {

	private const RIGHT = 'smt_manage_vocabulary';

	/** The most entries one press of "Approve the ticked" approves. */
	public const MOST_AT_ONCE = 100;

	public function __construct(
		private EntryRepository $entries,
		private SubjectTaxonomy $taxonomy,
		private RuleRepository $rules,
		private ResultRepository $results
	) {}

	/**
	 * Add a candidate entry (contract 6.1, propose_entry).
	 *
	 * A name is held by one entry only. When the name, or one of the other names, is already the
	 * name or another name of an entry that is not deprecated, nothing is added: the answer is
	 * a conflict that carries the key of the entry that holds the name (contract 1.2.0).
	 *
	 * @param array<string,mixed> $data An entry in the contract's shape.
	 * @return array<string,mixed> Adds entry_key: of the new entry, or on a conflict of the entry already there.
	 */
	public function propose( array $data ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		if ( '' === trim( (string) ( $data['entry_key'] ?? '' ) ) ) {
			$data['entry_key'] = EntryValidator::key_from_name( (string) ( $data['canonical_name'] ?? '' ) );
		}
		// Whatever was handed in, a proposal starts as an unverified candidate with no term.
		$data['status']              = Entry::CANDIDATE;
		$data['verification_status'] = Entry::UNVERIFIED;
		$data['term_id']             = 0;

		$entry  = Entry::from_array( $data );
		$errors = EntryValidator::errors( $entry, array_keys( Config::domains() ) );
		if ( $errors ) {
			return Answer::error( Answer::INVALID, $errors );
		}
		$holder = $this->entries->holder_of_name( array_merge( array( $entry->canonical_name ), $entry->aliases ) );
		if ( $holder ) {
			return self::name_is_held( 'Nothing was added', $holder );
		}
		if ( $this->entries->find_by_key( $entry->entry_key ) ) {
			return Answer::error( Answer::CONFLICT, sprintf( 'Nothing was added: the dictionary already has an entry with the key %s.', $entry->entry_key ) ) + array( 'entry_key' => $entry->entry_key );
		}
		if ( '' !== $entry->parent_entry_key && ! $this->entries->find_by_key( $entry->parent_entry_key ) ) {
			return Answer::error( Answer::INVALID, sprintf( 'The parent entry %s is not in the dictionary. Add it first.', $entry->parent_entry_key ) );
		}

		$this->entries->save( $entry, get_current_user_id() );
		return Answer::ok( array( 'entry_key' => $entry->entry_key ) );
	}

	/**
	 * Correct an entry's facts. Its key and its state (candidate, approved, deprecated) stay.
	 *
	 * @param array<string,mixed> $changes Any of the contract's entry parts.
	 * @return array<string,mixed>
	 */
	public function correct( string $entry_key, array $changes ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$known = $this->entries->find_by_key( $entry_key );
		if ( ! $known ) {
			return self::not_found( $entry_key );
		}

		unset( $changes['entry_key'], $changes['status'], $changes['term_id'], $changes['id'] );
		if ( isset( $changes['verification_status'] ) && Entry::VERIFIED === $changes['verification_status'] && ! get_current_user_id() ) {
			return Answer::error( Answer::NOT_ALLOWED, 'Only a signed-in person can mark an entry as verified.' );
		}

		$entry  = Entry::from_array(
			$changes + $known->to_array() + array(
				'id'      => $known->id,
				'term_id' => $known->term_id,
			)
		);
		$errors = EntryValidator::errors( $entry, array_keys( Config::domains() ) );
		if ( $errors ) {
			return Answer::error( Answer::INVALID, $errors );
		}

		$parent = '' !== $entry->parent_entry_key ? $this->entries->find_by_key( $entry->parent_entry_key ) : null;
		if ( '' !== $entry->parent_entry_key && ! $parent ) {
			return Answer::error( Answer::INVALID, sprintf( 'The parent entry %s is not in the dictionary.', $entry->parent_entry_key ) );
		}
		if ( $parent && $this->sits_under( $parent, $entry_key ) ) {
			return Answer::error(
				Answer::INVALID,
				sprintf(
					'Nothing was changed: "%1$s" cannot sit under "%2$s", because "%2$s" already sits under "%1$s" (directly, or through the entries between them). That would be a circle. Choose another entry for it to sit under, or none.',
					$known->canonical_name,
					$parent->canonical_name
				)
			);
		}
		if ( $known->is_approved() && $parent && ! $parent->is_approved() ) {
			return Answer::error( Answer::CONFLICT, 'An approved entry can only sit under an approved entry. Approve the parent first.' );
		}

		// The subject first: when WordPress refuses, the dictionary stays as it was too.
		if ( $known->term_id ) {
			$refused = $this->taxonomy->update_term( $known->term_id, $entry->canonical_name, $parent ? $parent->term_id : 0 );
			if ( '' !== $refused ) {
				return Answer::error( Answer::INVALID, 'Nothing was changed: WordPress could not change the subject: ' . $refused );
			}
		}
		$this->entries->save( $entry, get_current_user_id() );
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Give an entry another name. Its key and its subject's slug stay, so filed memories, rules
	 * and whatever else points at the subject stay attached.
	 *
	 * @param bool $keep_old Keep the old name as another name of the entry.
	 * @return array<string,mixed> Adds name (the new one), old_name and kept (is the old name still one of its names?).
	 */
	public function rename( string $entry_key, string $name, bool $keep_old = true ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$known = $this->entries->find_by_key( $entry_key );
		if ( ! $known ) {
			return self::not_found( $entry_key );
		}
		if ( Entry::DEPRECATED === $known->status ) {
			return Answer::error( Answer::CONFLICT, 'A deprecated entry is not renamed. Return it to candidate first.' );
		}
		$name = trim( (string) preg_replace( '/\s+/u', ' ', $name ) );
		$old  = $known->canonical_name;
		if ( '' === $name ) {
			return Answer::error( Answer::INVALID, 'The entry needs a name.' );
		}
		if ( $name === $old ) {
			return Answer::error( Answer::CONFLICT, 'The entry already has that name.' );
		}
		$holder = $this->entries->holder_of_name( array( $name ), $known->id );
		if ( $holder ) {
			return self::name_is_held( 'Nothing was changed', $holder );
		}

		// Capitals make no difference between names: a name is not its own other name.
		$lower   = static fn( string $word ): string => mb_strtolower( $word, 'UTF-8' );
		$kept    = $keep_old && $lower( $old ) !== $lower( $name );
		$dropped = array( $lower( $name ), $lower( $old ) );
		$aliases = array_values( array_filter( $known->aliases, static fn( string $alias ): bool => ! in_array( $lower( $alias ), $dropped, true ) ) );
		$answer  = $this->correct(
			$entry_key,
			array(
				'canonical_name' => $name,
				'aliases'        => $kept ? array_merge( $aliases, array( $old ) ) : $aliases,
			)
		);
		return $answer['ok'] ? $answer + array(
			'name'     => $name,
			'old_name' => $old,
			'kept'     => $kept,
		) : $answer;
	}

	/**
	 * Add another name, a known PDF misspelling, a supporting word or a ruling-out word.
	 *
	 * @return array<string,mixed>
	 */
	public function add_word( string $entry_key, string $kind, string $value ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( ! isset( Entry::WORD_KINDS[ $kind ] ) || '' === trim( $value ) ) {
			return Answer::error( Answer::INVALID, 'Give the word, and say what it is: another name, a PDF misspelling, a supporting word or a ruling-out word.' );
		}
		if ( ! EntryValidator::is_word( trim( $value ) ) ) {
			return Answer::error( Answer::INVALID, sprintf( 'A name or word can be %d characters at most.', EntryValidator::WORD_LENGTH ) );
		}
		if ( ! $this->entries->add_word( $entry->id, $kind, $value, get_current_user_id() ) ) {
			return Answer::error( Answer::CONFLICT, 'The entry already has that word.' );
		}
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Take a name or word off an entry: another name, a PDF misspelling, a supporting word or a
	 * ruling-out word. The entry's own name stays. Results already found are not changed; the
	 * next run no longer looks for the word.
	 *
	 * @return array<string,mixed>
	 */
	public function remove_word( string $entry_key, string $kind, string $value ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( ! isset( Entry::WORD_KINDS[ $kind ] ) || ! $this->entries->remove_word( $entry->id, $kind, $value ) ) {
			return Answer::error( Answer::NOT_FOUND, sprintf( 'The entry has no such name or word: "%s".', $value ) );
		}
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Approve an entry: it becomes a subject, with a term whose slug is its key.
	 *
	 * @return array<string,mixed>
	 */
	public function approve( string $entry_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( $entry->is_approved() ) {
			return Answer::error( Answer::CONFLICT, 'The entry is already approved.' );
		}
		$parent = '' !== $entry->parent_entry_key ? $this->entries->find_by_key( $entry->parent_entry_key ) : null;
		if ( '' !== $entry->parent_entry_key && ( ! $parent || ! $parent->is_approved() ) ) {
			return Answer::error( Answer::CONFLICT, sprintf( 'Approve the parent entry %s first.', $entry->parent_entry_key ) );
		}

		$term = $this->taxonomy->make_term( $entry->canonical_name, $entry->entry_key, $parent ? $parent->term_id : 0 );
		if ( ! $term['term_id'] ) {
			return Answer::error( Answer::INVALID, 'WordPress could not make the subject: ' . $term['error'] );
		}

		$this->entries->save( self::changed( $entry, Entry::APPROVED, $term['term_id'] ), get_current_user_id() );
		$approved = $this->entries->find_by_key( $entry_key );

		do_action( 'sm_taxonomy_entry_approved', $approved->to_array() );
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Approve several entries with one press. Each is approved exactly as it would be alone
	 * (the same checks, the same action fired), a wider entry before the entries under it.
	 *
	 * @param string[] $entry_keys At most MOST_AT_ONCE; the rest is left for the next press.
	 * @return array<string,mixed> Adds approved (the keys) and refused (key => why).
	 */
	public function approve_many( array $entry_keys ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$waiting = array_slice( array_values( array_unique( array_filter( array_map( static fn( $key ): string => strtolower( trim( (string) $key ) ), $entry_keys ) ) ) ), 0, self::MOST_AT_ONCE );
		if ( ! $waiting ) {
			return Answer::error( Answer::INVALID, 'Tick at least one entry first.' );
		}
		$approved = array();
		$refused  = array();
		// Round after round: an entry waits while the entry it sits under is still to come.
		do {
			$before = count( $waiting );
			foreach ( $waiting as $index => $key ) {
				$entry = $this->entries->find_by_key( $key );
				if ( $entry && '' !== $entry->parent_entry_key && $entry->parent_entry_key !== $key && in_array( $entry->parent_entry_key, $waiting, true ) ) {
					continue;
				}
				$answer = $this->approve( $key );
				unset( $waiting[ $index ] );
				if ( $answer['ok'] ) {
					$approved[] = $key;
				} else {
					$refused[ $key ] = Answer::first_message( $answer );
				}
			}
		} while ( $waiting && count( $waiting ) < $before );
		foreach ( $waiting as $key ) {
			$refused[ $key ] = 'The entry it sits under could not be approved.';
		}
		return Answer::ok(
			array(
				'approved' => $approved,
				'refused'  => $refused,
			)
		);
	}

	/**
	 * Retire an approved entry. Its subject and every memory filed under it stay; it is
	 * simply no longer looked for.
	 *
	 * @return array<string,mixed>
	 */
	public function deprecate( string $entry_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( ! $entry->is_approved() ) {
			return Answer::error( Answer::CONFLICT, 'Only an approved entry can be retired.' );
		}
		$this->entries->save( self::changed( $entry, Entry::DEPRECATED, $entry->term_id ), get_current_user_id() );

		do_action( 'sm_taxonomy_entry_deprecated', $this->entries->find_by_key( $entry_key )->to_array() );
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Take an approval back: the entry is a candidate again and its subject term is removed.
	 * Refused while any memory is filed under the subject, or another subject sits under it.
	 *
	 * @return array<string,mixed>
	 */
	public function return_to_candidate( string $entry_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( Entry::CANDIDATE === $entry->status ) {
			return Answer::error( Answer::CONFLICT, 'The entry is already a candidate.' );
		}
		if ( $entry->term_id && ! $this->taxonomy->remove_unused_term( $entry->term_id ) ) {
			return Answer::error( Answer::CONFLICT, 'Memories are filed under this subject, or another subject sits under it. Undo those filings on the Rollback page (and return the subjects under it) first.' );
		}
		$this->entries->save( self::changed( $entry, Entry::CANDIDATE, 0 ), get_current_user_id() );

		do_action( 'sm_taxonomy_entry_returned_to_candidate', $this->entries->find_by_key( $entry_key )->to_array() );
		return Answer::ok( array( 'entry_key' => $entry_key ) );
	}

	/**
	 * Merge a duplicate into the entry that stays: the duplicate's names become other names
	 * of the one that stays. Refused while memories are filed under the duplicate.
	 *
	 * A candidate duplicate is removed, and every version of its rules and every result for it
	 * go with it: nothing may point at an entry that is gone. An approved duplicate stays as a
	 * deprecated entry; its rules are retired and kept, and its undecided results are removed.
	 *
	 * @return array<string,mixed>
	 */
	public function merge( string $duplicate_key, string $into_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$duplicate = $this->entries->find_by_key( $duplicate_key );
		$into      = $this->entries->find_by_key( $into_key );
		if ( ! $duplicate || ! $into ) {
			return self::not_found( $duplicate ? $into_key : $duplicate_key );
		}
		if ( $duplicate->id === $into->id ) {
			return Answer::error( Answer::INVALID, 'An entry cannot be merged into itself.' );
		}
		if ( $this->entries->find_all( array( 'parent_entry_key' => $duplicate_key ) ) ) {
			return Answer::error( Answer::CONFLICT, 'Other entries sit under the duplicate. Move them first.' );
		}
		if ( $duplicate->term_id && ! $this->taxonomy->remove_unused_term( $duplicate->term_id ) ) {
			return Answer::error( Answer::CONFLICT, 'Memories are filed under the duplicate. Undo those filings on the Rollback page first.' );
		}

		$user = get_current_user_id();
		foreach ( array_merge( array( $duplicate->canonical_name ), $duplicate->aliases ) as $name ) {
			if ( mb_strtolower( $name, 'UTF-8' ) !== mb_strtolower( $into->canonical_name, 'UTF-8' ) ) {
				$this->entries->add_word( $into->id, 'alias', $name, $user );
			}
		}
		foreach ( array( 'ocr_variant' => $duplicate->ocr_variants, 'supporting' => $duplicate->supporting_terms, 'exclusion' => $duplicate->exclusion_terms ) as $kind => $words ) {
			foreach ( $words as $word ) {
				$this->entries->add_word( $into->id, $kind, $word, $user );
			}
		}

		$rule_versions_removed = 0;
		if ( Entry::CANDIDATE === $duplicate->status ) {
			// The duplicate is removed: its rules and its results go with it.
			$rule_versions_removed = $this->rules->delete_for_entry( $duplicate->id );
			$this->results->forget_for_entry( $duplicate->id );
			$this->entries->delete( $duplicate->id );
		} else {
			// The duplicate stays, deprecated: its rules stop, and its undecided results go (the names now belong to the entry that stays).
			foreach ( $this->rules->current() as $rule ) {
				if ( $rule->entry_key === $duplicate_key && Rule::RETIRED !== $rule->status ) {
					$this->rules->add_version( $rule->with( $rule->version, Rule::RETIRED, false ), $duplicate->id, $user );
				}
			}
			$this->results->forget_pending_for_entry( $duplicate->id );
			$this->entries->save( self::changed( $duplicate, Entry::DEPRECATED, 0 ), $user );
			do_action( 'sm_taxonomy_entry_deprecated', $this->entries->find_by_key( $duplicate_key )->to_array() );
		}
		return Answer::ok(
			array(
				'entry_key'             => $into_key,
				'duplicate_removed'     => Entry::CANDIDATE === $duplicate->status,
				'rule_versions_removed' => $rule_versions_removed,
			)
		);
	}

	/**
	 * Remove a candidate that was proposed by mistake. Only an entry nothing hangs on can go:
	 * a candidate with no subject term, no rule (not even a retired one's history is touched:
	 * a rule in use refuses), no result, and no entry under it. Its names and its key are free again.
	 *
	 * @return array<string,mixed>
	 */
	public function remove_candidate( string $entry_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( $entry_key );
		if ( ! $entry ) {
			return self::not_found( $entry_key );
		}
		if ( Entry::CANDIDATE !== $entry->status || $entry->term_id ) {
			return Answer::error( Answer::CONFLICT, 'Only a candidate can be removed. An approved entry is deprecated instead, so that what was filed under it keeps its record.' );
		}
		if ( $this->entries->find_all( array( 'parent_entry_key' => $entry_key ) ) ) {
			return Answer::error( Answer::CONFLICT, 'Other entries sit under this one. Move them first.' );
		}
		foreach ( $this->rules->current() as $rule ) {
			if ( $rule->entry_key === $entry_key ) {
				return Answer::error( Answer::CONFLICT, sprintf( 'The entry has a rule (%s). An entry with a rule is not removed here: merge it into the entry that should keep its names, or ask an administrator.', $rule->rule_key ) );
			}
		}
		if ( $this->results->count_for_entry( $entry->id ) > 0 ) {
			return Answer::error( Answer::CONFLICT, 'Results of a run name this entry, so it is not removed.' );
		}
		$this->entries->delete( $entry->id );
		return Answer::ok( array( 'entry_key' => $entry_key, 'name' => $entry->canonical_name ) );
	}

	/** Whether an entry sits under another, directly or through the entries between them. */
	private function sits_under( Entry $entry, string $above_key ): bool {
		$seen = array();
		while ( '' !== $entry->parent_entry_key && ! isset( $seen[ $entry->entry_key ] ) ) {
			if ( $entry->parent_entry_key === $above_key ) {
				return true;
			}
			$seen[ $entry->entry_key ] = true;
			$next                      = $this->entries->find_by_key( $entry->parent_entry_key );
			if ( ! $next ) {
				return false;
			}
			$entry = $next;
		}
		return false;
	}

	private static function changed( Entry $entry, string $status, int $term_id ): Entry {
		return Entry::from_array(
			array(
				'status'  => $status,
				'term_id' => $term_id,
				'id'      => $entry->id,
			) + $entry->to_array()
		);
	}

	/**
	 * A name is held by one entry only: which entry holds it, and as what.
	 *
	 * @param array{entry:Entry,name:string} $holder
	 * @return array<string,mixed> Adds entry_key: of the entry that holds the name.
	 */
	private static function name_is_held( string $nothing, array $holder ): array {
		$same = mb_strtolower( $holder['name'], 'UTF-8' ) === mb_strtolower( $holder['entry']->canonical_name, 'UTF-8' );
		return Answer::error(
			Answer::CONFLICT,
			sprintf(
				$same
					? '%1$s: the dictionary already has an entry named "%2$s" (key %4$s). Use that entry.'
					: '%1$s: "%2$s" is already another name of the entry "%3$s" (key %4$s). Use that entry.',
				$nothing,
				$holder['name'],
				$holder['entry']->canonical_name,
				$holder['entry']->entry_key
			)
		) + array( 'entry_key' => $holder['entry']->entry_key );
	}

	/** @return array<string,mixed> */
	private static function not_allowed(): array {
		return Answer::error( Answer::NOT_ALLOWED, 'You may not change the historical dictionary.' );
	}

	/** @return array<string,mixed> */
	private static function not_found( string $entry_key ): array {
		return Answer::error( Answer::NOT_FOUND, sprintf( 'The dictionary has no entry with the key %s.', $entry_key ) );
	}
}
