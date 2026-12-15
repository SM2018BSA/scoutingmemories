<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything a scan reads from one memory.
 *
 * One job: carry the contract's document together with the two things the reports need
 * that the document does not hold: the names of the memory's terms, and the memory's own
 * State, Council, Camp, Lodge and year settings (the second copy the site keeps of them).
 * "filed" holds each term with its slug and the name it is counted under, for the coverage
 * numbers.
 */
final class MemoryRecord {

	/**
	 * @param array<string,string[]> $term_names Taxonomy name => term names.
	 * @param array<string,string[]> $settings   Taxonomy name => the values of the memory's setting of the same name.
	 * @param string                 $status     The memory's state: publish, private, pending, draft or future.
	 * @param array<string,array<int,array{slug:string,name:string,name_key:string}>> $filed Taxonomy name => the memory's terms ("none" left out).
	 */
	public function __construct(
		public readonly Document $document,
		public readonly array $term_names,
		public readonly array $settings,
		public readonly string $status,
		public readonly array $filed = array()
	) {}

	/** The same memory with its PDF pages added. */
	public function with_ocr_pages( array $pages ): self {
		$document = $this->document;
		return new self(
			new Document(
				$document->post_id,
				$document->title,
				$document->excerpt,
				$document->content,
				$document->subject,
				$document->terms,
				$document->places,
				$document->years,
				$pages ? $pages : null,
				$document->is_public
			),
			$this->term_names,
			$this->settings,
			$this->status,
			$this->filed
		);
	}
}
