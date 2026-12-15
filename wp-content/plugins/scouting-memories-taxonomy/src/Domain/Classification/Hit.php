<?php
namespace ScoutingMemories\Taxonomy\Domain\Classification;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One place in a memory where something looked for was found.
 *
 * One job: remember where. $field is the number of the memory's piece of text (see
 * Document::fields()); the words are counted inside that piece; the bytes are positions in
 * that piece's original text.
 */
final class Hit {

	public const EXACT = 'exact';
	public const FUZZY = 'fuzzy';
	public const REGEX = 'regex';
	public const NEAR  = 'near';

	public function __construct(
		public readonly int $field,
		public readonly int $first_word,
		public readonly int $last_word,
		public readonly int $start,
		public readonly int $end,
		public readonly string $kind = self::EXACT,
		public readonly bool $other_number = false
	) {}

	/** The same find, marked as made through a name's plural or singular and not the name as typed. */
	public function as_other_number(): self {
		return new self( $this->field, $this->first_word, $this->last_word, $this->start, $this->end, $this->kind, true );
	}

	/** How many words lie between this find and another in the same piece of text (0 when they touch or overlap). */
	public function gap_to( Hit $other ): int {
		if ( $other->first_word > $this->last_word ) {
			return $other->first_word - $this->last_word - 1;
		}
		if ( $this->first_word > $other->last_word ) {
			return $this->first_word - $other->last_word - 1;
		}
		return 0;
	}

	public function overlaps( Hit $other ): bool {
		return $this->field === $other->field && $this->first_word <= $other->last_word && $other->first_word <= $this->last_word;
	}

	/** True when this find lies wholly inside a longer find in the same piece of text. */
	public function inside( Hit $other ): bool {
		return $this->field === $other->field
			&& $this->first_word >= $other->first_word
			&& $this->last_word <= $other->last_word
			&& ( $this->last_word - $this->first_word ) < ( $other->last_word - $other->first_word );
	}

	public function key(): string {
		return $this->field . ':' . $this->start . ':' . $this->end;
	}
}
