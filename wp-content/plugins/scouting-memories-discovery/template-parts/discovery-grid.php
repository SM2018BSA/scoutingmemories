<?php
/**
 * A grid of cards.
 *
 * $args: cards (Card[]), small (bool, optional: the tighter grid for records and categories),
 *        states (bool, optional: the grid of state cards),
 *        label (string, optional: what the list is, for screen readers).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_cards = (array) ( $args['cards'] ?? array() );
$smd_small = ! empty( $args['small'] );
$smd_label = (string) ( $args['label'] ?? '' );
$smd_grid  = ! empty( $args['states'] ) ? Ui::GRID_STATES : ( $smd_small ? Ui::GRID_SMALL : Ui::GRID );
?>

<ul class="<?php echo esc_attr( $smd_grid ); ?>"<?php echo '' !== $smd_label ? ' aria-label="' . esc_attr( $smd_label ) . '"' : ''; ?>>
	<?php foreach ( $smd_cards as $smd_card ) : ?>
		<li class="flex">
			<?php Plugin::instance()->templates->part( 'discovery-card', array( 'card' => $smd_card ) ); ?>
		</li>
	<?php endforeach; ?>
</ul>
