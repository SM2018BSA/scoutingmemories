<?php
/**
 * The General Index (/explore/index/): the complete directories.
 *
 * Councils, camps, lodges, states, events, awards, historical programs and the collections
 * themselves: every name on record, by name from A to Z, with a search box, first letters,
 * pages and a filter by kind. A name with no public memory says "Nothing saved yet". It is
 * an ordinary form and ordinary links: every choice is in the address, so a view can be
 * bookmarked, the Back button works, and nothing needs JavaScript.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_plugin = Plugin::instance();
$smd_url    = $smd_plugin->urls->index();
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading a public list; nothing is changed.
$smd_index = $smd_plugin->directories->directory(
	isset( $_GET['smd_kind'] ) && is_string( $_GET['smd_kind'] ) ? sanitize_key( wp_unslash( $_GET['smd_kind'] ) ) : '',
	isset( $_GET['smd_q'] ) && is_string( $_GET['smd_q'] ) ? sanitize_text_field( wp_unslash( $_GET['smd_q'] ) ) : '',
	isset( $_GET['smd_letter'] ) && is_string( $_GET['smd_letter'] ) ? sanitize_text_field( wp_unslash( $_GET['smd_letter'] ) ) : '',
	isset( $_GET['smd_page'] ) ? absint( wp_unslash( $_GET['smd_page'] ) ) : 1
);
// phpcs:enable
$smd_choices = $smd_index->choices();
$smd_no_page = $smd_choices;
$smd_no_kind = array_diff_key( $smd_choices, array( 'smd_kind' => '', 'smd_letter' => '' ) );
$smd_no_abc  = array_diff_key( $smd_choices, array( 'smd_letter' => '' ) );

get_header();
?>

	<main id="primary" class="<?php echo esc_attr( Ui::classes( Ui::theme( 'CONTAINER' ), Ui::MAIN ) ); ?>">
		<?php
		$smd_plugin->templates->part(
			'collection-breadcrumbs',
			array(
				'breadcrumbs' => array(
					new Breadcrumb( __( 'Explore', 'scouting-memories-discovery' ), $smd_plugin->urls->explore() ),
					new Breadcrumb( __( 'General index', 'scouting-memories-discovery' ) ),
				),
			)
		);
		?>

		<header class="<?php echo esc_attr( Ui::LEAD ); ?>">
			<h1 class="<?php echo esc_attr( Ui::theme( 'H1' ) ); ?>"><?php esc_html_e( 'General index', 'scouting-memories-discovery' ); ?></h1>
			<p class="<?php echo esc_attr( Ui::LEAD ); ?>"><?php esc_html_e( 'The complete lists: every name on record, by name from A to Z. A name that has nothing saved yet is listed too.', 'scouting-memories-discovery' ); ?></p>
		</header>

		<?php if ( $smd_index->kinds ) : ?>
			<form class="<?php echo esc_attr( Ui::FILTER_FORM ); ?>" method="get" action="<?php echo esc_url( $smd_url ); ?>" role="search">
				<div class="<?php echo esc_attr( Ui::FILTER_GROW ); ?>">
					<label class="<?php echo esc_attr( Ui::theme( 'LABEL' ) ); ?>" for="smd-q"><?php esc_html_e( 'Name', 'scouting-memories-discovery' ); ?></label>
					<input class="<?php echo esc_attr( Ui::theme( 'FIELD' ) ); ?>" type="search" id="smd-q" name="smd_q" value="<?php echo esc_attr( $smd_index->search ); ?>" maxlength="60" autocomplete="off">
				</div>
				<div>
					<label class="<?php echo esc_attr( Ui::theme( 'LABEL' ) ); ?>" for="smd-kind"><?php esc_html_e( 'Kind', 'scouting-memories-discovery' ); ?></label>
					<select class="<?php echo esc_attr( Ui::theme( 'FIELD' ) ); ?>" id="smd-kind" name="smd_kind">
						<option value=""><?php esc_html_e( 'All kinds', 'scouting-memories-discovery' ); ?></option>
						<?php foreach ( $smd_index->kinds as $smd_kind => $smd_words ) : ?>
							<option value="<?php echo esc_attr( $smd_kind ); ?>"<?php selected( $smd_kind, $smd_index->kind ); ?>><?php echo esc_html( $smd_words['title'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<button class="<?php echo esc_attr( Ui::classes( Ui::theme( 'BTN' ), Ui::theme( 'BTN_PRIMARY' ) ) ); ?>" type="submit"><?php esc_html_e( 'Search', 'scouting-memories-discovery' ); ?></button>
				</div>
			</form>

			<nav aria-label="<?php esc_attr_e( 'The lists', 'scouting-memories-discovery' ); ?>" data-smd="kinds">
				<ul class="<?php echo esc_attr( Ui::LETTERS ); ?>">
					<li>
						<a class="<?php echo esc_attr( '' === $smd_index->kind ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( $smd_no_kind, $smd_url ) ); ?>"<?php echo '' === $smd_index->kind ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'All', 'scouting-memories-discovery' ); ?></a>
					</li>
					<?php foreach ( $smd_index->kinds as $smd_kind => $smd_words ) : ?>
						<li>
							<a class="<?php echo esc_attr( $smd_kind === $smd_index->kind ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( array_merge( $smd_no_kind, array( 'smd_kind' => $smd_kind ) ), $smd_url ) ); ?>"<?php echo $smd_kind === $smd_index->kind ? ' aria-current="true"' : ''; ?>>
								<?php
								/* translators: 1: Councils, Camps ..., 2: a number. */
								echo esc_html( sprintf( __( '%1$s (%2$s)', 'scouting-memories-discovery' ), $smd_words['title'], number_format_i18n( $smd_words['total'] ) ) );
								?>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</nav>

			<?php if ( $smd_index->letters ) : ?>
				<nav aria-label="<?php esc_attr_e( 'By first letter', 'scouting-memories-discovery' ); ?>" data-smd="letters">
					<ul class="<?php echo esc_attr( Ui::LETTERS ); ?>">
						<li>
							<a class="<?php echo esc_attr( '' === $smd_index->letter ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( $smd_no_abc, $smd_url ) ); ?>"<?php echo '' === $smd_index->letter ? ' aria-current="true"' : ''; ?>><?php esc_html_e( 'All', 'scouting-memories-discovery' ); ?></a>
						</li>
						<?php foreach ( $smd_index->letters as $smd_letter ) : ?>
							<li>
								<a class="<?php echo esc_attr( $smd_letter === $smd_index->letter ? Ui::LETTER_HERE : Ui::LETTER ); ?>" href="<?php echo esc_url( add_query_arg( array_merge( $smd_no_abc, array( 'smd_letter' => rawurlencode( $smd_letter ) ) ), $smd_url ) ); ?>"<?php echo $smd_letter === $smd_index->letter ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $smd_letter ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			<?php endif; ?>

			<?php if ( $smd_index->entries ) : ?>
				<p class="<?php echo esc_attr( Ui::LEAD ); ?>" data-smd="shown">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: first number, 2: last number, 3: total. */
							__( 'Showing %1$s to %2$s of %3$s names.', 'scouting-memories-discovery' ),
							number_format_i18n( $smd_index->first_number() ),
							number_format_i18n( $smd_index->last_number() ),
							number_format_i18n( $smd_index->matching )
						)
					);
					?>
				</p>
				<ul class="<?php echo esc_attr( Ui::INDEX_LIST ); ?>" data-smd="index-list">
					<?php foreach ( $smd_index->entries as $smd_entry ) : ?>
						<li>
							<?php if ( '' !== $smd_entry->url ) : ?>
								<a class="<?php echo esc_attr( Ui::theme( 'LINK' ) ); ?>" href="<?php echo esc_url( $smd_entry->url ); ?>"><?php echo esc_html( $smd_entry->title ); ?></a>
							<?php else : ?>
								<span><?php echo esc_html( $smd_entry->title ); ?></span>
							<?php endif; ?>
							<span class="<?php echo esc_attr( Ui::CARD_COUNT ); ?>"><?php echo esc_html( $smd_entry->note ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>

				<?php if ( $smd_index->pages > 1 ) : ?>
					<nav class="<?php echo esc_attr( Ui::SECTION ); ?>" aria-label="<?php esc_attr_e( 'Pages', 'scouting-memories-discovery' ); ?>" data-smd="pages">
						<ul class="<?php echo esc_attr( Ui::LETTERS ); ?>">
							<?php if ( $smd_index->page > 1 ) : ?>
								<li><a class="<?php echo esc_attr( Ui::LETTER ); ?>" rel="prev" href="<?php echo esc_url( add_query_arg( array_merge( $smd_no_page, array( 'smd_page' => $smd_index->page - 1 ) ), $smd_url ) ); ?>"><?php esc_html_e( 'Previous page', 'scouting-memories-discovery' ); ?></a></li>
							<?php endif; ?>
							<li>
								<span class="<?php echo esc_attr( Ui::LETTER_HERE ); ?>" aria-current="page">
									<?php
									/* translators: 1: this page's number, 2: how many pages. */
									echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'scouting-memories-discovery' ), number_format_i18n( $smd_index->page ), number_format_i18n( $smd_index->pages ) ) );
									?>
								</span>
							</li>
							<?php if ( $smd_index->page < $smd_index->pages ) : ?>
								<li><a class="<?php echo esc_attr( Ui::LETTER ); ?>" rel="next" href="<?php echo esc_url( add_query_arg( array_merge( $smd_no_page, array( 'smd_page' => $smd_index->page + 1 ) ), $smd_url ) ); ?>"><?php esc_html_e( 'Next page', 'scouting-memories-discovery' ); ?></a></li>
							<?php endif; ?>
						</ul>
					</nav>
				<?php endif; ?>
			<?php else : ?>
				<?php $smd_plugin->templates->part( 'empty-state', array( 'message' => __( 'No name matches. Try fewer letters, or another kind.', 'scouting-memories-discovery' ) ) ); ?>
			<?php endif; ?>
		<?php else : ?>
			<?php $smd_plugin->templates->part( 'empty-state', array( 'message' => __( 'This historical collection is being prepared.', 'scouting-memories-discovery' ) ) ); ?>
		<?php endif; ?>
	</main><!-- #primary -->

<?php
get_footer();
