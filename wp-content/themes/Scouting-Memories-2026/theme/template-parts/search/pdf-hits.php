<?php
/**
 * Under a search result found through its PDF: the pages the searched words are on, each
 * with the words around them ("Found in the PDF text, page 7: ..."). A box joined to the
 * bottom of the result card.
 *
 * The facts come from the core plugin (filter sm_text_search_pdf_hits, asked in
 * content-search.php) as plain text; this file only draws them.
 *
 * @package Scouting_Memories_2026
 */

$smem_hits = isset( $args['hits'] ) && is_array( $args['hits'] ) ? $args['hits'] : array();
if ( empty( $smem_hits['pages'] ) ) {
	return;
}
?>

<div class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::CONTAINER, Scouting_Memories_2026_UI::CARD, 'mb-4 rounded-t-none border-t-0 text-left' ) ); ?>" data-pdf-search-hit>
	<div class="flex-auto px-4 py-2">
		<?php foreach ( $smem_hits['pages'] as $smem_hit ) : ?>
			<p class="mb-1">
				<?php
				/* translators: %d: page number in the PDF. */
				printf( esc_html__( 'Found in the PDF text, page %d:', 'scouting-memories-2026' ), (int) $smem_hit['page'] );
				echo ' ';
				echo $smem_hit['starts_cut'] ? '&hellip;' : '';
				foreach ( $smem_hit['pieces'] as $smem_piece ) {
					echo $smem_piece['found'] ? '<mark class="bg-yellow-200 px-0.5 text-ink">' . esc_html( $smem_piece['text'] ) . '</mark>' : esc_html( $smem_piece['text'] );
				}
				echo $smem_hit['ends_cut'] ? '&hellip;' : '';
				?>
			</p>
		<?php endforeach; ?>

		<?php if ( $smem_hits['more'] > 0 ) : ?>
			<p class="mb-1">
				<?php
				/* translators: %d: number of further pages. */
				echo esc_html( sprintf( _n( 'and %d more page', 'and %d more pages', (int) $smem_hits['more'], 'scouting-memories-2026' ), (int) $smem_hits['more'] ) );
				?>
			</p>
		<?php endif; ?>
	</div>
</div>
