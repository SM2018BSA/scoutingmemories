<?php
/**
 * Plugin Name:       Scouting Memories Analysis
 * Description:       Reads the archive and reports what subjects it really holds: phrases in titles, descriptions, the Subject field and PDF text, how well the memories are filed, and which discovery cards would be worth making. In the Card Discovery Laboratory a historian approves or rejects each suggestion. It changes no memory, term, setting or PDF text, and uses no AI.
 * Version:           0.5.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Scouting Memories Project
 * License:           GPL-2.0-or-later
 * Text Domain:       scouting-memories-analysis
 *
 * @package ScoutingMemories\Analysis
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMA_VERSION', '0.5.0' );
define( 'SMA_CONTRACT', '1.3.0' );
define( 'SMA_FILE', __FILE__ );
define( 'SMA_DIR', plugin_dir_path( __FILE__ ) );

require_once SMA_DIR . 'src/Autoloader.php';

ScoutingMemories\Analysis\Autoloader::register();

register_activation_hook( SMA_FILE, array( ScoutingMemories\Analysis\Plugin::class, 'activate' ) );
register_deactivation_hook( SMA_FILE, array( ScoutingMemories\Analysis\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( ScoutingMemories\Analysis\Plugin::class, 'boot' ) );
