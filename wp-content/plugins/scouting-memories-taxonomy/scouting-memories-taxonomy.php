<?php
/**
 * Plugin Name:       Scouting Memories Taxonomy
 * Description:       The approved historical vocabulary and its rules. Finds approved subjects in memories with ordinary matching (no AI), shows a historian the evidence, and only after a historian approves files a memory under a subject. Every link it adds is logged and can be undone. It changes nothing else.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Scouting Memories Project
 * License:           GPL-2.0-or-later
 * Text Domain:       scouting-memories-taxonomy
 *
 * @package ScoutingMemories\Taxonomy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SMT_VERSION', '0.2.0' );
define( 'SMT_CONTRACT', '1.3.0' );
define( 'SMT_FILE', __FILE__ );
define( 'SMT_DIR', plugin_dir_path( __FILE__ ) );

require_once SMT_DIR . 'src/Autoloader.php';

ScoutingMemories\Taxonomy\Autoloader::register();

// The background queue (Action Scheduler) comes from this plugin's own vendor folder, and
// only when no other copy is already loaded.
ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue\ActionSchedulerLoader::load();

register_activation_hook( SMT_FILE, array( ScoutingMemories\Taxonomy\Plugin::class, 'activate' ) );
register_deactivation_hook( SMT_FILE, array( ScoutingMemories\Taxonomy\Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( ScoutingMemories\Taxonomy\Plugin::class, 'boot' ) );
