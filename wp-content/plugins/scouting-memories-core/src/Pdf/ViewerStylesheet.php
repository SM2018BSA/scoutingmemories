<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer's own stylesheet is not loaded on the Tailwind theme.
 *
 * One job. The viewer plugin (Scouting PDF Embedder) registers `scouting-pdf-viewer.css` and
 * asks for it whenever it prints a viewer. On this theme every style is a Tailwind class on the
 * element (ViewerClasses holds the viewer's), so the stylesheet is taken off WordPress's list
 * right after the plugin has put it there; asking for it later then does nothing.
 *
 * The viewer plugin is not changed: on the live (Bootstrap) theme its stylesheet loads as before.
 */
final class ViewerStylesheet {

	/** The name the viewer plugin registers its stylesheet under. */
	private const HANDLE = 'scouting-pdf-viewer-css';

	public function register(): void {
		// The viewer plugin registers its files on wp_enqueue_scripts at 10.
		add_action( 'wp_enqueue_scripts', [ $this, 'leave_out' ], 20 );
	}

	public function leave_out(): void {
		wp_deregister_style( self::HANDLE );
	}
}
