<?php
/**
 * Unit tests run without WordPress: the Domain code calls no WordPress function.
 *
 * @package ScoutingMemories\Taxonomy
 */

define( 'ABSPATH', __DIR__ . '/' );
require dirname( __DIR__ ) . '/src/Autoloader.php';
ScoutingMemories\Taxonomy\Autoloader::register();
