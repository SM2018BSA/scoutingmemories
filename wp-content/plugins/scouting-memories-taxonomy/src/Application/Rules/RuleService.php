<?php
namespace ScoutingMemories\Taxonomy\Application\Rules;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator;
use ScoutingMemories\Taxonomy\Domain\Rule\UsualRules;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\RuleRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a person may do with classification rules.
 *
 * One job: write, preview, validate and retire rules, and switch automatic filing on or
 * off, each time checking the person's right first. Every change is kept as a new version;
 * a rule whose conditions were changed is a draft again until a person validates it.
 */
final class RuleService {

	private const RIGHT = 'smt_manage_rules';

	/** The most rules one press of "Validate the ticked" validates. */
	public const MOST_AT_ONCE = 100;

	public function __construct(
		private RuleRepository $rules,
		private EntryRepository $entries,
		private ClassificationService $classification,
		private DocumentBuilder $documents
	) {}

	/**
	 * Add a draft rule (contract 6.1, propose_rule). Refused when the rule key is already in use.
	 *
	 * @param array<string,mixed> $data A rule in the contract's shape.
	 * @return array<string,mixed> Adds rule_key and version.
	 */
	public function propose( array $data ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$key = strtolower( trim( (string) ( $data['rule_key'] ?? '' ) ) );
		if ( '' !== $key && $this->rules->find_current( $key ) ) {
			return Answer::error( Answer::CONFLICT, sprintf( 'There is already a rule with the key %s.', $key ) );
		}
		return $this->save( $data );
	}

	/**
	 * Keep a rule as written: a new draft version.
	 *
	 * @param array<string,mixed> $data A rule in the contract's shape.
	 * @return array<string,mixed> Adds rule_key and version.
	 */
	public function save( array $data ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$data['status']     = Rule::DRAFT;
		$data['auto_apply'] = false;

		$rule   = Rule::from_array( $data, Config::default_scoring() );
		$errors = RuleValidator::errors( $rule );
		if ( $errors ) {
			return Answer::error( Answer::INVALID, $errors );
		}
		$entry = $this->entries->find_by_key( $rule->entry_key );
		if ( ! $entry ) {
			return Answer::error( Answer::INVALID, sprintf( 'The dictionary has no entry with the key %s.', $rule->entry_key ) );
		}
		if ( 0 !== strpos( $rule->rule_key, $rule->entry_key . '/' ) ) {
			return Answer::error( Answer::INVALID, sprintf( 'The rule key must begin with the subject\'s key and a slash: %s/…', $rule->entry_key ) );
		}
		foreach ( $rule->positive_conditions() as $condition ) {
			if ( 'alias_of_entry' === $condition['type'] && $condition['value'] && ! $this->entries->find_by_key( $condition['value'][0] ) ) {
				return Answer::error( Answer::INVALID, sprintf( 'A condition names the entry %s, which is not in the dictionary.', $condition['value'][0] ) );
			}
		}

		$kept = $this->rules->add_version( $rule, $entry->id, get_current_user_id() );
		return Answer::ok(
			array(
				'rule_key' => $kept->rule_key,
				'version'  => $kept->version,
			)
		);
	}

	/**
	 * Validate a rule: a person has checked it does what it should. Its subject must be approved.
	 *
	 * @return array<string,mixed>
	 */
	public function validate( string $rule_key ): array {
		$rule = $this->changeable( $rule_key );
		if ( ! $rule instanceof Rule ) {
			return $rule;
		}
		if ( Rule::VALIDATED === $rule->status ) {
			return Answer::error( Answer::CONFLICT, 'The rule is already validated.' );
		}
		$entry = $this->entries->find_by_key( $rule->entry_key );
		if ( ! $entry || ! $entry->is_approved() ) {
			return Answer::error( Answer::CONFLICT, 'Approve the rule\'s subject in Historical Dictionaries first.' );
		}
		$kept = $this->rules->add_version( $rule->with( $rule->version, Rule::VALIDATED, false ), $entry->id, get_current_user_id() );

		do_action( 'sm_taxonomy_rule_validated', $kept->to_array() );
		return Answer::ok(
			array(
				'rule_key' => $kept->rule_key,
				'version'  => $kept->version,
			)
		);
	}

	/** @return array<string,mixed> */
	public function retire( string $rule_key ): array {
		$rule = $this->changeable( $rule_key );
		if ( ! $rule instanceof Rule ) {
			return $rule;
		}
		if ( Rule::RETIRED === $rule->status ) {
			return Answer::error( Answer::CONFLICT, 'The rule is already retired.' );
		}
		$entry = $this->entries->find_by_key( $rule->entry_key );
		$kept  = $this->rules->add_version( $rule->with( $rule->version, Rule::RETIRED, false ), $entry ? $entry->id : 0, get_current_user_id() );
		return Answer::ok(
			array(
				'rule_key' => $kept->rule_key,
				'version'  => $kept->version,
			)
		);
	}

	/**
	 * Switch automatic filing on or off for a validated rule. With it on, a "primary" match
	 * that raises no question is filed by the queue without waiting for a historian.
	 *
	 * @return array<string,mixed>
	 */
	public function set_auto_apply( string $rule_key, bool $on ): array {
		$rule = $this->changeable( $rule_key );
		if ( ! $rule instanceof Rule ) {
			return $rule;
		}
		if ( Rule::VALIDATED !== $rule->status ) {
			return Answer::error( Answer::CONFLICT, 'Only a validated rule can file by itself. Validate the rule first.' );
		}
		if ( $rule->auto_apply === $on ) {
			return Answer::error( Answer::CONFLICT, $on ? 'Automatic filing is already on for this rule.' : 'Automatic filing is already off for this rule.' );
		}
		$entry = $this->entries->find_by_key( $rule->entry_key );
		$kept  = $this->rules->add_version( $rule->with( $rule->version, Rule::VALIDATED, $on ), $entry ? $entry->id : 0, get_current_user_id() );
		return Answer::ok(
			array(
				'rule_key' => $kept->rule_key,
				'version'  => $kept->version,
			)
		);
	}

	/**
	 * Try a rule, saved or not, against chosen memories. Nothing is kept.
	 *
	 * @param array<string,mixed> $data     A rule in the contract's shape.
	 * @param int[]               $post_ids The memories to try it on.
	 * @return array<string,mixed> Adds results (contract 5.4) and read (how many memories were read).
	 */
	public function preview( array $data, array $post_ids ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$rule   = Rule::from_array( array( 'status' => Rule::DRAFT ) + $data, Config::default_scoring() );
		$errors = RuleValidator::errors( $rule );
		if ( $errors ) {
			return Answer::error( Answer::INVALID, $errors );
		}
		$set = $this->classification->rule_set_of( $this->entries->find_all( array( 'status' => array( 'approved', 'candidate' ) ) ), array( $rule ) );
		if ( ! $set->rules() ) {
			return Answer::error( Answer::INVALID, sprintf( 'The dictionary has no entry with the key %s.', $rule->entry_key ) );
		}

		$results = array();
		$read    = 0;
		foreach ( array_slice( array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) ), 0, Config::limit( 'preview_memories' ) ) as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue; // Evidence is only for people who may edit the memory (contract section 4).
			}
			$document = $this->documents->build( $post_id, true );
			if ( $document ) {
				++$read;
				$results = array_merge( $results, $this->classification->classify( $document, $set ) );
			}
		}
		return Answer::ok(
			array(
				'results' => $results,
				'read'    => $read,
			)
		);
	}

	/**
	 * Validate several rules with one press. Each is validated exactly as it would be alone
	 * (the same checks, the same action fired).
	 *
	 * @param string[] $rule_keys At most MOST_AT_ONCE; the rest is left for the next press.
	 * @return array<string,mixed> Adds validated (the keys) and refused (key => why).
	 */
	public function validate_many( array $rule_keys ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$keys = array_slice( array_values( array_unique( array_filter( array_map( static fn( $key ): string => strtolower( trim( (string) $key ) ), $rule_keys ) ) ) ), 0, self::MOST_AT_ONCE );
		if ( ! $keys ) {
			return Answer::error( Answer::INVALID, 'Tick at least one rule first.' );
		}
		$validated = array();
		$refused   = array();
		foreach ( $keys as $key ) {
			$answer = $this->validate( $key );
			if ( $answer['ok'] ) {
				$validated[] = $key;
			} else {
				$refused[ $key ] = Answer::first_message( $answer );
			}
		}
		return Answer::ok(
			array(
				'validated' => $validated,
				'refused'   => $refused,
			)
		);
	}

	/**
	 * Write the usual rules for an entry that has none: one for a memory that names it, one
	 * for a near spelling (see UsualRules). They are drafts: a person still validates them.
	 *
	 * @return array<string,mixed> Adds entry_key, name, rules (the keys made) and near_spelling
	 *         (false when no name was long enough for the second rule).
	 */
	public function make_usual( string $entry_key ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$entry = $this->entries->find_by_key( strtolower( trim( $entry_key ) ) );
		if ( ! $entry ) {
			return Answer::error( Answer::NOT_FOUND, sprintf( 'The dictionary has no entry with the key %s.', $entry_key ) );
		}
		if ( Entry::DEPRECATED === $entry->status ) {
			return Answer::error( Answer::CONFLICT, 'The entry is deprecated: it is no longer looked for, so it gets no rules.' );
		}
		if ( isset( $this->in_use_by_entry()[ $entry->entry_key ] ) ) {
			return Answer::error( Answer::CONFLICT, sprintf( '"%s" already has rules. Change them on Classification Rules.', $entry->canonical_name ) );
		}

		$made = array();
		foreach ( UsualRules::for_entry( $entry ) as $rule ) {
			$answer = $this->save( $rule );
			if ( ! $answer['ok'] ) {
				return $answer;
			}
			$made[] = (string) $answer['rule_key'];
		}
		return Answer::ok(
			array(
				'entry_key'     => $entry->entry_key,
				'name'          => $entry->canonical_name,
				'rules'         => $made,
				'near_spelling' => count( $made ) > 1,
			)
		);
	}

	/**
	 * The usual rules for several entries with one press, each exactly as it would be alone.
	 *
	 * @param string[] $entry_keys At most MOST_AT_ONCE; the rest is left for the next press.
	 * @return array<string,mixed> Adds made (entry key => the rule keys) and refused (entry key => why).
	 */
	public function make_usual_many( array $entry_keys ): array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$keys = array_slice( array_values( array_unique( array_filter( array_map( static fn( $key ): string => strtolower( trim( (string) $key ) ), $entry_keys ) ) ) ), 0, self::MOST_AT_ONCE );
		if ( ! $keys ) {
			return Answer::error( Answer::INVALID, 'No entry was named.' );
		}
		$made    = array();
		$refused = array();
		foreach ( $keys as $key ) {
			$answer = $this->make_usual( $key );
			if ( $answer['ok'] ) {
				$made[ $key ] = $answer['rules'];
			} else {
				$refused[ $key ] = Answer::first_message( $answer );
			}
		}
		return Answer::ok(
			array(
				'made'    => $made,
				'refused' => $refused,
			)
		);
	}

	/**
	 * Which entries have a rule in use, and whether one of them is validated.
	 *
	 * @return array<string,bool> Entry key => true when at least one of its rules is validated,
	 *         false when all are drafts. An entry with no draft and no validated rule is not in the list.
	 */
	public function in_use_by_entry(): array {
		$out = array();
		foreach ( $this->rules->current( array( Rule::DRAFT, Rule::VALIDATED ) ) as $rule ) {
			$out[ $rule->entry_key ] = ( $out[ $rule->entry_key ] ?? false ) || $rule->is_validated();
		}
		return $out;
	}

	/** @return Rule|array<string,mixed> The rule's newest version, or the answer that says why not. */
	private function changeable( string $rule_key ): Rule|array {
		if ( ! current_user_can( self::RIGHT ) ) {
			return self::not_allowed();
		}
		$rule = $this->rules->find_current( strtolower( trim( $rule_key ) ) );
		return $rule ?? Answer::error( Answer::NOT_FOUND, sprintf( 'There is no rule with the key %s.', $rule_key ) );
	}

	/** @return array<string,mixed> */
	private static function not_allowed(): array {
		return Answer::error( Answer::NOT_ALLOWED, 'You may not change classification rules.' );
	}
}
