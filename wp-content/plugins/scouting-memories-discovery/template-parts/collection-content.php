<?php
/**
 * The memories of a discovery page, each drawn with the theme's own memory card (the one
 * search and category pages use), then the page links. The memories are the existing posts:
 * nothing is copied, and each card links to the memory's usual address.
 *
 * $args: page (LandingPage with a memory_query).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Pagination;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_page = $args['page'] ?? null;
if ( ! $smd_page instanceof LandingPage || ! $smd_page->memory_query ) {
	return;
}

$smd_plugin    = Plugin::instance();
$smd_memories  = $smd_plugin->wordpress->memories( $smd_page->memory_query );
$smd_has_theme = '' !== locate_template( 'template-parts/content/content-search.php' );

if ( ! $smd_memories->have_posts() ) {
	$smd_plugin->templates->part( 'empty-state', array( 'message' => __( 'No historical memories have been published here yet.', 'scouting-memories-discovery' ) ) );
	return;
}
?>

<section aria-labelledby="smd-memories-title">
	<h2 id="smd-memories-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php echo esc_html( $smd_plugin->cards->memories_label( (int) $smd_memories->found_posts ) ); ?></h2>

	<?php
	while ( $smd_memories->have_posts() ) {
		$smd_memories->the_post();
		if ( $smd_has_theme ) {
			get_template_part( 'template-parts/content/content', 'search' );
		} else {
			the_title( '<p><a href="' . esc_url( get_permalink() ) . '">', '</a></p>' );
		}
	}
	wp_reset_postdata();

	Pagination::for_query( $smd_memories );
	?>
</section>
