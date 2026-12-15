<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The class lists the discovery templates share, each written once.
 *
 * One job: names for class lists. Whatever the 2026 theme already names (its page width,
 * headings, links, buttons, cards and form fields, in Scouting_Memories_2026_UI) is taken
 * from the theme, so a change there shows here too. The rest are this plugin's own layouts.
 * Every value is a plain string of Tailwind utility classes: no stylesheet, no made-up class
 * names. The theme's Tailwind build reads this plugin's folder, which is how these classes
 * reach the site's one stylesheet.
 */
final class Ui {

	/** Cards side by side: one column on a phone, two on a tablet, three on a desktop. */
	public const GRID = 'mb-12 grid list-none grid-cols-1 gap-6 pl-0 md:grid-cols-2 lg:grid-cols-3';

	/** Smaller cards (records, categories): up to four side by side. */
	public const GRID_SMALL = 'mb-12 grid list-none grid-cols-1 gap-4 pl-0 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4';

	/** State cards: small. One under the other on a phone (so no state's name is broken in two), up to four side by side on a desktop. */
	public const GRID_STATES = 'mb-12 grid list-none grid-cols-1 gap-3 pl-0 sm:grid-cols-3 lg:grid-cols-4';

	/** Added to the theme's card when the whole card is one link. */
	public const CARD_LINK = 'h-full overflow-hidden text-ink no-underline transition-shadow duration-150 hover:border-blue hover:text-ink hover:shadow-md focus-visible:outline-3 focus-visible:outline-offset-3 focus-visible:outline-brand';

	/** Added to the theme's card when the card leads nowhere (nothing inside yet). */
	public const CARD_STILL = 'h-full bg-ink/[.03] text-grey';

	public const CARD_PICTURE     = 'block h-48 w-full object-cover';
	public const CARD_PLACEHOLDER = 'flex h-48 w-full items-center justify-center bg-brand font-slab text-6xl font-medium text-white';
	public const CARD_INNER       = 'flex flex-auto flex-col p-4';
	public const CARD_TITLE       = 'mt-0 mb-2 block font-slab text-xl leading-tight font-medium';
	public const CARD_SUBTITLE    = 'mb-2 block text-sm text-grey';
	public const CARD_TEXT        = 'mb-4 block';
	public const CARD_COUNT       = 'block text-sm text-grey';
	public const CARD_BUTTON      = 'mt-auto self-start';

	public const BREADCRUMBS       = 'mb-6 flex list-none flex-wrap items-center gap-x-2 gap-y-1 pl-0 text-sm';
	public const BREADCRUMB_DIVIDE = 'text-grey';

	public const FACTS       = 'mb-6 flex flex-wrap gap-x-8 gap-y-2';
	public const FACT_LABEL  = 'text-sm text-grey';
	public const FACT_VALUE  = 'm-0 font-medium';
	public const SECTION     = 'mb-12';
	public const LEAD        = 'mb-4';
	public const NOTICE      = 'mb-12 rounded-md border border-line bg-ink/[.03] p-4';
	public const FILTER_FORM = 'mb-6 flex flex-col gap-4 md:flex-row md:items-end';
	public const FILTER_GROW = 'md:flex-auto';
	public const CHECK_LABEL = 'flex items-center gap-2 md:pb-2';
	public const CHECK_BOX   = 'size-4';
	public const LETTERS     = 'mb-6 flex list-none flex-wrap gap-1 pl-0';
	public const LETTER      = 'block min-w-9 rounded-md border border-line bg-white px-2 py-1 text-center text-blue no-underline hover:bg-ink/[.03] hover:text-blue-link-hover';
	public const LETTER_HERE = 'block min-w-9 rounded-md border border-blue bg-blue px-2 py-1 text-center text-white no-underline';

	/** The general index: names side by side, one column on a phone, up to three on a desktop. */
	public const INDEX_LIST = 'mb-12 grid list-none grid-cols-1 gap-x-6 gap-y-2 pl-0 sm:grid-cols-2 lg:grid-cols-3';

	/** The card preview: a plain white page with a little room around the card. */
	public const PREVIEW_BODY = 'bg-white p-4';

	/** The name of a letter's place on the general index page, for the "jump to a letter" links. */
	public static function index_anchor( string $letter ): string {
		return 'smd-index-' . ( '#' === $letter ? 'other' : strtolower( $letter ) );
	}

	/**
	 * The theme's main column, as its own pages space it, with more room above on wider
	 * screens so the round logo that hangs below the header does not cover the trail of links.
	 */
	public const MAIN = 'mt-12 mb-12 md:mt-24';

	/**
	 * One of the theme's shared class lists by its name (CARD, H1, BTN...); empty when the
	 * 2026 theme is not the active theme.
	 */
	public static function theme( string $name ): string {
		$constant = 'Scouting_Memories_2026_UI::' . $name;
		return defined( $constant ) ? (string) constant( $constant ) : '';
	}

	/** Several class lists as one string, for a class attribute. */
	public static function classes( string ...$lists ): string {
		return implode( ' ', array_filter( $lists ) );
	}
}
