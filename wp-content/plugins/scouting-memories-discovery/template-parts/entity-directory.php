<?php
/**
 * A page of names (lodges, camps, councils, states). One of two things is drawn under the
 * search box:
 *
 *   - the group cards (the first page of names in groups): one small card for each state,
 *     decade or other group, with how many memories it opens and from how many names;
 *   - the names themselves as cards (one group's page, a search, or an A to Z list), with a
 *     row of first letters and page links only when the list does not fit on one page, and
 *     under it the line about the ones with nothing saved yet.
 *
 * It is an ordinary form and ordinary links: every choice is in the address, so a view can
 * be bookmarked or shared, the Back button works, and nothing needs JavaScript.
 *
 * $args: page (LandingPage of a list of lodges, camps or councils).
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
if ( ! $smd_page instanceof LandingPage || ! $smd_page->entity_words ) {
	return;
}

$smd_list  = $smd_page->directory;
$smd_one   = $smd_page->entity_words['one'];
$smd_many  = $smd_page->entity_words['many'];
$smd_parts = Plugin::instance()->templates;

// The choices every letter link keeps (the letter itself is the link's own choice).
$smd_kept = array_filter(
	array(
		'smd_q'   => $smd_list ? rawurlencode( $smd_list->search ) : '',
		'smd_all' => $smd_page->list_with_empty ? '1' : '',
	)
);
?>

<section aria-labelledby="smd-directory-title">
	<?php if ( '' !== $smd_page->list_summary ) : ?>
		<p class="<?php echo esc_attr( Ui::LEAD ); ?>" data-smd="summary"><?php echo esc_html( $smd_page->list_summary ); ?></p>
	<?php endif; ?>

	<h2 id="smd-directory-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php echo esc_html( $smd_page->list_heading ); ?></h2>

	<?php if ( $smd_page->show_search ) : ?>
	<form class="<?php echo esc_attr( Ui::FILTER_FORM ); ?>" method="get" action="<?php echo esc_url( $smd_page->url ); ?>" role="search">
		<div class="<?php echo esc_attr( Ui::FILTER_GROW ); ?>">
			<label class="<?php echo esc_attr( Ui::theme( 'LABEL' ) ); ?>" for="smd-q">
				<?php
				/* translators: %s: lodge, camp or council. */
				echo esc_html( sprintf( __( 'Name of the %s', 'scouting-memories-discovery' ), $smd_one ) );
				?>
			</label>
			<input class="<?php echo esc_attr( Ui::theme( 'FIELD' ) ); ?>" type="search" id="smd-q" name="smd_q" value="<?php echo esc_attr( $smd_list ? $smd_list->search : '' ); ?>" maxlength="60" autocomplete="off">
		</div>
		<?php if ( $smd_page->list_with_empty ) : ?>
			<input type="hidden" name="smd_all" value="1">
		<?php endif; ?>
		<div>
			<button class="<?php echo esc_attr( Ui::classes( Ui::theme( 'BTN' ), Ui::theme( 'BTN_PRIMARY' ) ) ); ?>" type="submit"><?php esc_html_e( 'Search', 'scouting-memories-discovery' ); ?></button>
		</div>
	</form>
	<?php endif; ?>

	<?php if ( $smd_page->group_cards ) : ?>
		<?php
		$smd_parts->part(
			'discovery-grid',
			array(
				'cards'  => $smd_page->group_cards,
				'states' => true,
				'label'  => $smd_page->group_label,
			)
		);
		?>
	<?php elseif ( $smd_list ) : ?>
		<?php if ( $smd_list->letters && ( $smd_list->long || '' !== $smd_list->letter ) ) : ?>
			<nav aria-label="<?php esc_attr_e( 'By first letter', 'scouting-memories-discovery' ); ?>">
				<ul class="<?php echo esc_attr( Ui::LETTERS ); ?>">
					<li>
						<a class="<?php echo esc_attr( '' === $smd_list->letter ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( $smd_kept, $smd_page->url ) ); ?>"<?php echo '' === $smd_list->letter ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'All', 'scouting-memories-discovery' ); ?></a>
					</li>
					<?php foreach ( $smd_list->letters as $smd_letter ) : ?>
						<li>
							<a class="<?php echo esc_attr( $smd_letter === $smd_list->letter ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( array_merge( $smd_kept, array( 'smd_letter' => rawurlencode( $smd_letter ) ) ), $smd_page->url ) ); ?>"<?php echo $smd_letter === $smd_list->letter ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $smd_letter ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<?php if ( $smd_page->entity_cards ) : ?>
			<p class="<?php echo esc_attr( Ui::LEAD ); ?>" data-smd="shown">
				<?php
				if ( $smd_list->pages > 1 ) {
					echo esc_html(
						sprintf(
							/* translators: 1: first number, 2: last number, 3: total, 4: lodges, camps or councils. */
							__( 'Showing %1$s to %2$s of %3$s %4$s.', 'scouting-memories-discovery' ),
							number_format_i18n( $smd_list->first_number() ),
							number_format_i18n( $smd_list->last_number() ),
							number_format_i18n( $smd_list->matching ),
							$smd_many
						)
					);
				} else {
					echo esc_html( Plugin::instance()->cards->counted( $smd_list->matching, $smd_page->entity_words ) . '.' );
				}
				?>
			</p>
			<?php
			$smd_parts->part(
				'discovery-grid',
				array(
					'cards' => $smd_page->entity_cards,
					'small' => true,
				)
			);
			Pagination::for_pages( $smd_list->pages );
			?>
		<?php endif; ?>
	<?php endif; ?>

	<?php
	if ( '' !== $smd_page->list_empty ) {
		$smd_parts->part( 'empty-state', array( 'message' => $smd_page->list_empty ) );
	}
	?>

	<?php if ( '' !== $smd_page->more_line ) : ?>
		<p class="<?php echo esc_attr( Ui::SECTION ); ?>" data-smd="more">
			<?php echo esc_html( $smd_page->more_line ); ?>
			<a class="<?php echo esc_attr( Ui::theme( 'LINK' ) ); ?>" href="<?php echo esc_url( $smd_page->more_url ); ?>"><?php echo esc_html( $smd_page->more_link ); ?></a>
		</p>
	<?php endif; ?>
</section>
