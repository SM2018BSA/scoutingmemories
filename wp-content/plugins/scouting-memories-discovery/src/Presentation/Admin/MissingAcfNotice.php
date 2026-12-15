<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Infrastructure\Integration\DependencyManager;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A note on the collection screens when Advanced Custom Fields is switched off.
 *
 * One job: tell the administrator why the settings boxes are missing, and that nothing was
 * lost.
 */
final class MissingAcfNotice {

	public function __construct( private DependencyManager $dependencies ) {}

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'show' ) );
	}

	public function show(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || CollectionPostType::NAME !== $screen->post_type || $this->dependencies->has_acf() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Advanced Custom Fields is switched off, so the settings boxes of a discovery collection are hidden. The saved settings are kept and the pages still work. Switch Advanced Custom Fields on to change them.', 'scouting-memories-discovery' ) . '</p></div>';
	}
}
