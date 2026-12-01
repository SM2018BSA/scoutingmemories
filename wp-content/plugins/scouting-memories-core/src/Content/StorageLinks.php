<?php
namespace ScoutingMemories\Core\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Addresses of the site's stored files (pictures, PDFs, spreadsheets) are right on the page.
 *
 * One job. The files live in outside storage (storage.scoutingmemories.org, the WP-Stateless
 * plugin). Two things went wrong with their addresses:
 *
 * 1. Memories were saved with `http://` addresses, but the pages are `https://`: a browser
 *    calls that mixed content and may block the picture or warn about the page. Every address
 *    on a storage host is sent out as `https://` (the storage answers on both).
 * 2. WordPress adds a `srcset` to a picture (the same picture in other sizes, for small and
 *    sharp screens) and builds those addresses from the site's own uploads folder. When the
 *    picture itself is somewhere else (in storage) the browser is sent to a file that is not
 *    there. A `srcset` that offers sizes from another host than the picture's own is left
 *    out, so the picture's own address is used.
 *
 * Nothing stored is changed: posts and attachments keep what they hold, and the addresses are
 * put right as WordPress hands them out, through its own filters.
 */
final class StorageLinks {

	/** The storage host when WP-Stateless does not name one. */
	private const DEFAULT_HOST = 'storage.scoutingmemories.org';

	/** Attributes that hold one address. */
	private const ADDRESS_ATTRIBUTES = [ 'src', 'href', 'poster' ];

	/** @var string[]|null Lower-case host names, found once per request. */
	private ?array $hosts = null;

	public function register(): void {
		// After WordPress has run shortcodes (11) and added srcset to pictures (12).
		add_filter( 'the_content', [ $this, 'in_content' ], 20 );
		// After WP-Stateless, where it is switched on, has put in the storage addresses.
		add_filter( 'wp_get_attachment_url', [ $this, 'secure' ], 99 );
		add_filter( 'wp_get_attachment_image_src', [ $this, 'in_image_src' ], 99 );
		add_filter( 'wp_calculate_image_srcset', [ $this, 'in_srcset' ], 99, 3 );
	}

	/**
	 * An address on a storage host, as https. Any other address comes back untouched.
	 *
	 * @param mixed $url The address.
	 * @return mixed
	 */
	public function secure( $url ) {
		if ( ! is_string( $url ) || 0 !== stripos( $url, 'http://' ) || ! $this->is_stored( $url ) ) {
			return $url;
		}
		return set_url_scheme( $url, 'https' );
	}

	/**
	 * The pictures, links and players in a post's content.
	 *
	 * @param string $content The content, as HTML.
	 * @return string
	 */
	public function in_content( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, 'http://' ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag() ) {
			foreach ( self::ADDRESS_ATTRIBUTES as $attribute ) {
				$address = $tags->get_attribute( $attribute );
				if ( is_string( $address ) && $this->secure( $address ) !== $address ) {
					$tags->set_attribute( $attribute, $this->secure( $address ) );
				}
			}
			// A picture's other sizes, written into the post by hand or by an old editor.
			$sizes = $tags->get_attribute( 'srcset' );
			if ( is_string( $sizes ) && false !== stripos( $sizes, 'http://' ) ) {
				$tags->set_attribute( 'srcset', implode( ', ', array_map( [ $this, 'secure_candidate' ], explode( ',', $sizes ) ) ) );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * What wp_get_attachment_image_src() answers: address, width, height, resized.
	 *
	 * @param array|false $image The answer.
	 * @return array|false
	 */
	public function in_image_src( $image ) {
		if ( is_array( $image ) && isset( $image[0] ) ) {
			$image[0] = $this->secure( $image[0] );
		}
		return $image;
	}

	/**
	 * The other sizes WordPress worked out for a picture.
	 *
	 * @param array|false $sources   Width or density => [ 'url' => ..., ... ].
	 * @param array       $size_array Unused.
	 * @param string      $image_src The picture's own address.
	 * @return array|false False: no srcset, the picture's own address is used.
	 */
	public function in_srcset( $sources, $size_array, $image_src ) {
		if ( ! is_array( $sources ) ) {
			return $sources;
		}
		$picture_host = is_string( $image_src ) ? $this->host_of( $image_src ) : '';
		foreach ( $sources as $key => $source ) {
			if ( empty( $source['url'] ) || ! is_string( $source['url'] ) ) {
				continue;
			}
			if ( '' !== $picture_host && $this->host_of( $source['url'] ) !== $picture_host ) {
				return false; // this size is offered from another place than the picture itself
			}
			$sources[ $key ]['url'] = $this->secure( $source['url'] );
		}
		return $sources;
	}

	/**
	 * One entry of a srcset attribute: "address 300w".
	 */
	private function secure_candidate( string $candidate ): string {
		$parts = preg_split( '/\s+/', trim( $candidate ), 2 );
		if ( empty( $parts[0] ) ) {
			return trim( $candidate );
		}
		$parts[0] = $this->secure( $parts[0] );
		return implode( ' ', $parts );
	}

	private function is_stored( string $url ): bool {
		return in_array( $this->host_of( $url ), $this->hosts(), true );
	}

	/**
	 * The host name in an address, lower case, or '' when it has none.
	 */
	private function host_of( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * The storage hosts: the one WP-Stateless is set to use, and the site's known one.
	 *
	 * @return string[]
	 */
	private function hosts(): array {
		if ( null === $this->hosts ) {
			$hosts  = [ self::DEFAULT_HOST ];
			$custom = get_option( 'sm_custom_domain' );
			if ( is_string( $custom ) && '' !== trim( $custom ) ) {
				// Kept there with or without "https://" in front.
				$custom  = trim( $custom );
				$hosts[] = (string) wp_parse_url( str_contains( $custom, '://' ) ? $custom : 'https://' . $custom, PHP_URL_HOST );
			}
			/**
			 * The host names the site's files are stored on.
			 *
			 * @param string[] $hosts Host names.
			 */
			$hosts       = (array) apply_filters( 'sm_core_storage_hosts', $hosts );
			$this->hosts = array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'strval', $hosts ) ) ) ) );
		}
		return $this->hosts;
	}
}
