<?php
/**
 * The search page: the text search box with the words in it, how many memories
 * were found, and the results. The list under the box on the other pages sends
 * its "See all results" clicks here.
 *
 * It is WordPress's own search results page (the address carries `?s=`); what
 * the words are looked for in is decided by the core plugin's text search.
 *
 * @link https://developer.wordpress.org/themes/basics/template-hierarchy/#search-result
 *
 * @package Scouting_Memories_2026
 */

get_header();

// For template-parts/search/text-search.php: this page's field shape, and no "or" line (there is no second form here).
$smem_label                 = Scouting_Memories_2026_UI::LABEL;
$smem_field                 = Scouting_Memories_2026_UI::FIELD;
$smem_text_search_separator = false;
$smem_searched              = '' !== trim( get_search_query( false ) );
?>

	<div id="primary" class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::CONTAINER, 'mt-12 mb-12 h-full' ) ); ?>">
		<main id="main" class="m-0 w-full p-0">

			<header class="mb-4 text-left">
				<h1 class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::H1, 'break-words' ) ); ?>">
					<?php
					if ( $smem_searched ) {
						/* translators: %s: search query. */
						printf( esc_html__( 'Search Results for: %s', 'scouting-memories-2026' ), '<span>' . get_search_query() . '</span>' );
					} else {
						esc_html_e( 'Search', 'scouting-memories-2026' );
					}
					?>
				</h1>

				<div class="max-w-3xl">
					<?php require get_template_directory() . '/template-parts/search/text-search.php'; ?>
				</div>

				<?php if ( $smem_searched && have_posts() ) : ?>
					<p class="mb-2">
						<?php
						/* translators: %s: number of memories found. */
						echo esc_html( sprintf( _n( '%s memory found', '%s memories found', (int) $wp_query->found_posts, 'scouting-memories-2026' ), number_format_i18n( (int) $wp_query->found_posts ) ) );
						?>
					</p>
				<?php endif; ?>
			</header>

		<?php if ( have_posts() ) : ?>

			<?php
			/* Start the Loop */
			while ( have_posts() ) :
				the_post();

				get_template_part( 'template-parts/content/content', 'search' );

			endwhile;

			// The numbered page boxes of the category pages (inc/pagination.php).
			scouting_memories_2026_pagination();

		else :
			?>

			<section class="text-left">
				<h2 class="<?php echo esc_attr( Scouting_Memories_2026_UI::H2 ); ?>"><?php esc_html_e( 'Nothing Found', 'scouting-memories-2026' ); ?></h2>
				<p class="mb-4"><?php esc_html_e( 'Sorry, but nothing matched your search terms. Please try again with some different keywords.', 'scouting-memories-2026' ); ?></p>
			</section>

			<?php
		endif;
		?>

		</main><!-- #main -->
	</div><!-- #primary -->

<?php
get_footer();
