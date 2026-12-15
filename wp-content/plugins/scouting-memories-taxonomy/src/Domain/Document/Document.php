<?php
namespace ScoutingMemories\Taxonomy\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the classifier is given about one memory (contract 5.1).
 *
 * One job: hold a memory's words and facts as they were read, and hand out its pieces of
 * text. It holds a copy for the length of one classification only; nothing here is stored,
 * and the memory itself is never touched.
 */
final class Document {

	public const SCHEMA = 'sm-hds/document/1';

	/** The Subject field's values are joined like this, so a position in it means the same everywhere. */
	public const SUBJECT_JOIN = '; ';

	/** @var FieldText[]|null */
	private ?array $fields = null;

	/** @param array<string,mixed> $data */
	private function __construct( private array $data ) {}

	/** @param array<string,mixed> $data A document in the contract's shape. */
	public static function from_array( array $data ): self {
		return new self( $data );
	}

	/**
	 * The fingerprint of a document: sha1 of everything in it, in the contract's order.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function hash( array $data ): string {
		$parts = array();
		foreach ( array( 'title', 'excerpt', 'content', 'subject', 'terms', 'places', 'years', 'ocr_pages', 'is_public' ) as $name ) {
			if ( array_key_exists( $name, $data ) ) {
				$parts[] = array( $name, $data[ $name ] );
			}
		}
		return sha1( (string) json_encode( $parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR ) );
	}

	public function post_id(): int {
		return (int) ( $this->data['post_id'] ?? 0 );
	}

	public function content_hash(): string {
		return (string) ( $this->data['content_hash'] ?? '' );
	}

	/** @return array<string,string[]> Taxonomy => slugs. */
	public function terms(): array {
		return (array) ( $this->data['terms'] ?? array() );
	}

	/** @return string[] The places' references, for example sf:council:571. */
	public function place_refs(): array {
		$refs = array();
		foreach ( (array) ( $this->data['places'] ?? array() ) as $place ) {
			if ( is_array( $place ) && '' !== (string) ( $place['ref'] ?? '' ) ) {
				$refs[] = (string) $place['ref'];
			}
		}
		return $refs;
	}

	public function year_start(): ?int {
		$year = $this->data['years']['start'] ?? null;
		return null === $year ? null : (int) $year;
	}

	public function year_end(): ?int {
		$year = $this->data['years']['end'] ?? null;
		return null === $year ? null : (int) $year;
	}

	/**
	 * The memory's pieces of text, in the order evidence is shown: title, Subject field,
	 * text, excerpt, then the PDF pages.
	 *
	 * @return FieldText[]
	 */
	public function fields(): array {
		if ( null !== $this->fields ) {
			return $this->fields;
		}
		$fields  = array();
		$subject = implode( self::SUBJECT_JOIN, array_map( 'strval', (array) ( $this->data['subject'] ?? array() ) ) );

		foreach ( array(
			'title'   => (string) ( $this->data['title'] ?? '' ),
			'subject' => $subject,
			'content' => (string) ( $this->data['content'] ?? '' ),
			'excerpt' => (string) ( $this->data['excerpt'] ?? '' ),
		) as $field => $text ) {
			if ( '' !== trim( $text ) ) {
				$fields[] = new FieldText( $field, $text );
			}
		}
		foreach ( (array) ( $this->data['ocr_pages'] ?? array() ) as $page ) {
			if ( is_array( $page ) && '' !== trim( (string) ( $page['text'] ?? '' ) ) ) {
				$fields[] = new FieldText( 'ocr', (string) $page['text'], (int) ( $page['page'] ?? 0 ), isset( $page['document'] ) ? (int) $page['document'] : null );
			}
		}
		$this->fields = $fields;
		return $fields;
	}
}
