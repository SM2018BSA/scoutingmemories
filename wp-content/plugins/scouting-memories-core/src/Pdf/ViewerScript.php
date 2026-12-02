<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer's script is told this theme's class names and pictures.
 *
 * One job. Much of the viewer is built in the browser by the plugin's script: the page list,
 * the Cite and Text windows, the short messages, the loading and error notes. The script asks
 * the site for its settings through the `scouting_pdf_viewer_config` filter; here the swap
 * table (ViewerClasses) and the drawings (ViewerIcons) are added to them, so those parts wear
 * the same Tailwind classes and SVG pictures as the parts printed with the page (ViewerMarkup).
 */
final class ViewerScript {

	private ViewerIcons $icons;

	public function __construct( ViewerIcons $icons ) {
		$this->icons = $icons;
	}

	public function register(): void {
		add_filter( 'scouting_pdf_viewer_config', [ $this, 'add_look' ] );
	}

	/**
	 * @param array<string, mixed> $config What the viewer's script is told.
	 * @return array<string, mixed>
	 */
	public function add_look( $config ) {
		$config             = is_array( $config ) ? $config : [];
		$config['classMap'] = ViewerClasses::for_script();
		$config['icons']    = $this->icons->for_script();
		return $config;
	}
}
