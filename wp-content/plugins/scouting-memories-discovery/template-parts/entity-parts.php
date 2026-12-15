<?php
/**
 * On a council's page: the lodges and the camps that belong to it and have memories, each
 * as a small card that leads to its own page.
 *
 * $args: page (LandingPage with parts).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_page = $args['page'] ?? null;
if ( ! $smd_page instanceof LandingPage || ! $smd_page->parts ) {
	return;
}
?>

<section aria-labelledby="smd-parts-title" data-smd="parts">
	<h2 id="smd-parts-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php esc_html_e( 'Part of this council', 'scouting-memories-discovery' ); ?></h2>

	<?php foreach ( $smd_page->parts as $smd_group ) : ?>
		<h3 class="<?php echo esc_attr( Ui::theme( 'H4' ) ); ?>"><?php echo esc_html( $smd_group['label'] ); ?></h3>
		<?php
		Plugin::instance()->templates->part(
			'discovery-grid',
			array(
				'cards' => $smd_group['cards'],
				'small' => true,
				'label' => $smd_group['label'],
			)
		);
		?>
	<?php endforeach; ?>
</section>
