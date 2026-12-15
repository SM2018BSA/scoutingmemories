<?php
namespace ScoutingMemories\Taxonomy\Domain\Rule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One classification rule (contract 5.3): "file a memory under this subject when…".
 *
 * One job: hold a rule, tidied into one exact shape, and hand it out in the contract's
 * shape. A rule never changes after it is made; every change is a new version.
 */
final class Rule {

	public const SCHEMA = 'sm-hds/rule/1';

	public const DRAFT     = 'draft';
	public const VALIDATED = 'validated';
	public const RETIRED   = 'retired';

	public const TYPES   = array( 'phrase', 'alias_of_entry', 'regex', 'near', 'fuzzy', 'has_term', 'year_between', 'place_is' );
	public const FIELDS  = array( 'any', 'title', 'subject', 'content', 'ocr' );
	public const REVIEWS = array( 'always', 'below_primary', 'never' );
	public const GROUPS  = array( 'all', 'any', 'none' );
	public const SCORING = array( 'base', 'title_bonus', 'subject_bonus', 'proximity_bonus', 'supporting_bonus', 'primary_at', 'secondary_at' );

	/**
	 * @param array{all:array<int,array<string,mixed>>,any:array<int,array<string,mixed>>,none:array<int,array<string,mixed>>} $conditions
	 * @param array<string,int> $scoring
	 */
	private function __construct(
		public readonly string $rule_key,
		public readonly string $entry_key,
		public readonly int $version,
		public readonly string $status,
		public readonly bool $auto_apply,
		public readonly array $conditions,
		public readonly array $scoring,
		public readonly string $review,
		public readonly int $id
	) {}

	/**
	 * @param array<string,mixed> $data    A rule in the contract's shape.
	 * @param array<string,int>   $scoring The scoring to use for any number the rule leaves out.
	 */
	public static function from_array( array $data, array $scoring = array() ): self {
		$conditions = array();
		foreach ( self::GROUPS as $group ) {
			$conditions[ $group ] = array();
			foreach ( (array) ( $data['conditions'][ $group ] ?? array() ) as $condition ) {
				if ( is_array( $condition ) ) {
					$conditions[ $group ][] = self::condition( $condition );
				}
			}
		}

		$numbers = array();
		foreach ( self::SCORING as $name ) {
			$numbers[ $name ] = max( 0, min( 100, (int) ( $data['scoring'][ $name ] ?? $scoring[ $name ] ?? 0 ) ) );
		}

		$status = (string) ( $data['status'] ?? self::DRAFT );
		$review = (string) ( $data['review'] ?? 'always' );

		return new self(
			strtolower( trim( (string) ( $data['rule_key'] ?? '' ) ) ),
			strtolower( trim( (string) ( $data['entry_key'] ?? '' ) ) ),
			max( 1, (int) ( $data['version'] ?? 1 ) ),
			in_array( $status, array( self::DRAFT, self::VALIDATED, self::RETIRED ), true ) ? $status : self::DRAFT,
			self::VALIDATED === $status && ! empty( $data['auto_apply'] ),
			$conditions,
			$numbers,
			in_array( $review, self::REVIEWS, true ) ? $review : 'always',
			(int) ( $data['id'] ?? 0 )
		);
	}

	/** @return array<string,mixed> The contract's shape, and nothing else. */
	public function to_array(): array {
		return array(
			'schema'     => self::SCHEMA,
			'rule_key'   => $this->rule_key,
			'entry_key'  => $this->entry_key,
			'version'    => $this->version,
			'status'     => $this->status,
			'auto_apply' => $this->auto_apply,
			'conditions' => $this->conditions,
			'scoring'    => $this->scoring,
			'review'     => $this->review,
		);
	}

	/** The same rule as another version, in another state. */
	public function with( int $version, string $status, bool $auto_apply ): self {
		return self::from_array(
			array(
				'version'    => $version,
				'status'     => $status,
				'auto_apply' => $auto_apply,
				'id'         => 0,
			) + $this->to_array()
		);
	}

	public function is_validated(): bool {
		return self::VALIDATED === $this->status;
	}

	/** @return array<int,array<string,mixed>> The conditions that can make the rule match (not the ruling-out ones). */
	public function positive_conditions(): array {
		return array_merge( $this->conditions['all'], $this->conditions['any'] );
	}

	/**
	 * One condition in its one exact shape.
	 *
	 * @param array<string,mixed> $condition
	 * @return array<string,mixed>
	 */
	private static function condition( array $condition ): array {
		$type  = (string) ( $condition['type'] ?? '' );
		$field = (string) ( $condition['field'] ?? 'any' );
		$tidy  = array(
			'type'  => $type,
			'field' => in_array( $field, self::FIELDS, true ) ? $field : 'any',
			'value' => self::values( $condition['value'] ?? '' ),
		);
		if ( 'near' === $type ) {
			$tidy['with']     = self::values( $condition['with'] ?? array() );
			$tidy['distance'] = max( 1, min( 50, (int) ( $condition['distance'] ?? 5 ) ) );
		}
		if ( 'fuzzy' === $type ) {
			$tidy['max_edits'] = 2 === (int) ( $condition['max_edits'] ?? 1 ) ? 2 : 1;
		}
		if ( 'year_between' === $type ) {
			$tidy['from'] = (int) ( $condition['from'] ?? 0 );
			$tidy['to']   = (int) ( $condition['to'] ?? 0 );
		}
		return $tidy;
	}

	/** @return string[] One or several values, trimmed, empty ones dropped. */
	private static function values( mixed $value ): array {
		$out = array();
		foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
			$one = is_scalar( $one ) ? trim( (string) $one ) : '';
			if ( '' !== $one ) {
				$out[] = $one;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
