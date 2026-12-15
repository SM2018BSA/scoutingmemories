<?php
/**
 * The six category cards: History, Photographs, Video, Oral History, Memorabilia, Scout
 * Museums, each with how many memories it holds here.
 *
 * $args: cards (Card[]).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_cards = (array) ( $args['cards'] ?? array() );
if ( ! $smd_cards ) {
	return;
}
?>

<section aria-labelledby="smd-categories-title">
	<h2 id="smd-categories-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php esc_html_e( 'Browse by category', 'scouting-memories-discovery' ); ?></h2>
	<?php
	Plugin::instance()->templates->part(
		'discovery-grid',
		array(
			'cards' => $smd_cards,
			'small' => true,
		)
	);
	?>
</section>
