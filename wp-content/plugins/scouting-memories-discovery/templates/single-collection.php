<?php
/**
 * A discovery page: a collection, a lodge, camp, council or term inside it, or one of the six
 * categories of any of them. The page was put together before this file runs (LandingPage); this
 * file only draws the parts that have something in them, in order.
 *
 * A theme can replace it with <theme>/scouting-memories-discovery/single-collection.php.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_plugin = Plugin::instance();
$smd_page   = $smd_plugin->controller->page();
$smd_parts  = $smd_plugin->templates;

get_header();
?>

	<main id="primary" class="<?php echo esc_attr( Ui::classes( Ui::theme( 'CONTAINER' ), Ui::MAIN ) ); ?>">
		<?php
		if ( $smd_page ) {
			$smd_parts->part( 'collection-breadcrumbs', array( 'breadcrumbs' => $smd_page->breadcrumbs ) );
			$smd_parts->part( 'collection-header', array( 'page' => $smd_page ) );

			if ( $smd_page->child_cards ) {
				if ( '' !== $smd_page->child_heading ) {
					echo '<h2 class="' . esc_attr( Ui::theme( 'H3' ) ) . '">' . esc_html( $smd_page->child_heading ) . '</h2>';
				}
				$smd_parts->part( 'discovery-grid', array( 'cards' => $smd_page->child_cards ) );
			}
			if ( $smd_page->term_directory ) {
				$smd_parts->part( 'term-directory', array( 'page' => $smd_page ) );
			}
			if ( $smd_page->category_cards ) {
				$smd_parts->part( 'archival-category-grid', array( 'cards' => $smd_page->category_cards ) );
			}
			if ( $smd_page->parts ) {
				$smd_parts->part( 'entity-parts', array( 'page' => $smd_page ) );
			}
			if ( $smd_page->entity_words ) {
				$smd_parts->part( 'entity-directory', array( 'page' => $smd_page ) );
			}
			if ( $smd_page->memory_query ) {
				$smd_parts->part( 'collection-content', array( 'page' => $smd_page ) );
			}
			if ( '' !== $smd_page->notice ) {
				$smd_parts->part( 'empty-state', array( 'message' => $smd_page->notice ) );
			}
			if ( '' !== $smd_page->search_url ) {
				$smd_parts->part( 'name-search', array( 'page' => $smd_page ) );
			}
			if ( '' !== $smd_page->directory_url ) {
				$smd_parts->part( 'directory-link', array( 'page' => $smd_page ) );
			}
		}
		?>
	</main><!-- #primary -->

<?php
get_footer();
