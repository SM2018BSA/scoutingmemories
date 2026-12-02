<?php
namespace ScoutingMemories\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin bootstrap.
 *
 * Nothing wires up unless the ACTIVE theme declares `define('SM_THEME_DELEGATES_TO_CORE', true)`
 * in its functions.php. Theme functions.php runs before the after_setup_theme action, so the
 * check below is deterministic. A theme that never declares it (the live Bootstrap theme)
 * coexists with this plugin without anything running twice.
 *
 * Formidable guard: the legacy domain classes call Formidable and Formidable Pro directly.
 * If either is missing we show an admin notice instead of fataling the whole site (the old
 * theme used to fatal).
 */
final class Plugin {

	public static function boot(): void {
		Autoloader::register();
		add_action( 'after_setup_theme', [ self::class, 'wire' ] );
		// Test sites only (never the live site): the floating box that shows the pages as another kind of user.
		Dev\RoleSwitcher::register();
		// Whatever the theme: the addresses of the site's stored files go out as https, and a picture's
		// other sizes are never offered from a place they are not.
		( new Content\StorageLinks() )->register();
	}

	public static function wire(): void {
		if ( ! defined( 'SM_THEME_DELEGATES_TO_CORE' ) || ! SM_THEME_DELEGATES_TO_CORE ) {
			return; // the active theme carries its own copies of the domain code
		}
		// The Tailwind theme has no Bootstrap: every part of the PDF viewer gets Tailwind classes
		// and SVG pictures, the parts printed with the page and the parts its script builds.
		$viewer_icons = new Pdf\ViewerIcons();
		( new Pdf\ViewerMarkup( $viewer_icons ) )->register();
		( new Pdf\ViewerScript( $viewer_icons ) )->register();
		// ...and the viewer's own stylesheet is left out: its rules are Tailwind classes too.
		( new Pdf\ViewerStylesheet() )->register();
		if ( ! self::formidable_present() ) {
			add_action( 'admin_notices', [ self::class, 'formidable_notice' ] );
			return;
		}
		self::register_domain_hooks();
	}

	private static function formidable_present(): bool {
		return class_exists( 'FrmEntryMeta' ) && class_exists( 'FrmProEntriesController' );
	}

	public static function formidable_notice(): void {
		echo '<div class="notice notice-error"><p>Scouting Memories Core: the Formidable and Formidable Pro plugins must be active. The site&#8217;s forms, views and dashboard stay switched off until they are.</p></div>';
	}

	/**
	 * Moved verbatim from the old theme's functions.php ("load formidable field hooks"),
	 * with two deliberate changes: the unused `new FrmEntryMeta / FrmAppHelper / FrmDb`
	 * instances are dropped (every call site is static), and $the_user is exported as the
	 * global the dashboard and add-* templates read.
	 */
	private static function register_domain_hooks(): void {
		require_once SM_CORE_DIR . '/legacy/compat-functions.php';
		require_once SM_CORE_DIR . '/includes/formidable-constants.php';

		$the_user = new \CurrentUser();
		$GLOBALS['the_user'] = $the_user;

		$new_user = new \NewUserEntry();
		$new_user->setup_hooks();

		$council = new \CouncilEntry();
		$council->setup_hooks();

		$lodge = new \LodgeEntry();
		$lodge->setup_hooks();

		$camp = new \CampEntry();
		$camp->setup_hooks();

		$addPost = new \PostEntry( 0, $the_user );
		$addPost->setup_hooks();

		$councilsView = new \CouncilView( ALL_COUNCILS_VIEWID );
		$councilsView->setup_hooks();

		$lodgesView = new \LodgeView( ALL_LODGES_VIEWID );
		$lodgesView->setup_hooks();

		$campsView = new \CampView( ALL_CAMPS_VIEWID );
		$campsView->setup_hooks();

		$search_form = new \SearchForm();
		$search_form->setup_hooks();

		Ajax::register();

		// The text search box: WordPress's own search, widened with the posts found through the text of
		// their PDFs (read by the OCR tool, kept with each post) and through their indexing.
		$state_names = new Search\StateNames();
		$pdf_text    = new Search\PdfText();
		// A quick-to-search copy of the PDFs' word lists; it is thrown away whenever a word list changes.
		$pdf_words = new Search\PdfWordIndex( $pdf_text );
		$pdf_words->register();
		$indexing_line = new Search\IndexingLine( $state_names );
		// The viewer plugin's own search of the PDF text stands down: this one searches it.
		add_filter( 'scouting_pdf_search_enabled', '__return_false' );
		( new Search\TextSearch( new Search\IndexingMatcher( $state_names ), $pdf_text, new Search\PdfTextMatcher( $pdf_text, $pdf_words ), new Search\PdfTextHits( $pdf_text ), new Search\PickedIndexing( $indexing_line ) ) )->register();
		// Suggestions while typing in that box, each with its PDF's cover picture.
		$covers = new Search\CoverPicture();
		$covers->register();
		( new Search\Suggestions( $covers, $indexing_line ) )->register();
		// The search form's lists of states, councils, lodges and camps: each line carries how
		// many memories it holds.
		( new Search\CountedOptions( new Search\IndexingCounts() ) )->register();
		// Each answer to the box is worked out once and kept for every visitor until something
		// searched changes, and may be used again for a few minutes without asking.
		( new Search\SavedSuggestions() )->register();
		( new Search\ReusableSuggestions() )->register();
	}
}
