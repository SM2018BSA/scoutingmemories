<?php
/**
 * A list of terms (the years under National Jamborees): the terms as cards, each with how
 * many memories it holds, and page links. Ordinary links; nothing needs JavaScript.
 *
 * $args: page (LandingPage with a term_directory).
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
if ( ! $smd_page instanceof LandingPage || ! $smd_page->term_directory || ! $smd_page->term_words || ! $smd_page->term_cards ) {
	return;
}

$smd_list = $smd_page->term_directory;
$smd_many = $smd_page->term_words['many'];
?>

<section aria-labelledby="smd-terms-title">
	<h2 id="smd-terms-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php echo esc_html( ucfirst( $smd_many ) ); ?></h2>

	<p class="<?php echo esc_attr( Ui::LEAD ); ?>">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: first number, 2: last number, 3: total, 4: subjects, categories. */
				__( 'Showing %1$s to %2$s of %3$s %4$s.', 'scouting-memories-discovery' ),
				number_format_i18n( $smd_list->first_number() ),
				number_format_i18n( $smd_list->last_number() ),
				number_format_i18n( $smd_list->matching ),
				$smd_many
			)
		);
		?>
	</p>
	<?php
	Plugin::instance()->templates->part(
		'discovery-grid',
		array(
			'cards' => $smd_page->term_cards,
			'small' => true,
		)
	);
	Pagination::for_pages( $smd_list->pages );
	?>
</section>
