<?php
namespace ScoutingMemories\Taxonomy\Domain\Document;

use ScoutingMemories\Taxonomy\Domain\Text\TokenizedText;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One piece of a memory's text: its title, its Subject field, its text, its excerpt, or one
 * page of one of its PDFs.
 *
 * One job: know which piece it is, and cut its text into words once, when first asked.
 */
final class FieldText {

	private ?TokenizedText $tokens = null;

	/**
	 * @param string   $field    'title', 'subject', 'content', 'excerpt' or 'ocr'.
	 * @param int|null $page     The page, for PDF text (from 1).
	 * @param int|null $document Which of the memory's PDFs, for PDF text (from 1).
	 */
	public function __construct(
		public readonly string $field,
		public readonly string $text,
		public readonly ?int $page = null,
		public readonly ?int $document = null
	) {}

	public function tokens(): TokenizedText {
		if ( null === $this->tokens ) {
			$this->tokens = Tokenizer::tokenize( $this->text );
		}
		return $this->tokens;
	}

	/** Whether a rule condition that names $wanted looks at this piece. The excerpt counts as text. */
	public function is( string $wanted ): bool {
		return 'any' === $wanted || $wanted === $this->field || ( 'content' === $wanted && 'excerpt' === $this->field );
	}
}
