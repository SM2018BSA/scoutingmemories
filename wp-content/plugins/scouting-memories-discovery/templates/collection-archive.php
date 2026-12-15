<?php
/**
 * The Explore page (/explore/): one card for each published collection that sits at the top
 * level, in the administrator's order.
 *
 * A theme can replace it with <theme>/scouting-memories-discovery/collection-archive.php.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_plugin = Plugin::instance();
$smd_cards  = $smd_plugin->cards->for_children( 0 );

get_header();
?>

	<main id="primary" class="<?php echo esc_attr( Ui::classes( Ui::theme( 'CONTAINER' ), Ui::MAIN ) ); ?>">
		<header class="<?php echo esc_attr( Ui::LEAD ); ?>">
			<h1 class="<?php echo esc_attr( Ui::theme( 'H1' ) ); ?>"><?php esc_html_e( 'Explore', 'scouting-memories-discovery' ); ?></h1>
			<p class="<?php echo esc_attr( Ui::LEAD ); ?>"><?php esc_html_e( 'Select where you want to go.', 'scouting-memories-discovery' ); ?></p>
		</header>

		<?php
		if ( $smd_cards ) {
			$smd_plugin->templates->part( 'discovery-grid', array( 'cards' => $smd_cards ) );
			?>
			<p class="<?php echo esc_attr( Ui::SECTION ); ?>">
				<a class="<?php echo esc_attr( Ui::theme( 'LINK' ) ); ?>" href="<?php echo esc_url( $smd_plugin->urls->index() ); ?>"><?php esc_html_e( 'General index', 'scouting-memories-discovery' ); ?></a>:
				<?php esc_html_e( 'find a collection, lodge, camp, council or subject by name, A to Z.', 'scouting-memories-discovery' ); ?>
			</p>
			<?php
		} else {
			$smd_plugin->templates->part( 'empty-state', array( 'message' => __( 'This historical collection is being prepared.', 'scouting-memories-discovery' ) ) );
		}
		?>
	</main><!-- #primary -->

<?php
get_footer();
