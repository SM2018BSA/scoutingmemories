<?php
namespace ScoutingMemories\Taxonomy\Domain\Rule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks a rule before it is kept.
 *
 * One job: list, in plain words, what is wrong with a rule. An empty list means it may be
 * kept. A rule that could never match, or whose pattern cannot be read, is refused here so
 * the classifier never meets it.
 */
final class RuleValidator {

	public const KEY_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*\/[a-z0-9]+(-[a-z0-9]+)*$/';

	/** A rule is kept in one row; this many characters keep that row's statement far under 16,000. */
	public const MOST_LENGTH = 9000;

	/** A pattern is wrapped like this before it is used; the tilde inside it is escaped. */
	public static function pattern( string $value ): string {
		return '~' . str_replace( '~', '\~', $value ) . '~iu';
	}

	/** @return string[] What is wrong, one sentence each. */
	public static function errors( Rule $rule ): array {
		$errors = array();

		if ( ! preg_match( self::KEY_PATTERN, $rule->rule_key ) || strlen( $rule->rule_key ) > 190 ) {
			$errors[] = 'The rule key is the subject\'s key, a slash and a short name, for example national-jamboree-1937/names.';
		}
		if ( '' === $rule->entry_key ) {
			$errors[] = 'The rule must name the subject it files under.';
		}
		if ( ! $rule->positive_conditions() ) {
			$errors[] = 'The rule needs at least one condition under "all of these" or "any of these".';
		}
		if ( $rule->scoring['secondary_at'] > $rule->scoring['primary_at'] ) {
			$errors[] = 'The score for "secondary" cannot be higher than the score for "primary".';
		}

		foreach ( $rule->conditions as $group ) {
			foreach ( $group as $condition ) {
				$errors = array_merge( $errors, self::condition_errors( $condition ) );
			}
		}
		if ( strlen( (string) json_encode( $rule->to_array() ) ) > self::MOST_LENGTH ) {
			$errors[] = 'The rule is too long to keep. Give it fewer or shorter conditions, or split it into two rules.';
		}
		return array_values( array_unique( $errors ) );
	}

	/**
	 * @param array<string,mixed> $condition
	 * @return string[]
	 */
	private static function condition_errors( array $condition ): array {
		$type   = (string) $condition['type'];
		$values = (array) $condition['value'];

		if ( ! in_array( $type, Rule::TYPES, true ) ) {
			return array( 'A condition has a kind the classifier does not know: "' . $type . '".' );
		}

		switch ( $type ) {
			case 'alias_of_entry':
				// An empty value means "this rule's own subject".
				return array();

			case 'year_between':
				if ( $condition['from'] < 1 || $condition['to'] < $condition['from'] ) {
					return array( 'A year condition needs a first year and a last year, the last not before the first.' );
				}
				return array();

			case 'has_term':
				foreach ( $values as $value ) {
					if ( ! preg_match( '/^[a-z0-9_]+:[^:\s]+$/', $value ) ) {
						return array( 'A term condition is written taxonomy:slug, for example category:history, or taxonomy:* for any term of that taxonomy, for example camp:*.' );
					}
				}
				break;

			case 'place_is':
				foreach ( $values as $value ) {
					if ( ! preg_match( '/^sf:(lodge|camp|council|state):\d+$/', $value ) ) {
						return array( 'A place condition is written like sf:council:571.' );
					}
				}
				break;

			case 'regex':
				foreach ( $values as $value ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a pattern a person typed; a wrong one must not print a warning.
					if ( false === @preg_match( self::pattern( $value ), '' ) ) {
						return array( 'The pattern "' . $value . '" cannot be read.' );
					}
				}
				break;

			case 'near':
				if ( ! $condition['with'] ) {
					return array( 'A "near" condition needs the other words to look for.' );
				}
				break;
		}

		return $values ? array() : array( 'A "' . $type . '" condition needs something to look for.' );
	}
}
