<?php
namespace ScoutingMemories\Taxonomy\Domain\Dictionary;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One subject in the historical dictionary (contract 5.2).
 *
 * One job: hold the facts about a subject and hand them out in the contract's shape. It
 * never changes after it is made; a correction makes a new one.
 */
final class Entry {

	public const SCHEMA   = 'sm-hds/dictionary-entry/1';
	public const TAXONOMY = 'sm_subject';

	public const CANDIDATE  = 'candidate';
	public const APPROVED   = 'approved';
	public const DEPRECATED = 'deprecated';

	public const UNVERIFIED = 'unverified';
	public const VERIFIED   = 'verified';

	/** The kinds of extra word kept with an entry, and the contract's name for each list. */
	public const WORD_KINDS = array(
		'alias'       => 'aliases',
		'ocr_variant' => 'ocr_variants',
		'supporting'  => 'supporting_terms',
		'exclusion'   => 'exclusion_terms',
	);

	/**
	 * @param string[]                 $aliases
	 * @param string[]                 $ocr_variants
	 * @param string[]                 $supporting_terms
	 * @param string[]                 $exclusion_terms
	 * @param array<int,array<string,string>> $places
	 * @param string[]                 $source_refs
	 */
	public function __construct(
		public readonly string $entry_key,
		public readonly string $domain,
		public readonly string $canonical_name,
		public readonly string $parent_entry_key = '',
		public readonly array $aliases = array(),
		public readonly array $ocr_variants = array(),
		public readonly array $supporting_terms = array(),
		public readonly array $exclusion_terms = array(),
		public readonly string $date_start = '',
		public readonly string $date_end = '',
		public readonly array $places = array(),
		public readonly array $source_refs = array(),
		public readonly string $verification_status = self::UNVERIFIED,
		public readonly string $status = self::CANDIDATE,
		public readonly int $id = 0,
		public readonly int $term_id = 0
	) {}

	/** @param array<string,mixed> $data An entry in the contract's shape (missing parts are left empty). */
	public static function from_array( array $data ): self {
		return new self(
			(string) ( $data['entry_key'] ?? '' ),
			(string) ( $data['domain'] ?? '' ),
			trim( (string) ( $data['canonical_name'] ?? '' ) ),
			(string) ( $data['parent_entry_key'] ?? '' ),
			self::strings( $data['aliases'] ?? array() ),
			self::strings( $data['ocr_variants'] ?? array() ),
			self::strings( $data['supporting_terms'] ?? array() ),
			self::strings( $data['exclusion_terms'] ?? array() ),
			(string) ( $data['date_start'] ?? '' ),
			(string) ( $data['date_end'] ?? '' ),
			self::places( $data['places'] ?? array() ),
			self::strings( $data['source_refs'] ?? array() ),
			(string) ( $data['verification_status'] ?? self::UNVERIFIED ),
			(string) ( $data['status'] ?? self::CANDIDATE ),
			(int) ( $data['id'] ?? 0 ),
			(int) ( $data['term_id'] ?? 0 )
		);
	}

	/** @return array<string,mixed> The contract's shape, and nothing else. */
	public function to_array(): array {
		return array(
			'schema'              => self::SCHEMA,
			'entry_key'           => $this->entry_key,
			'domain'              => $this->domain,
			'canonical_name'      => $this->canonical_name,
			'parent_entry_key'    => $this->parent_entry_key,
			'aliases'             => $this->aliases,
			'ocr_variants'        => $this->ocr_variants,
			'supporting_terms'    => $this->supporting_terms,
			'exclusion_terms'     => $this->exclusion_terms,
			'date_start'          => $this->date_start,
			'date_end'            => $this->date_end,
			'places'              => $this->places,
			'source_refs'         => $this->source_refs,
			'verification_status' => $this->verification_status,
			'status'              => $this->status,
			'taxonomy'            => self::TAXONOMY,
			'term_slug'           => $this->term_slug(),
		);
	}

	/** Only an approved entry has a term; its slug is the entry's key. */
	public function term_slug(): string {
		return self::APPROVED === $this->status ? $this->entry_key : '';
	}

	public function is_approved(): bool {
		return self::APPROVED === $this->status;
	}

	/** @return string[] Every spelling that means this subject: its name, other names and known PDF misspellings. */
	public function names(): array {
		return array_values( array_unique( array_filter( array_merge( array( $this->canonical_name ), $this->aliases, $this->ocr_variants ) ) ) );
	}

	public function year_start(): ?int {
		return self::year( $this->date_start );
	}

	public function year_end(): ?int {
		return self::year( '' !== $this->date_end ? $this->date_end : $this->date_start );
	}

	private static function year( string $date ): ?int {
		return preg_match( '/^(\d{4})/', $date, $found ) ? (int) $found[1] : null;
	}

	/** @return string[] */
	private static function strings( mixed $list ): array {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' !== $value ) {
				$out[ mb_strtolower( $value, 'UTF-8' ) ] = $value;
			}
		}
		return array_values( $out );
	}

	/** @return array<int,array{kind:string,ref:string,name:string}> */
	private static function places( mixed $list ): array {
		$out = array();
		foreach ( is_array( $list ) ? $list : array() as $place ) {
			if ( is_array( $place ) && '' !== trim( (string) ( $place['name'] ?? '' ) . (string) ( $place['ref'] ?? '' ) ) ) {
				$out[] = array(
					'kind' => (string) ( $place['kind'] ?? '' ),
					'ref'  => (string) ( $place['ref'] ?? '' ),
					'name' => trim( (string) ( $place['name'] ?? '' ) ),
				);
			}
		}
		return $out;
	}
}
