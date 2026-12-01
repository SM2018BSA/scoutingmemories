<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The small picture that stands for a memory: its PDF's cover, or its first photo.
 *
 * One job: post in, picture address out. When a PDF is added to the Media Library, WordPress
 * itself makes pictures of its first page (the PDF's "preview" sizes). This finds the first
 * PDF a post shows, finds that PDF in the Media Library, and gives the address of its small
 * preview picture. A memory without a PDF (a photograph, a patch) gives the small size of
 * the first picture in its content. '' when there is neither: nothing is made here and no
 * PDF is opened.
 *
 * The site's files live in outside storage (the WP-Stateless plugin); the address there is
 * kept with the attachment and is used when present.
 */
final class CoverPicture {

	private const SHORTCODE = 'pdf-embedder';
	private const SIZE      = 'thumbnail';

	/** The answer for a post is remembered under this name plus the post's ID, for a month. */
	private const REMEMBERED = 'sm_core_cover_';

	public function register(): void {
		// A memory that is edited may show another PDF or photo: look again next time.
		add_action( 'save_post', [ $this, 'forget' ] );
		add_action( 'deleted_post', [ $this, 'forget' ] );
	}

	/**
	 * @param int $post_id The post that changed.
	 */
	public function forget( $post_id ): void {
		delete_transient( self::REMEMBERED . (int) $post_id );
	}

	public function url_for( int $post_id ): string {
		// Finding a PDF in the Media Library takes a tenth of a second on a slow server, and a
		// list of suggestions asks for a dozen at once: each answer is kept (Transients API).
		$url = get_transient( self::REMEMBERED . $post_id );
		if ( is_string( $url ) ) {
			return $url;
		}

		$pdf = $this->first_pdf_of( $post_id );
		$url = '' !== $pdf ? $this->preview_of( $this->attachment_for( $pdf ) ) : $this->first_photo_of( $post_id );

		set_transient( self::REMEMBERED . $post_id, $url, MONTH_IN_SECONDS );
		return $url;
	}

	/**
	 * The address of the first PDF the post's content shows, or ''.
	 */
	private function first_pdf_of( int $post_id ): string {
		$content = (string) get_post_field( 'post_content', $post_id );
		if ( ! str_contains( $content, '[' . self::SHORTCODE ) ) {
			return '';
		}
		if ( ! preg_match( '/' . get_shortcode_regex( [ self::SHORTCODE ] ) . '/', $content, $found ) ) {
			return '';
		}
		$settings = shortcode_parse_atts( $found[3] );
		return is_array( $settings ) && ! empty( $settings['url'] ) ? (string) $settings['url'] : '';
	}

	/**
	 * The small size of the first picture in the post's content, or ''.
	 */
	private function first_photo_of( int $post_id ): string {
		$tags = new \WP_HTML_Tag_Processor( (string) get_post_field( 'post_content', $post_id ) );
		if ( ! $tags->next_tag( 'IMG' ) ) {
			return '';
		}
		// WordPress marks a picture from the Media Library with the class wp-image-<its number>.
		if ( preg_match( '/(?:^|\s)wp-image-(\d+)(?:\s|$)/', (string) $tags->get_attribute( 'class' ), $found ) ) {
			$small = $this->preview_of( (int) $found[1] );
			if ( '' !== $small ) {
				return $small;
			}
		}
		$address = (string) $tags->get_attribute( 'src' );
		return '' !== $address ? set_url_scheme( $address, 'https' ) : '';
	}

	/**
	 * The Media Library entry of the PDF at that address, or 0.
	 */
	private function attachment_for( string $pdf_url ): int {
		$path = ltrim( (string) wp_parse_url( $pdf_url, PHP_URL_PATH ), '/' );
		if ( '' === $path ) {
			return 0;
		}
		// WordPress keeps a file as "2019/01/name.pdf" or, for some uploads, as "name.pdf".
		$found = get_posts(
			[
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => 'application/pdf',
				'fields'                 => 'ids',
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => '_wp_attached_file',
						'value'   => array_unique( [ $path, wp_basename( $path ) ] ),
						'compare' => 'IN',
					],
				],
			]
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * The address of a Media Library entry's small picture (for a PDF: its preview), or ''
	 * when it has none.
	 */
	private function preview_of( int $attachment_id ): string {
		if ( ! $attachment_id ) {
			return '';
		}
		$details = wp_get_attachment_metadata( $attachment_id );
		if ( empty( $details['sizes'][ self::SIZE ] ) ) {
			return '';
		}
		// In outside storage: the address kept by WP-Stateless.
		$stored = get_post_meta( $attachment_id, 'sm_cloud', true );
		if ( is_array( $stored ) && ! empty( $stored['sizes'][ self::SIZE ]['fileLink'] ) ) {
			return set_url_scheme( (string) $stored['sizes'][ self::SIZE ]['fileLink'], 'https' );
		}
		$picture = wp_get_attachment_image_url( $attachment_id, self::SIZE );
		return $picture ? (string) $picture : '';
	}
}
