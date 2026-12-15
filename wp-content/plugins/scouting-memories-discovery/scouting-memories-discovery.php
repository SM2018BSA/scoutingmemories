<?php
/**
 * Plugin Name:       Scouting Memories Discovery
 * Description:       Discovery cards and collections. An administrator makes a card, nests cards under it and chooses which memories it shows. Reads the existing memories, categories and the council, camp and lodge index. Changes none of them.
 * Version:           0.5.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Scouting Memories Project
 * License:           GPL-2.0-or-later
 * Text Domain:       scouting-memories-discovery
 *
 * @package ScoutingMemories\Discovery
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMD_VERSION', '0.5.0' );

// The version of the shared integration contract this plugin follows
// (document 03 of the Historical Discovery System master documents).
define( 'SMD_CONTRACT', '1.3.0' );
define( 'SMD_FILE', __FILE__ );
define( 'SMD_DIR', plugin_dir_path( __FILE__ ) );

require_once SMD_DIR . 'src/Autoloader.php';

ScoutingMemories\Discovery\Autoloader::register();

register_activation_hook( SMD_FILE, array( ScoutingMemories\Discovery\Plugin::class, 'activate' ) );
register_deactivation_hook( SMD_FILE, array( ScoutingMemories\Discovery\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( ScoutingMemories\Discovery\Plugin::class, 'boot' ) );
