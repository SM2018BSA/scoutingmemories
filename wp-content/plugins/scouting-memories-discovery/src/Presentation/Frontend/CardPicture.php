<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A card's picture, taken from a file that is really there.
 *
 * One job: the <img> of a media library picture at about the card's size. When every
 * resized copy is on the disk (the live site) it is WordPress's own markup. When copies
 * are missing (a site whose uploads folder is only partly copied) it picks, in this
 * order: the wanted size, the next larger sizes, the full picture, the original file as
 * it was uploaded, then the smaller sizes. When no file of the picture is on the disk it
 * answers '' and the card shows its letter tile: never a broken picture.
 */
final class CardPicture {

	public const SIZE = 'medium_large';

	public function markup( int $attachment_id, string $classes ): string {
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return '';
		}
		$files = $this->files( $attachment_id );
		if ( ! $files ) {
			return '';
		}
		$missing = array_filter( $files, static fn( array $file ): bool => ! $file['there'] );
		if ( ! $missing ) {
			return (string) wp_get_attachment_image(
				$attachment_id,
				self::SIZE,
				false,
				array(
					'class'   => $classes,
					'loading' => 'lazy',
				)
			);
		}
		foreach ( $this->in_order( $files ) as $file ) {
			if ( ! $file['there'] ) {
				continue;
			}
			$width  = (int) $file['width'];
			$height = (int) $file['height'];
			if ( $width <= 0 || $height <= 0 ) {
				$measured = wp_getimagesize( $file['path'] );
				$width    = (int) ( $measured[0] ?? 0 );
				$height   = (int) ( $measured[1] ?? 0 );
			}
			return sprintf(
				'<img src="%1$s" alt="%2$s" class="%3$s"%4$s loading="lazy" decoding="async" />',
				esc_url( $file['url'] ),
				esc_attr( trim( wp_strip_all_tags( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) ) ),
				esc_attr( $classes ),
				$width > 0 && $height > 0 ? sprintf( ' width="%d" height="%d"', $width, $height ) : ''
			);
		}
		return '';
	}

	/**
	 * Every file the picture can have, by name of size ("full" and "original" included).
	 *
	 * @return array<string,array{path:string,url:string,width:int,height:int,there:bool}>
	 */
	private function files( int $attachment_id ): array {
		$full_path = (string) get_attached_file( $attachment_id );
		$full_url  = (string) wp_get_attachment_url( $attachment_id );
		if ( '' === $full_path || '' === $full_url ) {
			return array();
		}
		$meta   = wp_get_attachment_metadata( $attachment_id );
		$meta   = is_array( $meta ) ? $meta : array();
		$folder = trailingslashit( dirname( $full_path ) );
		$base   = trailingslashit( dirname( $full_url ) );
		$files  = array();
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $name => $size ) {
			$file = wp_basename( (string) ( $size['file'] ?? '' ) );
			if ( '' !== $file ) {
				$files[ (string) $name ] = $this->file( $folder . $file, $base . $file, (int) ( $size['width'] ?? 0 ), (int) ( $size['height'] ?? 0 ) );
			}
		}
		$files['full'] = $this->file( $full_path, $full_url, (int) ( $meta['width'] ?? 0 ), (int) ( $meta['height'] ?? 0 ) );
		// The file as it was uploaded. WordPress names it in the picture's record; where the
		// record does not (older uploads), it is the full picture's name without "-scaled".
		$original = ! empty( $meta['original_image'] ) ? wp_basename( (string) $meta['original_image'] ) : (string) preg_replace( '/-scaled(\.[A-Za-z0-9]+)$/', '$1', wp_basename( $full_path ) );
		if ( '' !== $original && wp_basename( $full_path ) !== $original ) {
			$files['original'] = $this->file( $folder . $original, $base . $original, 0, 0 );
		}
		return $files;
	}

	/** @return array{path:string,url:string,width:int,height:int,there:bool} */
	private function file( string $path, string $url, int $width, int $height ): array {
		return array(
			'path'   => $path,
			'url'    => $url,
			'width'  => $width,
			'height' => $height,
			'there'  => is_file( $path ),
		);
	}

	/**
	 * The files in the order they are tried.
	 *
	 * @param array<string,array{path:string,url:string,width:int,height:int,there:bool}> $files
	 * @return array<int,array{path:string,url:string,width:int,height:int,there:bool}>
	 */
	private function in_order( array $files ): array {
		$wanted  = $files[ self::SIZE ] ?? null;
		$at      = $wanted ? $wanted['width'] : 768;
		$larger  = array();
		$smaller = array();
		foreach ( $files as $name => $file ) {
			if ( in_array( $name, array( self::SIZE, 'full', 'original' ), true ) ) {
				continue;
			}
			if ( $file['width'] >= $at ) {
				$larger[] = $file;
			} else {
				$smaller[] = $file;
			}
		}
		usort( $larger, static fn( array $a, array $b ): int => $a['width'] <=> $b['width'] );
		usort( $smaller, static fn( array $a, array $b ): int => $b['width'] <=> $a['width'] );
		return array_values( array_filter( array_merge( array( $wanted ), $larger, array( $files['full'] ?? null, $files['original'] ?? null ), $smaller ) ) );
	}
}
