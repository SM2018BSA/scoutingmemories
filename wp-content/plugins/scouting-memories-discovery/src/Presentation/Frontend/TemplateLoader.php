<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds and includes the discovery templates.
 *
 * One job: for a template name, use the theme's own copy when it has one, in
 * <theme>/scouting-memories-discovery/, and this plugin's otherwise. That is how a theme
 * changes the look of a discovery page without touching the plugin.
 *
 *   Whole pages .... templates/single-collection.php, templates/collection-archive.php
 *   Parts .......... template-parts/*.php, each given its data as $args
 */
final class TemplateLoader {

	private const THEME_FOLDER = 'scouting-memories-discovery/';

	/** The file for a whole page. */
	public function page( string $name ): string {
		return $this->locate( 'templates/' . $name . '.php', $name . '.php' );
	}

	/**
	 * Draws one part.
	 *
	 * @param array<string,mixed> $args What the part shows; inside the part it is $args.
	 */
	public function part( string $name, array $args = array() ): void {
		$file = $this->locate( 'template-parts/' . $name . '.php', 'template-parts/' . $name . '.php' );
		if ( '' !== $file ) {
			load_template( $file, false, $args );
		}
	}

	/** The same part as a string (for shortcodes). */
	public function part_html( string $name, array $args = array() ): string {
		ob_start();
		$this->part( $name, $args );
		return (string) ob_get_clean();
	}

	private function locate( string $plugin_path, string $theme_path ): string {
		$in_theme = locate_template( self::THEME_FOLDER . $theme_path );
		if ( '' !== $in_theme ) {
			return $in_theme;
		}
		$in_plugin = SMD_DIR . $plugin_path;
		return is_file( $in_plugin ) ? $in_plugin : '';
	}
}
