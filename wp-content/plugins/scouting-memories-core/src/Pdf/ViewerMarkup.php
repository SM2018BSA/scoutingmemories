<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer wears Tailwind classes on the Tailwind theme.
 *
 * One job. The viewer plugin (Scouting PDF Embedder) prints its box, its bar of buttons and its
 * reading area with Bootstrap class names (`card`, `btn btn-sm btn-outline-secondary`,
 * `d-flex`, ...) and Bootstrap Icons. The Tailwind theme has no Bootstrap, so the bar showed as
 * bare words. Here every part of a viewer found in a memory's content gets the Tailwind classes
 * that give it the old look, and its pictures are drawn as SVGs.
 *
 * The viewer plugin is not changed and nothing stored is changed: the swap happens as WordPress
 * hands the content out. The parts are found by the marks the plugin's own script uses
 * (`data-pdf-viewer`, `data-pdf-role`, `data-pdf-control`), never by their Bootstrap names.
 */
final class ViewerMarkup {

	private ViewerIcons $icons;

	public function __construct( ViewerIcons $icons ) {
		$this->icons = $icons;
	}

	public function register(): void {
		// After the viewer plugin has made its viewers: from blocks (while WordPress renders
		// blocks, 9), from shortcodes (11) and from bare links to a PDF (99).
		add_filter( 'the_content', [ $this, 'in_content' ], 100 );
		// The page's <body>: the class that answers the viewer's own full screen.
		add_filter( 'body_class', [ $this, 'on_body' ] );
	}

	/**
	 * @param string[] $classes The classes of <body>.
	 * @return string[]
	 */
	public function on_body( $classes ) {
		$classes   = is_array( $classes ) ? $classes : [];
		$classes[] = ViewerClasses::BODY;
		return $classes;
	}

	/**
	 * @param string $content A memory's content, as HTML.
	 * @return string
	 */
	public function in_content( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, 'data-pdf-viewer' ) ) {
			return $content;
		}
		$tags = new \WP_HTML_Tag_Processor( $this->icons->draw( $content ) );
		// How many <div>s deep we are inside a viewer; 0 means outside every viewer.
		$depth = 0;
		while ( $tags->next_tag( [ 'tag_closers' => 'visit' ] ) ) {
			$is_div = 'DIV' === $tags->get_tag();
			if ( $tags->is_tag_closer() ) {
				if ( $is_div && $depth > 0 ) {
					--$depth;
				}
				continue;
			}
			$starts_viewer = 0 === $depth && null !== $tags->get_attribute( 'data-pdf-viewer' );
			if ( 0 === $depth && ! $starts_viewer ) {
				continue;
			}
			if ( $is_div ) {
				++$depth;
			}
			$this->dress( $tags, $starts_viewer );
		}
		return $tags->get_updated_html();
	}

	/**
	 * One part of a viewer: its classes, and its hint.
	 */
	private function dress( \WP_HTML_Tag_Processor $tag, bool $is_viewer ): void {
		if ( 'SVG' === $tag->get_tag() || 'PATH' === $tag->get_tag() ) {
			return; // a picture we drew
		}
		$classes = $this->classes_of( $tag, $is_viewer );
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

	private function classes_of( \WP_HTML_Tag_Processor $tag, bool $is_viewer ): string {
		if ( $is_viewer ) {
			return ViewerClasses::VIEWER;
		}
		$role = $tag->get_attribute( 'data-pdf-role' );
		if ( is_string( $role ) && null !== ViewerClasses::for_role( $role ) ) {
			return ViewerClasses::for_role( $role );
		}
		$control = $tag->get_attribute( 'data-pdf-control' );
		if ( is_string( $control ) ) {
			return ViewerClasses::for_control( $control );
		}
		$given = $tag->get_attribute( 'class' );
		return is_string( $given ) ? ViewerClasses::for_unmarked( $given ) : '';
	}
}
