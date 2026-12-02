<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer wears Tailwind classes on the Tailwind theme.
 *
 * One job. The viewer plugin (Scouting PDF Embedder) prints its box, its bars of buttons, its
 * page list, its windows and the "Text of this document" section with Bootstrap class names
 * (`card`, `btn btn-outline-secondary`, `d-flex`, ...) and Bootstrap Icons. The Tailwind theme
 * has no Bootstrap, so the bars showed as bare words. Here every part the plugin prints gets
 * the Tailwind classes that give it the old look (ViewerClasses), and its pictures are drawn as
 * SVGs (ViewerIcons).
 *
 * The plugin hands over its HTML through two filters made for this: `scouting_pdf_viewer_html`
 * (one viewer) and `scouting_pdf_text_html` (the text section, and each page of text it fetches
 * later). Nothing stored is changed. The parts the plugin's script builds in the browser are
 * dressed by the script itself, from the same lists (ViewerScript).
 */
final class ViewerMarkup {

	private ViewerIcons $icons;

	public function __construct( ViewerIcons $icons ) {
		$this->icons = $icons;
	}

	public function register(): void {
		add_filter( 'scouting_pdf_viewer_html', [ $this, 'dress' ] );
		add_filter( 'scouting_pdf_text_html', [ $this, 'dress' ] );
	}

	/**
	 * @param string $html A viewer, or text of a document, as the plugin prints it.
	 * @return string
	 */
	public function dress( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $this->icons->draw( $html ) );
		while ( $tags->next_tag() ) {
			if ( 'SVG' === $tags->get_tag() || 'PATH' === $tags->get_tag() ) {
				continue; // a picture we drew
			}
			$this->dress_part( $tags );
		}
		return $tags->get_updated_html();
	}

	/**
	 * One part: its classes, and its hint.
	 */
	private function dress_part( \WP_HTML_Tag_Processor $tag ): void {
		$given   = $tag->get_attribute( 'class' );
		$classes = trim( ViewerClasses::swap( is_string( $given ) ? $given : '' ) . ' ' . ViewerClasses::for_mark( $this->mark_of( $tag ) ) );
		if ( '' === $classes ) {
			$tag->remove_attribute( 'class' );
		} else {
			$tag->set_attribute( 'class', $classes );
		}

		// The hint that explains a control was a Bootstrap tooltip; it is the browser's own now.
		$hint = $tag->get_attribute( 'data-bs-title' );
		if ( is_string( $hint ) && '' !== $hint ) {
			$tag->set_attribute( 'title', $hint );
		}
		$tag->remove_attribute( 'data-bs-title' );
		$tag->remove_attribute( 'data-bs-toggle' );
	}

	/**
	 * Which of the parts with extra classes this is: "viewer", "body", "text", or ''.
	 */
	private function mark_of( \WP_HTML_Tag_Processor $tag ): string {
		if ( null !== $tag->get_attribute( 'data-pdf-viewer' ) ) {
			return 'viewer';
		}
		if ( null !== $tag->get_attribute( 'data-pdf-text' ) ) {
			return 'text';
		}
		return 'body' === $tag->get_attribute( 'data-pdf-role' ) ? 'body' : '';
	}
}
