<?php
/**
 * The text search box, shown above the pick-the-indexing search form, and the
 * "and/or" line that sets the two parts apart.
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
			<span><?php esc_html_e( 'Add the indexing to this search (state, council, lodge, camp)', 'scouting-memories-2026' ); ?></span>
		</label>
	</div>
	<?php
	// The indexing picked in the search form, added to this search: hidden fields that travel with it, and a
	// line that names it. On the search page the core plugin gives what came with the address; on the pages
	// with the search form the script (javascript/picked-indexing.js) fills both as the visitor picks.
	$smem_picked = apply_filters( 'sm_text_search_picked_indexing', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core plugin's hook.
	$smem_picked = array(
		'fields' => isset( $smem_picked['fields'] ) && is_array( $smem_picked['fields'] ) ? $smem_picked['fields'] : array(),
		'labels' => isset( $smem_picked['labels'] ) && is_array( $smem_picked['labels'] ) ? $smem_picked['labels'] : array(),
	);
	?>
	<div data-picked-fields>
		<?php foreach ( $smem_picked['fields'] as $smem_name => $smem_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $smem_name ); ?>" value="<?php echo esc_attr( $smem_value ); ?>">
		<?php endforeach; ?>
	</div>
	<p class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( 'mb-2 break-words', $smem_picked['labels'] ? '' : 'hidden' ) ); ?>" data-picked-line aria-live="polite">
		<span class="font-bold"><?php esc_html_e( 'Added to this search:', 'scouting-memories-2026' ); ?></span>
		<span data-picked-text><?php echo esc_html( implode( ' · ', $smem_picked['labels'] ) ); ?></span>
		<?php if ( $smem_picked['fields'] ) : ?>
			<a class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::LINK, 'ml-2' ) ); ?>" href="<?php echo esc_url( remove_query_arg( array_merge( array_keys( $smem_picked['fields'] ), array( 'paged' ) ) ) ); ?>"><?php esc_html_e( 'Remove', 'scouting-memories-2026' ); ?></a>
		<?php endif; ?>
	</p>
	<div class="flex flex-col items-stretch gap-2 sm:flex-row">
		<div class="relative min-w-0 flex-1">
			<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="pointer-events-none absolute top-1/2 left-3 z-10 size-5 -translate-y-1/2 text-grey" aria-hidden="true" focusable="false">
				<path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
			</svg>
			<input type="search" name="s" id="text_search" class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( $smem_field, 'pl-10' ) ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>" placeholder="<?php esc_attr_e( 'Search memories…', 'scouting-memories-2026' ); ?>" aria-describedby="text_search_help" required>
		</div>
		<button type="submit" class="<?php echo esc_attr( Scouting_Memories_2026_UI::classes( Scouting_Memories_2026_UI::BTN, Scouting_Memories_2026_UI::BTN_PRIMARY ) ); ?>"><?php esc_html_e( 'Search', 'scouting-memories-2026' ); ?></button>
	</div>
	<p id="text_search_help" class="<?php echo esc_attr( Scouting_Memories_2026_UI::HELP ); ?>"><?php esc_html_e( 'Type words to search the titles, the text inside the PDFs, and the indexing. A state, council, lodge, camp or dates picked in the search form are added to the search. Untick the box to leave the indexing out.', 'scouting-memories-2026' ); ?></p>
</form>

<?php if ( ! isset( $smem_text_search_separator ) || $smem_text_search_separator ) : ?>
	<?php // "and/or", not "or": the two parts also work together (what is picked below is added to the text search). ?>
	<div class="my-6 flex w-full items-center gap-4 text-left" data-search-separator>
		<span class="h-px flex-1 bg-field-line" aria-hidden="true"></span>
		<span class="text-grey"><?php esc_html_e( 'and/or', 'scouting-memories-2026' ); ?></span>
		<span class="h-px flex-1 bg-field-line" aria-hidden="true"></span>
	</div>
<?php endif; ?>
