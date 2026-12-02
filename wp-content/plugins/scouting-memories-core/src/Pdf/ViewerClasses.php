<?php
namespace ScoutingMemories\Core\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The PDF viewer's look, as Tailwind class lists, each written once.
 *
 * One job: say which classes each part of the viewer wears on the Tailwind theme. The viewer
 * plugin (Scouting PDF Embedder) marks its parts with `data-pdf-viewer`, `data-pdf-role` and
 * `data-pdf-control`; the lists below are named after those marks. The sizes, spacing and
 * colours are the ones Bootstrap 5.3 gave the same parts on the old site (a card with a grey
 * header, small outlined buttons that turn the site green).
 *
 * The viewer plugin's own stylesheet (scouting-pdf-viewer.css) is not loaded on this theme
 * (see ViewerStylesheet); what it did is written here as classes too: the column of pages, the
 * page being dragged, full screen, and the layout on phones. Parts the viewer's script makes
 * itself (each page, its canvas) are dressed from their parent with arbitrary variants, and a
 * part that changes with the viewer's state reads it from the viewer, the group named "pdf"
 * (`data-pdf-state`, `:fullscreen`, and `is-expanded`, the script's own full screen for
 * browsers without one). "Phones" is the stylesheet's own step: 640px wide or less.
 *
 * Every value is a whole literal string, because Tailwind only builds classes it can read.
 */
final class ViewerClasses {

	/** The box around the whole viewer (was: card my-4 shadow-sm overflow-hidden). */
	private const VIEWER_BOX = 'group/pdf not-prose relative my-6 flex min-w-0 flex-col overflow-hidden rounded-md border border-black/[.175] bg-white break-words text-ink shadow-[0_.125rem_.25rem_rgb(0_0_0/.075)] outline-none focus-visible:ring-4 focus-visible:ring-brand/25';

	/** Full screen: the viewer is the whole screen, with square corners and no line around it. */
	private const VIEWER_FULLSCREEN = '[&:fullscreen]:m-0! [&:fullscreen]:h-screen! [&:fullscreen]:w-screen! [&:fullscreen]:max-w-none! [&:fullscreen]:rounded-none! [&:fullscreen]:border-0!';

	/** The script's own full screen (iPhone Safari has none for a part of a page): pinned over the page. */
	private const VIEWER_EXPANDED = '[&.is-expanded]:fixed! [&.is-expanded]:inset-0! [&.is-expanded]:z-[100000]! [&.is-expanded]:m-0! [&.is-expanded]:size-full! [&.is-expanded]:max-w-none! [&.is-expanded]:rounded-none! [&.is-expanded]:border-0!';

	/** Phones: the viewer runs from edge to edge of the screen, out of the page's side padding. */
	private const VIEWER_PHONE = 'max-[641px]:[&:not(.is-expanded):not(:fullscreen)]:mx-[calc(50%-50vw)]! max-[641px]:[&:not(.is-expanded):not(:fullscreen)]:w-screen! max-[641px]:[&:not(.is-expanded):not(:fullscreen)]:max-w-[100vw]! max-[641px]:[&:not(.is-expanded):not(:fullscreen)]:rounded-none! max-[641px]:[&:not(.is-expanded):not(:fullscreen)]:border-x-0!';

	/** Everything the viewer's box wears. */
	public const VIEWER = self::VIEWER_BOX . ' ' . self::VIEWER_FULLSCREEN . ' ' . self::VIEWER_EXPANDED . ' ' . self::VIEWER_PHONE;

	/**
	 * The page itself while the script's own full screen is open: it must not scroll behind the
	 * viewer. The script puts `scouting-pdf-lock` on <body>; this class answers it.
	 */
	public const BODY = '[&.scouting-pdf-lock]:overflow-hidden!';

	/**
	 * The bar of buttons (was: card-header d-flex flex-wrap align-items-center
	 * justify-content-between gap-2 py-2); its buttons gather in the middle on phones.
	 */
	private const TOOLBAR = 'flex flex-wrap items-center justify-between gap-2 border-b border-black/[.175] bg-ink/[.03] px-4 py-2 select-none max-[641px]:justify-center';

	/** One cluster of buttons in the bar (was: d-flex align-items-center gap-1). */
	private const GROUP = 'flex items-center gap-1';

	/** "3 of 43" (was: d-inline-flex align-items-center gap-1 small text-muted). */
	private const PAGE_DISPLAY = 'inline-flex items-center gap-1 text-sm leading-normal text-ink/75';

	/**
	 * The area the pages scroll in (was: position-relative overflow-auto d-flex align-items-start
	 * bg-light): never taller than most of the screen, with room around the pages.
	 */
	private const VIEWPORT = 'relative flex max-h-[85vh] items-start justify-start overflow-auto bg-light p-2 outline-none min-[641px]:p-6';

	/** While the document loads, or could not be loaded, the area keeps a height of its own. */
	private const VIEWPORT_WAITING = 'group-data-[pdf-state=loading]/pdf:min-h-[260px] group-data-[pdf-state=error]/pdf:min-h-[260px] min-[641px]:group-data-[pdf-state=loading]/pdf:min-h-[480px] min-[641px]:group-data-[pdf-state=error]/pdf:min-h-[480px]';

	/** The pages can be dragged about with the mouse: an open hand, a closed hand while dragging. */
	private const VIEWPORT_DRAG = 'group-data-[pdf-state=ready]/pdf:cursor-grab [&.is-panning]:cursor-grabbing! [&.is-panning]:select-none';

	/** In full screen the area fills what the bar of buttons leaves. */
	private const VIEWPORT_FULLSCREEN = 'group-[:fullscreen]/pdf:max-h-none! group-[:fullscreen]/pdf:flex-1! group-[.is-expanded]/pdf:max-h-none! group-[.is-expanded]/pdf:flex-1!';

	/**
	 * The column of pages: centred when the pages fit, scrolling from the left edge when they are
	 * zoomed wider than the viewer; centred top to bottom too in full screen.
	 */
	private const PAGES = 'mx-auto flex w-max min-w-full flex-none flex-col items-center gap-4 group-[:fullscreen]/pdf:my-auto group-[.is-expanded]/pdf:my-auto';

	/** One page, made by the viewer's script: a white sheet with a soft shadow. */
	private const PAGES_SHEET = '[&>[data-pdf-page]]:relative [&>[data-pdf-page]]:shrink-0 [&>[data-pdf-page]]:rounded-xs [&>[data-pdf-page]]:bg-white [&>[data-pdf-page]]:shadow-[0_1px_3px_rgb(0_0_0/.12),0_8px_24px_-8px_rgb(0_0_0/.18)]';

	/** "Page 7", shown on a sheet until its picture is drawn. */
	private const PAGES_SHEET_LABEL = '[&>[data-pdf-page]]:before:absolute [&>[data-pdf-page]]:before:inset-x-0 [&>[data-pdf-page]]:before:top-1/2 [&>[data-pdf-page]]:before:text-center [&>[data-pdf-page]]:before:text-sm [&>[data-pdf-page]]:before:text-ink/75 [&>[data-pdf-page]]:before:content-[attr(data-page-label)]';

	/** The page's picture fills its sheet, however wide the sheet is zoomed. */
	private const PAGES_CANVAS = '[&_canvas]:absolute [&_canvas]:inset-0 [&_canvas]:block [&_canvas]:size-full [&_canvas]:max-w-none! [&_canvas]:rounded-xs';

	/**
	 * "Loading document..." in the middle of the reading area (was: position-absolute top-50
	 * start-50 translate-middle d-flex flex-column align-items-center gap-2 text-muted).
	 */
	private const LOADING = 'absolute top-1/2 left-1/2 flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-2 text-sm leading-normal text-ink/75';

	/**
	 * The viewer's script writes the turning circle into the loading area itself, so the circle
	 * is dressed from its parent (was: spinner-border sm_green_color).
	 */
	private const LOADING_SPINNER = '[&>[aria-hidden]]:size-8 [&>[aria-hidden]]:animate-spin [&>[aria-hidden]]:rounded-full [&>[aria-hidden]]:border-4 [&>[aria-hidden]]:border-brand [&>[aria-hidden]]:border-r-transparent [&>[aria-hidden]]:[animation-duration:.75s]';

	/**
	 * "Unable to display this document", also written by the script: a small white card with a
	 * heading, a line of help and a green "Try again" button.
	 */
	private const LOADING_ERROR = '[&>[data-pdf-role=error]]:rounded-md [&>[data-pdf-role=error]]:border [&>[data-pdf-role=error]]:border-black/[.175] [&>[data-pdf-role=error]]:bg-white [&>[data-pdf-role=error]]:p-6 [&>[data-pdf-role=error]]:text-center [&>[data-pdf-role=error]]:text-base [&>[data-pdf-role=error]]:text-ink [&>[data-pdf-role=error]]:shadow-[0_.125rem_.25rem_rgb(0_0_0/.075)] [&_[data-pdf-role=error]>div:first-child]:mb-2 [&_[data-pdf-role=error]>div:first-child]:font-slab [&_[data-pdf-role=error]>div:first-child]:leading-tight [&_[data-pdf-role=error]>div:first-child]:font-medium [&_p]:mt-0 [&_p]:mb-4 [&_p]:text-sm [&_p]:text-ink/75 [&_[data-pdf-control=retry]]:cursor-pointer [&_[data-pdf-control=retry]]:rounded [&_[data-pdf-control=retry]]:border [&_[data-pdf-control=retry]]:border-brand [&_[data-pdf-control=retry]]:bg-brand [&_[data-pdf-control=retry]]:px-2 [&_[data-pdf-control=retry]]:py-1 [&_[data-pdf-control=retry]]:text-sm [&_[data-pdf-control=retry]]:text-white [&_[data-pdf-control=retry]:hover]:border-brand-dark [&_[data-pdf-control=retry]:hover]:bg-brand-dark';

	/**
	 * A button in the bar (was: btn btn-sm btn-outline-secondary, green on hover). The button
	 * that is switched on ("Fit width" or "Fit page") is marked aria-pressed by the script.
	 */
	private const BUTTON = 'inline-flex min-h-[2.1rem] min-w-9 cursor-pointer items-center justify-center rounded border border-grey bg-transparent px-2 py-1 text-center align-middle text-sm leading-normal font-normal whitespace-nowrap text-grey select-none transition-colors duration-150 hover:border-brand hover:bg-brand hover:text-white focus-visible:border-brand focus-visible:bg-brand focus-visible:text-white focus-visible:ring-4 focus-visible:ring-brand/50 focus-visible:outline-0 active:border-brand-dark active:bg-brand-dark active:text-white disabled:pointer-events-none disabled:opacity-65 aria-pressed:border-brand aria-pressed:bg-brand aria-pressed:text-white';

	/**
	 * The box a page number is typed in (was: form-control form-control-sm text-center). Below
	 * the widest screens its text is 16px, so a phone held sideways does not zoom in on it.
	 */
	private const PAGE_INPUT = 'block w-16 appearance-none rounded border border-line bg-white px-2 py-1 text-center text-sm leading-normal font-normal text-ink focus:border-brand focus:ring-4 focus:ring-brand/25 focus:outline-0 max-lg:text-base';

	/** "149%" (was: small text-muted text-center); phones have no room for it. */
	private const ZOOM_LEVEL = 'min-w-13 text-center text-sm leading-normal text-ink/75 max-[641px]:hidden';

	/** Parts of older viewers that are not shown (a download button; one canvas for the whole document). */
	private const NOT_SHOWN = 'hidden';

	/** Parts marked data-pdf-role="...". */
	private const ROLES = [
		'toolbar'        => self::TOOLBAR,
		'group'          => self::GROUP,
		'page-display'   => self::PAGE_DISPLAY,
		'viewport'       => self::VIEWPORT . ' ' . self::VIEWPORT_WAITING . ' ' . self::VIEWPORT_DRAG . ' ' . self::VIEWPORT_FULLSCREEN,
		'loading'        => self::LOADING . ' ' . self::LOADING_SPINNER . ' ' . self::LOADING_ERROR,
		'pages'          => self::PAGES . ' ' . self::PAGES_SHEET . ' ' . self::PAGES_SHEET_LABEL . ' ' . self::PAGES_CANVAS,
		'canvas-wrapper' => self::NOT_SHOWN,
	];

	/** Parts marked data-pdf-control="..." that are not plain buttons. */
	private const CONTROLS = [
		'page-input'  => self::PAGE_INPUT,
		'zoom-level'  => self::ZOOM_LEVEL,
		'total-pages' => '',
		'download'    => self::NOT_SHOWN,
	];

	/**
	 * The word beside a button's picture ("Previous", "Zoom in"), by the Bootstrap classes the
	 * viewer plugin gives it. Most words only show on wide screens.
	 */
	private const WORDS = [
		'd-none d-xl-inline ms-1' => 'ms-1 hidden xl:inline',
		'd-none d-xl-inline me-1' => 'me-1 hidden xl:inline',
		'ms-1'                    => 'ms-1',
	];

	/** A button's picture. */
	public const ICON = 'size-[1em] shrink-0 fill-current';

	/**
	 * The classes of a part with a role, or null when the role is not one we dress.
	 */
	public static function for_role( string $role ): ?string {
		return self::ROLES[ $role ] ?? null;
	}

	/**
	 * The classes of a control: a button unless it is listed as something else.
	 */
	public static function for_control( string $control ): string {
		return self::CONTROLS[ $control ] ?? self::BUTTON;
	}

	/**
	 * The classes of an unmarked part (a word in a button, the turning circle), from the
	 * Bootstrap classes it came with. Anything not listed gets none: its parent dresses it.
	 */
	public static function for_unmarked( string $bootstrap_classes ): string {
		return self::WORDS[ trim( $bootstrap_classes ) ] ?? '';
	}
}
