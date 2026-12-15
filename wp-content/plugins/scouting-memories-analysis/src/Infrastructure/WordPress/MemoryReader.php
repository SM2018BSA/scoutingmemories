<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Document\Document;
use ScoutingMemories\Analysis\Domain\Document\MemoryRecord;
use ScoutingMemories\Analysis\Domain\Document\PdfText;
use ScoutingMemories\Analysis\Domain\Document\PublicVisibility;
use ScoutingMemories\Analysis\Domain\Document\SubjectField;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads memories for a scan.
 *
 * One job: turn memories into documents (shared contract, section 5.1) with SELECT
 * statements only. It reads the title, text, excerpt, the Subject field, the terms, the
 * State, Council, Camp, Lodge and year settings, whether the memory is limited to a role,
 * and the PDF text. It never writes, and it keeps nothing in WordPress's own caches, so a
 * long scan stays small in memory.
 */
final class MemoryReader {

	public function __construct( private ScoutingFormsIndex $index ) {}

	/** How many memories a scan reads; with $with_pdf_text, only those that have PDF text. */
	public function total( bool $with_pdf_text = false ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- built from fixed parts and quoted values.
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->posts . ' p WHERE ' . $this->where( $with_pdf_text ) );
	}

	/**
	 * The next memories after a place marker, lowest number first.
	 *
	 * @return int[]
	 */
	public function next_ids( int $after_post_id, int $limit, bool $with_pdf_text = false ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$ids = $wpdb->get_col(
			'SELECT p.ID FROM ' . $wpdb->posts . ' p WHERE ' . $this->where( $with_pdf_text )
			. ' AND p.ID > ' . (int) $after_post_id . ' ORDER BY p.ID ASC LIMIT ' . max( 1, (int) $limit )
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Reads memories without their PDF text.
	 *
	 * @param int[] $post_ids 500 at most.
	 * @return array<int,MemoryRecord> By post number, in the order asked for.
	 */
	public function read( array $post_ids ): array {
		global $wpdb;
		$post_ids = array_slice( array_values( array_unique( array_map( 'intval', $post_ids ) ) ), 0, Sql::MAX_NUMBERS );
		if ( ! $post_ids ) {
			return array();
		}
		$list = implode( ',', $post_ids );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- the lists are whole numbers and quoted names.
		$posts = $wpdb->get_results(
			"SELECT ID, post_title, post_excerpt, post_content, post_status, post_password FROM {$wpdb->posts} WHERE ID IN ({$list})",
			OBJECT_K
		);

		$keys      = array_merge( array( Config::meta_key( 'subject' ), Config::meta_key( 'restriction' ) ), $this->compared_taxonomies() );
		$meta_rows = $wpdb->get_results(
			"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$list}) AND meta_key IN ("
			. implode( ',', array_map( array( Sql::class, 'quote' ), $keys ) ) . ') ORDER BY meta_id ASC'
		);

		$term_rows = $wpdb->get_results(
			"SELECT tr.object_id, tt.taxonomy, t.slug, t.name FROM {$wpdb->term_relationships} tr
			JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
			JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
			WHERE tr.object_id IN ({$list}) AND tt.taxonomy IN (" . implode( ',', array_map( array( Sql::class, 'quote' ), $this->taxonomies() ) ) . ')
			ORDER BY t.slug ASC'
		);
		// phpcs:enable

		$meta = array();
		foreach ( (array) $meta_rows as $row ) {
			$meta[ (int) $row->post_id ][ (string) $row->meta_key ][] = (string) $row->meta_value;
		}
		$slugs = array();
		$names = array();
		foreach ( (array) $term_rows as $row ) {
			$slugs[ (int) $row->object_id ][ (string) $row->taxonomy ][] = (string) $row->slug;
			$names[ (int) $row->object_id ][ (string) $row->taxonomy ][] = (string) $row->name;
		}

		$records = array();
		foreach ( $post_ids as $post_id ) {
			if ( isset( $posts[ $post_id ] ) ) {
				$records[ $post_id ] = $this->record( $posts[ $post_id ], $meta[ $post_id ] ?? array(), $slugs[ $post_id ] ?? array(), $names[ $post_id ] ?? array() );
			}
		}
		return $records;
	}

	/**
	 * The read PDF pages of one memory, PDF after PDF in stored order. Pages not read yet
	 * are left out. Each page carries the key of its PDF. One memory at a time, because one
	 * PDF's text can be a megabyte.
	 *
	 * @return array<int,array{doc_key:string,page:int,text:string}>
	 */
	public function ocr_pages( int $post_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$values = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC",
				$post_id,
				Config::meta_key( 'pdf_text' )
			)
		);
		$pages = array();
		foreach ( (array) $values as $value ) {
			$parsed = PdfText::parse( (string) $value );
			if ( $parsed ) {
				$pages = array_merge( $pages, $parsed['pages'] );
			}
		}
		return $pages;
	}

	/** @return string[] The configured taxonomies that exist on this site. */
	public function taxonomies(): array {
		return array_values( array_filter( array_keys( Config::taxonomy_labels() ), 'taxonomy_exists' ) );
	}

	/**
	 * The taxonomies the site also keeps as a setting of the memory, under the same name:
	 * State, Council, Camp, Lodge and the two years.
	 *
	 * @return string[]
	 */
	public function compared_taxonomies(): array {
		return array_values( array_intersect( array_merge( Config::place_kinds(), array_values( Config::year_taxonomies() ) ), $this->taxonomies() ) );
	}

	/** The WHERE words for "a memory", with the table known as p. */
	private function where( bool $with_pdf_text ): string {
		global $wpdb;
		$where = "p.post_type = 'post' AND p.post_status IN (" . implode( ',', array_map( array( Sql::class, 'quote' ), Config::post_statuses() ) ) . ')';
		if ( $with_pdf_text ) {
			$where .= " AND EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = " . Sql::quote( Config::meta_key( 'pdf_text' ) ) . ' )';
		}
		return $where;
	}

	/**
	 * @param object                 $post  One row of the posts table.
	 * @param array<string,string[]> $meta  Setting name => values.
	 * @param array<string,string[]> $slugs Taxonomy => term slugs.
	 * @param array<string,string[]> $names Taxonomy => term names.
	 */
	private function record( object $post, array $meta, array $slugs, array $names ): MemoryRecord {
		ksort( $slugs );

		$subject = array();
		foreach ( $meta[ Config::meta_key( 'subject' ) ] ?? array() as $line ) {
			$subject = array_merge( $subject, SubjectField::split( $line ) );
		}

		$limited   = ! empty( array_filter( $meta[ Config::meta_key( 'restriction' ) ] ?? array(), 'strlen' ) );
		$is_public = PublicVisibility::is_public( (string) $post->post_status, (string) $post->post_password, $limited );

		// "none" is what the forms store when a person chose nothing: not a value, not a term.
		$nothing = Config::no_value_words();
		$chosen  = static fn( string $value ): bool => ! isset( $nothing[ strtolower( trim( $value ) ) ] );
		$raw     = $names;
		foreach ( $names as $taxonomy => $list ) {
			$names[ $taxonomy ] = array_values( array_filter( $list, $chosen ) );
		}
		// A state is stored as its two letters or as the number of its record in the index
		// (New York is "NY" on some memories and "336" on others). Both are read as the letters.
		$state = fn( string $value ): string => ctype_digit( $value ) && '' !== $this->index->state_code( (int) $value ) ? $this->index->state_code( (int) $value ) : $value;
		if ( isset( $names['state'] ) ) {
			$names['state'] = array_values( array_unique( array_map( $state, $names['state'] ) ) );
		}

		// Each term with its slug and the name it is counted under. The two State terms of
		// one state are counted under the state's letters; every other term under its slug.
		$filed = array();
		foreach ( $raw as $taxonomy => $list ) {
			foreach ( $list as $position => $name ) {
				if ( ! $chosen( $name ) || ! isset( $slugs[ $taxonomy ][ $position ] ) ) {
					continue;
				}
				$filed[ $taxonomy ][] = array(
					'slug'     => $slugs[ $taxonomy ][ $position ],
					'name'     => $name,
					'name_key' => 'state' === $taxonomy ? strtoupper( $state( $name ) ) : $slugs[ $taxonomy ][ $position ],
				);
			}
		}

		$settings = array();
		foreach ( $this->compared_taxonomies() as $taxonomy ) {
			if ( ! isset( $meta[ $taxonomy ] ) ) {
				continue;
			}
			$values = array_values( array_filter( self::setting_values( $meta[ $taxonomy ] ), $chosen ) );
			if ( 'state' === $taxonomy ) {
				$values = array_values( array_unique( array_map( $state, $values ) ) );
			}
			$settings[ $taxonomy ] = $values;
		}

		$document = new Document(
			(int) $post->ID,
			self::plain( (string) $post->post_title ),
			self::plain( (string) $post->post_excerpt ),
			self::plain( (string) $post->post_content ),
			$subject,
			$slugs,
			$this->places( $names ),
			$this->years( $names ),
			null,
			$is_public
		);

		return new MemoryRecord( $document, $names, $settings, (string) $post->post_status, $filed );
	}

	/**
	 * @param array<string,string[]> $names Taxonomy => term names.
	 * @return array<int,array{kind:string,ref:string,name:string}>
	 */
	private function places( array $names ): array {
		if ( ! $this->index->is_available() ) {
			return array(); // Shared contract, section 13: without Scouting Forms, places are left out.
		}
		$places = array();
		foreach ( Config::place_kinds() as $kind ) {
			foreach ( $names[ $kind ] ?? array() as $name ) {
				$record   = $this->index->find( $kind, $name );
				$places[] = array(
					'kind' => $kind,
					'ref'  => $record['ref'] ?? '',
					'name' => $record['name'] ?? ScoutingFormsIndex::readable( $name ),
				);
			}
		}
		return $places;
	}

	/**
	 * @param array<string,string[]> $names Taxonomy => term names.
	 * @return array{start:?int,end:?int} The earliest start year and the latest end year.
	 */
	private function years( array $names ): array {
		$taxonomies = Config::year_taxonomies();
		$start      = array_filter( array_map( array( self::class, 'year' ), $names[ $taxonomies['start'] ] ?? array() ) );
		$end        = array_filter( array_map( array( self::class, 'year' ), $names[ $taxonomies['end'] ] ?? array() ) );
		return array(
			'start' => $start ? min( $start ) : null,
			'end'   => $end ? max( $end ) : null,
		);
	}

	private static function year( string $name ): ?int {
		return preg_match( '/^\d{4}$/', trim( $name ) ) ? (int) $name : null;
	}

	/**
	 * A setting's values. The site stores one as plain text or as a saved PHP list.
	 *
	 * @param string[] $stored
	 * @return string[]
	 */
	private static function setting_values( array $stored ): array {
		$values = array();
		foreach ( $stored as $value ) {
			$value = maybe_unserialize( $value );
			foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
				if ( is_scalar( $one ) && '' !== trim( (string) $one ) ) {
					$values[] = trim( (string) $one );
				}
			}
		}
		return $values;
	}

	/** A copy of typed text as plain words: no shortcodes, tags, entities or web addresses. Paragraphs stay apart. */
	private static function plain( string $text ): string {
		if ( '' === $text ) {
			return '';
		}
		$text = (string) preg_replace( '/\[[^\[\]]*\]/', ' ', $text );
		$text = (string) preg_replace( '#<(?:br|/p|/div|/li|/h[1-6]|/tr|/td|/th|/blockquote)\b[^>]*>#i', "\n\n", $text );
		$text = str_replace( '<', ' <', $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '#\b(?:https?://|www\.)\S+#i', ' ', $text );
		return trim( $text );
	}
}
