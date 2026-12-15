<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One memory as a scanner is given it: the shape "sm-hds/document/1" of the shared contract
 * (section 5.1).
 *
 * One job: hold what was read from a memory, hand it over as the contract's plain array,
 * and work out its fingerprint (content_hash). It is a copy made for reading; the memory
 * itself is never changed.
 */
final class Document {

	public const SCHEMA = 'sm-hds/document/1';

	/**
	 * @param string[]                                              $subject   The Subject field split on ";" and trimmed.
	 * @param array<string,string[]>                                $terms     Taxonomy name => slugs.
	 * @param array<int,array{kind:string,ref:string,name:string}>  $places    Lodge, camp, council and state links.
	 * @param array{start:?int,end:?int}                            $years     First and last year.
	 * @param array<int,array{doc_key:string,page:int,text:string}>|null $ocr_pages Read PDF pages, each with the key of its PDF; null when there is no PDF text or it was not asked for.
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly string $title,
		public readonly string $excerpt,
		public readonly string $content,
		public readonly array $subject,
		public readonly array $terms,
		public readonly array $places,
		public readonly array $years,
		public readonly ?array $ocr_pages,
		public readonly bool $is_public
	) {}

	/**
	 * The fingerprint: sha1 of everything the contract lists after content_hash, in that
	 * order, written as JSON. It changes when the title, text, Subject field, terms, places,
	 * years, PDF text or public state changes.
	 */
	public function content_hash(): string {
		$parts = array(
			$this->title,
			$this->excerpt,
			$this->content,
			$this->subject,
			$this->terms,
			$this->places,
			$this->years,
		);
		if ( null !== $this->ocr_pages ) {
			$parts[] = $this->ocr_pages;
		}
		$parts[] = $this->is_public;

		return sha1( (string) json_encode( $parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE ) );
	}

	public function has_ocr(): bool {
		return ! empty( $this->ocr_pages );
	}

	/** @return array<string,mixed> The contract's array (section 5.1). */
	public function to_array(): array {
		$out = array(
			'schema'       => self::SCHEMA,
			'post_id'      => $this->post_id,
			'content_hash' => $this->content_hash(),
			'title'        => $this->title,
			'excerpt'      => $this->excerpt,
			'content'      => $this->content,
			'subject'      => $this->subject,
			'terms'        => $this->terms,
			'places'       => $this->places,
			'years'        => $this->years,
		);
		if ( null !== $this->ocr_pages ) {
			$out['ocr_pages'] = $this->ocr_pages;
		}
		$out['is_public'] = $this->is_public;
		return $out;
	}
}
