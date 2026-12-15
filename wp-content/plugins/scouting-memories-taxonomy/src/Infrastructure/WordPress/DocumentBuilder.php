<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PdfTextAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PlaceIndexAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PlaceMatcherAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads one memory into the contract's "document" (5.1).
 *
 * One job: gather a memory's title, excerpt, text, Subject field, terms, places, years and
 * PDF text as they are, and mark whether the public may see it. It only reads: the memory,
 * its settings, its terms and its PDF text are never changed, and the document it makes is
 * stored nowhere.
 */
final class DocumentBuilder {

	private const SUBJECT_FIELD = 'meta_subject';
	private const ROLE_LIMIT    = '_members_access_role';

	/** What is read of a memory still being typed into a form: this much text, this many places of a kind. */
	private const MOST_TYPED_TEXT   = 20000;
	private const MOST_TYPED_PLACES = 20;

	/** Whether places named in the PDF text are looked for too (only worth its cost when a rule asks about places). */
	private bool $places_from_text = false;

	public function __construct(
		private PdfTextAdapter $pdf_text,
		private PlaceIndexAdapter $place_index,
		private PlaceMatcherAdapter $place_matcher
	) {}

	public function read_places_from_text( bool $on ): void {
		$this->places_from_text = $on;
	}

	/** @return array<string,mixed>|null A document in the contract's shape; null when the number is not a memory. */
	public function build( int $post_id, bool $with_ocr = true ): ?array {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || ! in_array( $post->post_status, Config::memory_statuses(), true ) ) {
			return null;
		}

		$terms  = array();
		$places = array();
		$years  = array(
			'start' => array(),
			'end'   => array(),
		);
		$kinds  = Config::place_taxonomies();
		$year   = array_flip( Config::year_taxonomies() );

		$filed = wp_get_object_terms( $post_id, get_object_taxonomies( 'post' ) );
		foreach ( is_array( $filed ) ? $filed : array() as $term ) {
			$terms[ $term->taxonomy ][] = (string) $term->slug;
			if ( isset( $kinds[ $term->taxonomy ] ) ) {
				$places[] = $this->place_index->place( $kinds[ $term->taxonomy ], (string) $term->name ) + array( 'source' => 'term' );
			}
			if ( isset( $year[ $term->taxonomy ] ) && preg_match( '/^(1[89]|20)\d\d$/', trim( (string) $term->name ) ) ) {
				$years[ $year[ $term->taxonomy ] ][] = (int) $term->name;
			}
		}
		ksort( $terms );
		foreach ( $terms as $taxonomy => $slugs ) {
			sort( $slugs );
			$terms[ $taxonomy ] = $slugs;
		}

		$document = array(
			'schema'       => Document::SCHEMA,
			'post_id'      => $post_id,
			'content_hash' => '',
			'title'        => (string) $post->post_title,
			'excerpt'      => self::words( (string) $post->post_excerpt ),
			'content'      => self::words( (string) $post->post_content ),
			'subject'      => self::subject( $post_id ),
			'terms'        => $terms,
			'places'       => $places,
			'years'        => array(
				'start' => $years['start'] ? min( $years['start'] ) : null,
				'end'   => $years['end'] ? max( $years['end'] ) : null,
			),
		);

		if ( $with_ocr ) {
			$pages = $this->pdf_pages( $post_id );
			if ( $pages ) {
				$document['ocr_pages'] = $pages;
				if ( $this->places_from_text ) {
					$document['places'] = array_merge( $document['places'], $this->place_matcher->places_in_text( $post_id ) );
				}
			}
		}

		$document['is_public'] = 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& ! get_post_meta( $post_id, self::ROLE_LIMIT, false );

		$document = (array) apply_filters( 'sm_taxonomy_document', $document, $post_id );

		$document['content_hash'] = Document::hash( $document );
		return $document;
	}

	/**
	 * A memory that is still being typed into a form, in the same shape: only what the person
	 * typed so far. It has no number, no terms and no PDF text, and it is never public.
	 *
	 * Everything is cut to a length a form field can sensibly hold, so a long paste cannot make
	 * the reading slow.
	 *
	 * @param array<string,mixed> $typed title, content, excerpt, subject (strings), year_start,
	 *                                   year_end (years), places (kind => the tags picked).
	 * @return array<string,mixed> A document in the contract's shape.
	 */
	public function build_typed( array $typed ): array {
		$text = static fn( string $key, int $most ): string => mb_substr( is_scalar( $typed[ $key ] ?? '' ) ? (string) ( $typed[ $key ] ?? '' ) : '', 0, $most, 'UTF-8' );
		$year = static function ( string $key ) use ( $typed ): ?int {
			$value = is_scalar( $typed[ $key ] ?? '' ) ? trim( (string) ( $typed[ $key ] ?? '' ) ) : '';
			return preg_match( '/^(1[89]|20)\d\d$/', $value ) ? (int) $value : null;
		};

		$places = array();
		$kinds  = array_flip( Config::place_taxonomies() );
		foreach ( is_array( $typed['places'] ?? null ) ? $typed['places'] : array() as $kind => $tags ) {
			if ( ! isset( $kinds[ $kind ] ) ) {
				continue;
			}
			foreach ( array_slice( (array) $tags, 0, self::MOST_TYPED_PLACES ) as $tag ) {
				$tag = is_scalar( $tag ) ? trim( (string) $tag ) : '';
				if ( '' !== $tag && strlen( $tag ) <= 190 ) {
					$places[] = $this->place_index->place( (string) $kind, $tag ) + array( 'source' => 'form' );
				}
			}
		}

		$subject  = array_values( array_filter( array_map( 'trim', explode( ';', $text( 'subject', 500 ) ) ), static fn( string $part ): bool => '' !== $part ) );
		$document = array(
			'schema'       => Document::SCHEMA,
			'post_id'      => 0,
			'content_hash' => '',
			'title'        => trim( wp_strip_all_tags( $text( 'title', 300 ) ) ),
			'excerpt'      => self::words( $text( 'excerpt', 2000 ) ),
			'content'      => self::words( $text( 'content', self::MOST_TYPED_TEXT ) ),
			'subject'      => $subject,
			'terms'        => array(),
			'places'       => $places,
			'years'        => array(
				'start' => $year( 'year_start' ),
				'end'   => $year( 'year_end' ),
			),
			'is_public'    => false,
		);

		$document['content_hash'] = Document::hash( $document );
		return $document;
	}

	/**
	 * The words a person reads: no HTML tags and no shortcodes. A shortcode such as
	 * [pdf-embedder url="…"] holds a file's address, not something the memory says.
	 */
	private static function words( string $text ): string {
		$text = strip_shortcodes( $text );
		$text = (string) preg_replace( '/\[[a-z][a-z0-9_-]*\s+[^\]]*=[^\]]*\]|\[\/[a-z][a-z0-9_-]*\]/i', ' ', $text );
		return trim( wp_strip_all_tags( $text ) );
	}

	/** @return string[] The Subject field, split on ";" and trimmed. */
	private static function subject( int $post_id ): array {
		$value = get_post_meta( $post_id, self::SUBJECT_FIELD, true );
		$parts = is_scalar( $value ) ? explode( ';', (string) $value ) : array();
		return array_values( array_filter( array_map( 'trim', $parts ), static fn( string $part ): bool => '' !== $part ) );
	}

	/** @return array<int,array<string,mixed>> The read pages that hold words, PDF by PDF. */
	private function pdf_pages( int $post_id ): array {
		$out = array();
		foreach ( $this->pdf_text->documents( $post_id ) as $index => $pdf ) {
			foreach ( $pdf['pages'] as $number => $text ) {
				$text = (string) $text;
				if ( '' === trim( $text ) ) {
					continue;
				}
				// doc_key says which PDF the page belongs to (contract 5.1); it is '' when the
				// reader could not name the PDF. "document" counts the memory's PDFs from 1.
				$out[] = array(
					'doc_key'  => (string) $pdf['doc_key'],
					'page'     => (int) $number,
					'text'     => $text,
					'document' => $index + 1,
				);
			}
		}
		return $out;
	}
}
