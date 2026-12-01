<?php
/**
 * The text search box, shown above the pick-the-indexing search form, and the
 * "or" line that sets the two ways of searching apart.
 *
 * It is WordPress's own search: a GET form that sends `s` to the home address,
 * answered by search.php. What the words are looked for in (titles, the text
 * inside the PDFs, and the indexing unless the tick box is unticked, which sends
 * `sm_indexing=0`) is decided by the core plugin, not here.
 *
 * Included by search-form.php and search-form2.php, which set $smem_label and
 * $smem_field (each form's own field shape). A form of its own, placed before
 * theirs: a form cannot sit inside another form. Also included by search.php
 * (the search page), which sets $smem_text_search_separator to false: there is
 * no second form there, so no "or" line.
 *
 * While a visitor types, the box suggests memories, each with its PDF's cover picture
 * (javascript/text-search.js, the Alpine part textSearch; the form's data attribute carries
 * the address of WordPress's own search). Without scripts it is a plain search field.
 *
 * The tick box sits above the field, not under it: the list of suggestions opens
 * under the field and would cover it.
 *
 * The icon is Heroicons' magnifying-glass (MIT licence).
 *
 * @package Scouting_Memories_2026
 */

?>

<form role="search" method="get" class="mb-2 w-full text-left" action="<?php echo esc_url( home_url( '/' ) ); ?>" x-data="textSearch" data-suggest-url="<?php echo esc_url( rest_url( 'wp/v2/search' ) ); ?>">
	<label class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( $smem_label, 'block font-bold' ) ); ?>" for="text_search"><?php esc_html_e( 'Search by text', 'scouting-memories-2026' ); ?></label>
	<div class="mb-2">
		<label class="inline-flex cursor-pointer items-start gap-2" for="text_search_indexing">
			<?php // Ticked unless the address says 0. The hidden field is what an unticked box sends: a browser sends nothing for one. ?>
			<input type="hidden" name="sm_indexing" value="0">
			<input type="checkbox" name="sm_indexing" id="text_search_indexing" value="1" class="mt-1 size-4 shrink-0 accent-blue" <?php checked( '0' !== (string) get_query_var( 'sm_indexing', '' ) ); ?>>
			<span><?php esc_html_e( 'Also search the indexing (state, council, lodge, camp)', 'scouting-memories-2026' ); ?></span>
		</label>
	</div>
	<div class="flex flex-col items-stretch gap-2 sm:flex-row">
		<div class="relative min-w-0 flex-1">
			<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="pointer-events-none absolute top-1/2 left-3 z-10 size-5 -translate-y-1/2 text-grey" aria-hidden="true" focusable="false">
				<path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
			</svg>
			<input type="search" name="s" id="text_search" class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( $smem_field, 'pl-10' ) ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Search memories…', 'scouting-memories-2026' ); ?>" aria-describedby="text_search_help" required>
		</div>
		<button type="submit" class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_PRIMARY ) ); ?>"><?php esc_html_e( 'Search', 'scouting-memories-2026' ); ?></button>
	</div>
	<p id="text_search_help" class="<?php echo esc_attr( Scouting_Memories_2026_UI::HELP ); ?>"><?php esc_html_e( 'Type words to search the titles, the text inside the PDFs, and the indexing. Untick the box to leave the indexing out.', 'scouting-memories-2026' ); ?></p>
</form>

<?php if ( ! isset( $smem_text_search_separator ) || $smem_text_search_separator ) : ?>
	<div class="my-6 flex w-full items-center gap-4 text-left">
		<span class="h-px flex-1 bg-field-line" aria-hidden="true"></span>
		<span class="text-grey"><?php esc_html_e( 'or', 'scouting-memories-2026' ); ?></span>
		<span class="h-px flex-1 bg-field-line" aria-hidden="true"></span>
	</div>
<?php endif; ?>
