<?php
namespace ScoutingMemories\Analysis\Presentation\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A message on one of this plugin's dashboard pages.
 *
 * One job: print a message so that it stays where it is printed. It does not use the
 * dashboard's own "notice" classes: WordPress moves those to the top of the page, and a
 * plugin on this site (PublishPress Capabilities) collects them in a panel of the toolbar,
 * where an answer such as "Saved." would not be seen.
 */
final class Message {

	public const INFO    = 'info';
	public const DONE    = 'done';
	public const WARNING = 'warning';
	public const ERROR   = 'error';

	/** The style sheet these messages (and the pages' tables) are drawn with. */
	public static function enqueue_style(): void {
		// The file's own time is in the address, so a browser never shows an older copy of it.
		wp_enqueue_style( 'sma-admin', plugins_url( 'assets/admin/analysis.css', SMA_FILE ), array(), SMA_VERSION . '-' . (string) filemtime( SMA_DIR . 'assets/admin/analysis.css' ) );
	}

	/**
	 * @param string $kind One of the constants above.
	 * @param string $html The message. Plain words and links only; the caller escapes what it puts in.
	 */
	public static function show( string $kind, string $html ): void {
		$kind = in_array( $kind, array( self::INFO, self::DONE, self::WARNING, self::ERROR ), true ) ? $kind : self::INFO;
		printf(
			'<div class="sma-message sma-message-%1$s" role="%2$s"><p>%3$s</p></div>',
			esc_attr( $kind ),
			self::ERROR === $kind ? 'alert' : 'status',
			wp_kses(
				$html,
				array(
					'a'      => array( 'href' => true ),
					'strong' => array(),
					'code'   => array(),
				)
			)
		);
	}
}
