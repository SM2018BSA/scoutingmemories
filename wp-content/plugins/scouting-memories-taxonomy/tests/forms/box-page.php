<?php
/**
 * Prints a page that holds the "Add a Post" form exactly as Scouting Forms draws it for a
 * signed-in historian, so the "Suggested subjects" box can be watched in a browser by
 * someone who is not signed in to the test site.
 *
 * The form's HTML, the theme's stylesheet, Scouting Forms' own script and this plugin's script
 * are the real ones. One thing is changed: the box's code is swapped for a code made for a
 * visitor, because the browser that opens the page is not signed in. The page is for looking
 * and for trying the box; do not send the form from it.
 *
 * It needs at least one approved subject with a validated rule (see tests/integration/forms.php).
 *
 * Run (test site only), then open the page and delete the file afterwards:
 *   ddev wp --user=smtest_historian eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-page.php > wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-page.html
 *   https://sm-forms.ddev.site/wp-content/plugins/scouting-memories-taxonomy/tests/forms/box-page.html
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;

$html = (string) do_shortcode( '[sm_form id="6"]' );

wp_set_current_user( 0 );
$visitor_code = wp_create_nonce( FormSuggestions::CODE_ACTION );
$html         = (string) preg_replace_callback(
	'/data-smt-config="([^"]*)"/',
	static function ( array $found ) use ( $visitor_code ): string {
		$config         = (array) json_decode( html_entity_decode( $found[1], ENT_QUOTES ), true );
		$config['code'] = $visitor_code;
		$config['rest'] = '';
		return 'data-smt-config="' . esc_attr( (string) wp_json_encode( $config ) ) . '"';
	},
	$html
);

$theme   = esc_url( get_stylesheet_directory_uri() . '/style.css' );
$forms   = esc_url( plugins_url( 'scouting-forms/assets/js/forms-front.js' ) );
$own     = esc_url( plugins_url( 'assets/js/form-suggestions.js', SMT_FILE ) );
$has_box = false !== strpos( $html, 'data-smt-suggestions' );

// A command line run knows nothing of https, so the addresses are corrected for the browser.
$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
ob_start(
	static fn( string $page ): string => str_replace( array( 'http://' . $host, 'http:\/\/' . $host ), array( 'https://' . $host, 'https:\/\/' . $host ), $page )
);
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
echo '<title>Test page: the Suggested subjects box</title><link rel="stylesheet" href="' . $theme . '"></head>';
echo '<body class="bg-white text-ink"><main class="mx-auto max-w-3xl p-4">';
echo '<p class="mb-4 text-sm text-grey">Test page. The form below is a copy for looking at the Suggested subjects box' . ( $has_box ? '' : ' (THE FORM HAS NO BOX: no approved subject has a validated rule)' ) . '. Do not send it.</p>';
echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the form as Scouting Forms draws it.
echo '</main><script src="' . $forms . '"></script><script src="' . $own . '"></script></body></html>' . "\n";
