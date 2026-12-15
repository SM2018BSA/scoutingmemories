<?php
/**
 * A plain note shown where a list would be, when there is nothing to list yet.
 *
 * $args: message (string).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_message = (string) ( $args['message'] ?? '' );
if ( '' === $smd_message ) {
	return;
}
?>

<p class="<?php echo esc_attr( Ui::NOTICE ); ?>"><?php echo esc_html( $smd_message ); ?></p>
