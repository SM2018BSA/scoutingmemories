<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer's look, as Tailwind class lists, each written once.
 *
 * One job: say which Tailwind classes stand in for each Bootstrap class name the viewer plugin
 * (Scouting PDF Embedder) uses. The plugin is built from Bootstrap's own classes (card, btn,
 * nav-tabs, modal, toast, form controls and its spacing and layout helpers); this theme has no
 * Bootstrap. SWAPS below is the swap table. The plugin's HTML is dressed with it as it is
 * printed (ViewerMarkup), and the same table is handed to the plugin's script (ViewerScript),
 * which uses it for every part it builds itself: the page list, the Cite and Text windows, the
 * messages. The sizes, spacing and colours are the ones Bootstrap 5.3 gave the same parts on the
 * old site.
 *
 * How a swap works: a key with several names ("btn btn-primary px-3 py-2") is swapped as one when
 * all of them are on the element, and is tried before shorter keys; a name that is not listed
 * stays as it is (the marks the script itself looks for: active, show, is-expanded).
 * Names the plugin's script switches on and off over other classes (the full-screen stand-in,
 * the current page in the page list) end with "!" so they win, as Bootstrap's helpers did.
 *
 * The viewer plugin's own stylesheet is not loaded on this theme (see ViewerStylesheet); what it
 * did is written here as classes too, on the parts the plugin marks (`data-pdf-viewer`,
 * `data-pdf-role`): see MARKED.
 *
 * Every value is a whole literal string, because Tailwind only builds classes it can read.
 */
final class ViewerClasses {

	/** A button's shape at the viewer's size (was: btn px-3 py-2). */
	private const BTN = 'inline-block cursor-pointer rounded-md border px-4 py-2 text-center align-middle text-base leading-normal font-normal no-underline select-none transition-colors duration-150 focus-visible:ring-4 focus-visible:outline-0 disabled:pointer-events-none disabled:opacity-65';

	/** A small button (was: btn btn-sm). */
	private const BTN_SMALL = 'inline-block cursor-pointer rounded border px-2 py-1 text-center align-middle text-sm leading-normal font-normal no-underline select-none transition-colors duration-150 focus-visible:ring-4 focus-visible:outline-0 disabled:pointer-events-none disabled:opacity-65';

	/**
	 * A light button with dark grey words that turns the site green under the mouse and while it
	 * is switched on (was: btn-outline-secondary, with the plugin stylesheet's colours). The
	 * plugin's script marks a switched-on button aria-pressed.
	 */
	private const BTN_OUTLINE = 'border-grey bg-transparent text-[#464646] hover:border-brand hover:bg-brand hover:text-white focus-visible:border-brand focus-visible:bg-brand focus-visible:text-white focus-visible:ring-brand/50 active:border-brand active:bg-brand active:text-white aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white';

	/** The main button of a window, filled with the site green (was: btn-primary). */
	private const BTN_GREEN = 'border-brand bg-brand text-white hover:border-brand-dark hover:bg-brand-dark hover:text-white focus-visible:ring-brand/50 active:border-brand-dark active:bg-brand-dark';

	/** A button that looks like a link, in the site green (was: btn btn-link). */
	private const BTN_LINK = 'cursor-pointer rounded-md border border-transparent bg-transparent text-center align-middle text-base leading-normal font-normal text-brand select-none hover:text-brand-dark focus-visible:ring-4 focus-visible:ring-brand/25 focus-visible:outline-0';

	/** The X that closes a bar, the page list, a window or a message (was: btn-close). */
	private const BTN_CLOSE = 'box-content size-[1em] cursor-pointer rounded-md border-0 bg-transparent bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20viewBox=%270%200%2016%2016%27%20fill=%27%23000%27%3E%3Cpath%20d=%27M.293.293a1%201%200%200%201%201.414%200L8%206.586%2014.293.293a1%201%200%201%201%201.414%201.414L9.414%208l6.293%206.293a1%201%200%200%201-1.414%201.414L8%209.414l-6.293%206.293a1%201%200%200%201-1.414-1.414L6.586%208%20.293%201.707a1%201%200%200%201%200-1.414%27/%3E%3C/svg%3E)] bg-[length:1em_auto] bg-center bg-no-repeat p-[.25em] text-black opacity-50 hover:opacity-75 focus-visible:opacity-100 focus-visible:ring-4 focus-visible:ring-blue/25 focus-visible:outline-0';

	/** A white box with a thin line and round corners (was: card). */
	private const CARD = 'relative flex min-w-0 flex-col rounded-md border border-black/[.175] bg-white break-words text-ink';

	/** A box a person types in (was: form-control). */
	private const FIELD = 'block w-full appearance-none rounded-md border border-line bg-white bg-clip-padding px-3 text-base leading-normal font-normal text-ink focus:border-[#86b7fe] focus:ring-4 focus:ring-blue/25 focus:outline-0';

	/**
	 * A tab of the page list, without the room at its sides (was: nav-link). The plugin's script
	 * marks the open one aria-selected.
	 */
	private const TAB = '-mb-px block flex-auto cursor-pointer rounded-t-md border border-transparent bg-transparent py-2 text-center text-base leading-normal text-brand no-underline transition-colors duration-150 hover:border-[#e9ecef] hover:border-b-line hover:text-brand-dark focus-visible:ring-4 focus-visible:ring-brand/25 focus-visible:outline-0 aria-selected:border-line aria-selected:border-b-white aria-selected:bg-white aria-selected:text-black';

	/** A soft shadow under a window or a message (was: shadow). */
	private const SHADOW = 'shadow-[0_.5rem_1rem_rgb(0_0_0/.15)]';

	/** A heading in the site's heading font (Bootstrap's h5 and h6 on the old theme). */
	private const HEADING = 'mt-0 font-slab font-medium text-ink';

	/**
	 * The swap table: Bootstrap class names => Tailwind classes.
	 */
	private const SWAPS = [
		// The plugin's own name for its box; nothing is styled by it.
		'scouting-pdf-container' => '',

		// --- Buttons ------------------------------------------------------------
		'btn btn-outline-secondary px-3 py-2' => self::BTN . ' ' . self::BTN_OUTLINE,
		'btn btn-primary px-3 py-2'           => self::BTN . ' ' . self::BTN_GREEN,
		'btn btn-primary btn-sm'              => self::BTN_SMALL . ' ' . self::BTN_GREEN,
		// A page in the page list: its small picture with its number under it.
		'btn btn-link p-0'                    => self::BTN_LINK . ' p-0',
		// A line of the document's table of contents.
		'btn btn-link btn-sm py-1 px-2'       => 'cursor-pointer rounded border border-transparent bg-transparent px-2 py-1 align-middle text-sm leading-normal font-normal text-brand select-none hover:text-brand-dark focus-visible:ring-4 focus-visible:ring-brand/25 focus-visible:outline-0',
		'btn-close'                           => self::BTN_CLOSE,

		// --- The viewer's box and its two bars of buttons ---------------------------
		'card'        => self::CARD,
		'card-header' => 'border-b border-black/[.175] bg-ink/[.03] px-4 py-2 first:rounded-t-[calc(.375rem-1px)]',
		'card-footer' => 'border-t border-black/[.175] bg-ink/[.03] px-4 py-2 last:rounded-b-[calc(.375rem-1px)]',
		'card-body'   => 'flex-auto p-4',
		'card-title'  => self::HEADING . ' mb-2 leading-[1.2] [h2&]:text-[calc(1.325rem+.9vw)] xl:[h2&]:text-[2rem] [h5&]:text-xl [h6&]:text-base',
		'card-text'   => 'mb-4',
		// A bar is a row of three groups; the script moves groups onto rows of their own when
		// the viewer is narrow (col, col-auto, col-12, order-first, order-last).
		'row g-2'     => '-mx-1 -mt-2 flex flex-wrap *:mt-2 *:max-w-full *:px-1',
		'col'         => 'flex-[1_0_0%]',
		'col-auto'    => 'flex-none w-auto',
		'col-12'      => 'flex-none w-full',
		'order-first' => '-order-1',
		'order-last'  => 'order-6',

		// --- The page list beside the pages ----------------------------------------
		'nav nav-tabs nav-fill flex-nowrap' => 'flex list-none flex-nowrap border-b border-line',
		// A tab. The viewer's tabs have less room at their sides (px-2), so three of them and the
		// X fit the page list of a document with a table of contents.
		'nav-link px-2'                     => self::TAB . ' px-2',
		'nav-link'                          => self::TAB . ' px-4',
		'sticky-top'                        => 'sticky top-0 z-[1020]',

		// --- The Adjust bar and other form parts -----------------------------------
		'form-range w-auto'                  => 'h-6 w-auto appearance-none bg-transparent p-0 focus:outline-0 [&::-moz-range-thumb]:size-4 [&::-moz-range-thumb]:appearance-none [&::-moz-range-thumb]:rounded-2xl [&::-moz-range-thumb]:border-0 [&::-moz-range-thumb]:bg-blue [&::-moz-range-track]:h-2 [&::-moz-range-track]:rounded-2xl [&::-moz-range-track]:bg-[#e9ecef] [&::-webkit-slider-runnable-track]:h-2 [&::-webkit-slider-runnable-track]:rounded-2xl [&::-webkit-slider-runnable-track]:bg-[#e9ecef] [&::-webkit-slider-thumb]:-mt-1 [&::-webkit-slider-thumb]:size-4 [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:rounded-2xl [&::-webkit-slider-thumb]:bg-blue',
		// A large square tick box.
		'form-check-input fs-3 rounded-0 m-0' => 'm-0 size-[1em] shrink-0 appearance-none rounded-none border border-line bg-white bg-contain bg-center bg-no-repeat align-top text-[calc(1.3rem+.6vw)] [print-color-adjust:exact] checked:border-blue checked:bg-blue checked:bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20viewBox=%270%200%2020%2020%27%3E%3Cpath%20fill=%27none%27%20stroke=%27%23fff%27%20stroke-linecap=%27round%27%20stroke-linejoin=%27round%27%20stroke-width=%273%27%20d=%27m6%2010%203%203%206-6%27/%3E%3C/svg%3E)] focus:border-[#86b7fe] focus:ring-4 focus:ring-blue/25 focus:outline-0 xl:text-[1.75rem]',
		'form-check-label'                   => 'inline-block',
		'form-label mb-0'                    => 'mb-0 inline-block',
		'form-text'                          => 'mt-1 text-[.875em] text-ink/75',
		'form-control py-2'                  => self::FIELD . ' py-2',
		'form-control'                       => self::FIELD . ' py-1.5',
		'form-select w-auto mw-100'          => 'block w-auto max-w-full appearance-none rounded-md border border-line bg-white bg-[url(data:image/svg+xml,%3Csvg%20xmlns=%27http://www.w3.org/2000/svg%27%20viewBox=%270%200%2016%2016%27%3E%3Cpath%20fill=%27none%27%20stroke=%27%23343a40%27%20stroke-linecap=%27round%27%20stroke-linejoin=%27round%27%20stroke-width=%272%27%20d=%27m2%205%206%206%206-6%27/%3E%3C/svg%3E)] bg-[length:16px_12px] bg-[position:right_.75rem_center] bg-no-repeat py-1.5 pr-9 pl-3 text-base leading-normal font-normal text-ink focus:border-[#86b7fe] focus:ring-4 focus:ring-blue/25 focus:outline-0',
		// A field with a picture in front and a button behind it, joined into one.
		'input-group'                        => 'relative flex w-full flex-wrap items-stretch [&>*:not(:first-child)]:-ml-px [&>*:not(:first-child)]:rounded-l-none [&>*:not(:last-child)]:rounded-r-none [&>button]:relative [&>button]:z-2 [&>input]:relative [&>input]:w-[1%] [&>input]:min-w-0 [&>input]:flex-auto',
		'input-group-text'                   => 'flex items-center rounded-md border border-line bg-light px-3 py-1.5 text-center text-base leading-normal font-normal whitespace-nowrap text-ink',

		// --- Windows over the pages (Cite, Text, clipping) -------------------------
		// The light wash over the pages; the script shows and hides it.
		'modal fade bg-white bg-opacity-75' => 'top-0 left-0 z-[1055] hidden size-full overflow-x-hidden overflow-y-auto bg-white/75 outline-0',
		'modal-dialog'                      => 'pointer-events-none relative m-2 w-auto sm:mx-auto sm:my-7 sm:max-w-[500px]',
		'modal-dialog-centered'             => 'flex min-h-[calc(100%-1rem)] items-center sm:min-h-[calc(100%-3.5rem)]',
		'modal-dialog-scrollable'           => 'h-[calc(100%-1rem)] sm:h-[calc(100%-3.5rem)]',
		// The window's width; the script switches between the two.
		'modal-lg'                          => 'lg:max-w-[800px]',
		'modal-xl'                          => 'lg:max-w-[800px]! xl:max-w-[1140px]!',
		'modal-content'                     => 'pointer-events-auto relative flex max-h-full w-full flex-col overflow-hidden rounded-lg border border-black/[.175] bg-white bg-clip-padding text-ink outline-0',
		'modal-header'                      => 'flex shrink-0 items-center rounded-t-[calc(.5rem-1px)] border-b border-line p-4 [&>button]:-m-2 [&>button]:ml-auto [&>button]:p-2',
		'modal-title'                       => self::HEADING . ' mb-0 text-xl leading-normal',
		'modal-body'                        => 'relative flex-auto overflow-y-auto p-4',
		// The page a window is about. It sits on the wash, so its green is a little lighter.
		'badge text-bg-primary'             => 'inline-block rounded-md bg-brand/75 px-[.65em] py-[.35em] text-center align-baseline text-[.75em] leading-none font-bold whitespace-nowrap text-white',
		// The page number printed on the page, beside "Page 3 of 43".
		'badge text-bg-light border'        => 'inline-block rounded-md border border-line bg-light px-[.65em] py-[.35em] text-center align-baseline text-[.75em] leading-none font-bold whitespace-nowrap text-black',

		// --- Short messages over the pages ----------------------------------------
		'toast-container' => 'pointer-events-none z-[1090] w-max max-w-full [&>:not(:last-child)]:mb-6',
		'toast show'      => 'pointer-events-auto block w-[350px] max-w-full rounded-md border border-black/[.175] bg-white/85 bg-clip-padding text-sm leading-normal text-ink ' . self::SHADOW,
		'toast-body'      => 'p-3 break-words',

		// --- While a document loads, or a page is being read ------------------------
		// On a sheet whose picture is still to be drawn: the same circle in pale grey, so a
		// screenful of waiting sheets looks quiet.
		'spinner-border text-secondary opacity-25' => 'inline-block size-8 shrink-0 animate-spin rounded-full border-4 border-grey/25 border-r-transparent align-[-.125em] [animation-duration:.75s]',
		'spinner-border sm_green_color' => 'inline-block size-8 shrink-0 animate-spin rounded-full border-4 border-brand border-r-transparent align-[-.125em] [animation-duration:.75s]',

		// --- The box drawn while clipping part of a page ----------------------------
		'bg-primary bg-opacity-10' => 'bg-brand/10',
		'border border-2'          => 'border-2 border-line',

		// --- Bootstrap's helpers whose Tailwind name or size differs ----------------
		'd-flex'                 => 'flex',
		'd-inline-flex'          => 'inline-flex',
		'd-block'                => 'block',
		'd-none'                 => 'hidden!',
		'flex-column'            => 'flex-col',
		'flex-grow-1'            => 'grow',
		'flex-fill'              => 'flex-auto',
		'flex-shrink-0'          => 'shrink-0',
		'align-items-center'     => 'items-center',
		'align-items-start'      => 'items-start',
		'align-self-center'      => 'self-center',
		'justify-content-center' => 'justify-center',
		'justify-content-end'    => 'justify-end',
		'gap-3'                  => 'gap-4',
		'position-relative'      => 'relative',
		'position-absolute'      => 'absolute',
		'position-fixed'         => 'fixed!',
		'start-0'                => 'left-0',
		'top-50'                 => 'top-1/2',
		'start-50'               => 'left-1/2',
		'translate-middle'       => '-translate-x-1/2 -translate-y-1/2',
		'translate-middle-x'     => '-translate-x-1/2',
		'w-100'                  => 'w-full!',
		'h-100'                  => 'h-full!',
		'mw-100'                 => 'max-w-full',
		'm-0'                    => 'm-0!',
		'mb-3'                   => 'mb-4',
		'my-3'                   => 'my-4',
		'my-4'                   => 'my-6',
		'mt-4'                   => 'mt-6',
		'p-3'                    => 'p-4',
		'p-md-4'                 => 'md:p-6',
		'px-3'                   => 'px-4',
		'pt-3'                   => 'pt-4',
		'ps-3'                   => 'ps-4',
		'border'                 => 'border border-line',
		'border-end'             => 'border-r border-line',
		'border-bottom'          => 'border-b border-line',
		'border-primary'         => 'border-brand!',
		'rounded'                => 'rounded-md',
		'rounded-0'              => 'rounded-none!',
		'bg-body'                => 'bg-white',
		'bg-body-tertiary'       => 'bg-light',
		'shadow'                 => self::SHADOW,
		'shadow-sm'              => 'shadow-[0_.125rem_.25rem_rgb(0_0_0/.075)]',
		'text-muted'             => 'text-ink/75',
		'text-primary'           => 'text-brand!',
		'text-start'             => 'text-left',
		'text-nowrap'            => 'whitespace-nowrap',
		'text-truncate'          => 'truncate',
		'text-decoration-none'   => 'no-underline',
		'fw-bold'                => 'font-bold',
		'fw-semibold'            => 'font-semibold',
		'small'                  => 'text-[.875em]',
		'lh-1'                   => 'leading-none',
		'user-select-none'       => 'select-none',
		'user-select-all'        => 'select-all',
		'pe-none'                => 'pointer-events-none',
		'list-unstyled'          => 'list-none pl-0',
		'img-fluid'              => 'h-auto max-w-full',

		// --- Helpers with the same name and meaning in Tailwind ---------------------
		// Listed all the same: Tailwind only builds a class it can read in this file.
		'flex-wrap'       => 'flex-wrap',
		'gap-1'           => 'gap-1',
		'gap-2'           => 'gap-2',
		'top-0'           => 'top-0',
		'bottom-0'        => 'bottom-0',
		'z-3'             => 'z-3',
		'overflow-auto'   => 'overflow-auto',
		'overflow-hidden' => 'overflow-hidden',
		'w-auto'          => 'w-auto',
		'm-auto'          => 'm-auto',
		'mx-auto'         => 'mx-auto',
		'my-auto'         => 'my-auto',
		'ms-auto'         => 'ms-auto',
		'me-1'            => 'me-1',
		'me-2'            => 'me-2',
		'mb-0'            => 'mb-0',
		'mb-1'            => 'mb-1',
		'mb-2'            => 'mb-2',
		'p-0'             => 'p-0',
		'p-2'             => 'p-2',
		'px-1'            => 'px-1',
		'px-2'            => 'px-2',
		'py-1'            => 'py-1',
		'py-2'            => 'py-2',
		'pt-1'            => 'pt-1',
		'bg-white'        => 'bg-white',
		'bg-light'        => 'bg-light',
		'text-center'     => 'text-center',
		'opacity-0'       => 'opacity-0',
	];

	/**
	 * What plain parts get inside the viewer and the text under it, where Bootstrap gave them a
	 * look without any class: a paragraph's room underneath, a link's green, a label, a list of
	 * details. Written so that a class on the part itself always wins.
	 */
	private const PLAIN_PARTS = '[:where(&)_a]:text-brand [:where(&)_a]:underline [:where(&)_a:hover]:text-brand-dark [:where(&)_dd]:mb-2 [:where(&)_dd]:ml-0 [:where(&)_dt]:font-bold [:where(&)_hr]:my-4 [:where(&)_hr]:border-t [:where(&)_hr]:border-current [:where(&)_hr]:opacity-25 [:where(&)_label]:inline-block [:where(&)_p]:mb-4';

	/**
	 * The viewer's box, on top of its swapped classes: it is never taller than the screen, so
	 * its bars and the page are in view together; its pages take the Adjust bar's brightness and
	 * contrast; and on phones it runs from edge to edge of the screen. (All three were rules of
	 * the plugin's stylesheet.) The viewer is the group named "pdf".
	 */
	private const VIEWER = 'group/pdf not-prose max-h-[calc(100svh-1rem)] text-base leading-normal font-normal text-ink max-md:ml-[calc(50%-50vw+var(--scouting-pdf-scrollbar,0px)/2)] max-md:w-[calc(100vw-var(--scouting-pdf-scrollbar,0px))] [&_canvas]:[filter:var(--pdf-page-filter,none)] ' . self::PLAIN_PARTS;

	/** Room for the loading message before the document is in (a rule of the plugin's stylesheet). */
	private const BODY = 'group-[:not([data-pdf-state=ready])]/pdf:min-h-[60vh]';

	/**
	 * "Text of this document", under the pages: its headings in the site's heading font, the
	 * text itself at reading size. Its Previous page / Next page links and its Read aloud button
	 * are plain grey buttons that fill with grey (Read aloud stays filled while it is reading):
	 * they sit outside the viewer, where the plugin stylesheet's green never reached.
	 */
	private const TEXT = 'not-prose text-base leading-normal font-normal text-ink [:where(&)_h3]:mt-0 [:where(&)_h3]:mb-2 [:where(&)_h3]:font-slab [:where(&)_h3]:text-[calc(1.3rem+.6vw)] [:where(&)_h3]:leading-[1.2] [:where(&)_h3]:font-medium xl:[:where(&)_h3]:text-[1.75rem] [&_nav>:is(a,button)]:text-grey [&_nav>:is(a,button):active]:border-grey [&_nav>:is(a,button):active]:bg-grey [&_nav>:is(a,button):focus-visible]:border-grey [&_nav>:is(a,button):focus-visible]:bg-grey [&_nav>:is(a,button):focus-visible]:ring-grey/50 [&_nav>:is(a,button):hover]:border-grey [&_nav>:is(a,button):hover]:bg-grey [&_nav>button[aria-pressed=true]]:border-grey [&_nav>button[aria-pressed=true]]:bg-grey [&_nav>button[aria-pressed=true]]:text-white ' . self::PLAIN_PARTS;

	/** Extra classes for a part the plugin marks: mark name => classes. */
	private const MARKED = [
		'viewer' => self::VIEWER,
		'body'   => self::BODY,
		'text'   => self::TEXT,
	];

	/** A picture on a button, the size and place Bootstrap Icons had (was: bi fs-5 lh-1). */
	public const ICON = 'inline-block size-5 fill-current align-[-.125em]';

	/**
	 * A part's Bootstrap class names, swapped for Tailwind classes.
	 *
	 * @param string $bootstrap_classes The value of a class attribute, as the plugin prints it.
	 */
	public static function swap( string $bootstrap_classes ): string {
		$left = preg_split( '/\s+/', trim( $bootstrap_classes ), -1, PREG_SPLIT_NO_EMPTY );
		$left = is_array( $left ) ? $left : [];
		$out  = [];
		foreach ( self::swaps() as [ $names, $classes ] ) {
			if ( array_diff( $names, $left ) ) {
				continue; // not all of this key's names are on the part
			}
			$left = array_values( array_diff( $left, $names ) );
			if ( '' !== $classes ) {
				$out[] = $classes;
			}
		}
		return implode( ' ', array_merge( $left, $out ) );
	}

	/**
	 * The extra classes of a marked part ("viewer", "body", "text"), or '' for any other.
	 */
	public static function for_mark( string $mark ): string {
		return self::MARKED[ $mark ] ?? '';
	}

	/**
	 * The swap table for the plugin's script: a list of [Bootstrap names, Tailwind classes].
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function for_script(): array {
		$pairs = [];
		foreach ( self::SWAPS as $names => $classes ) {
			$pairs[] = [ $names, $classes ];
		}
		return $pairs;
	}

	/**
	 * The swap table with each key cut into its names, keys with the most names first.
	 *
	 * @return array<int, array{0: string[], 1: string}>
	 */
	private static function swaps(): array {
		static $swaps = null;
		if ( null === $swaps ) {
			$swaps = [];
			foreach ( self::SWAPS as $names => $classes ) {
				$swaps[] = [ explode( ' ', $names ), $classes ];
			}
			// usort keeps the written order of keys with the same number of names (PHP 8).
			usort( $swaps, static fn( array $a, array $b ): int => count( $b[0] ) <=> count( $a[0] ) );
		}
		return $swaps;
	}
}
