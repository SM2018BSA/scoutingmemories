<?php
/**
 * Sends the "Add a Post" form of Scouting Forms the way a browser does, and prints what was
 * saved, so two runs can be compared (before and after a change, or with this plugin off and on).
 *
 * It draws the form first, takes the security code and the spam guard's fields from what was
 * drawn, waits four seconds (the spam guard refuses anything faster), fills in the fields and
 * hands the submission to Scouting Forms' own handler. Nothing is skipped.
 *
 * THIS SAVES DATA: one entry and one memory (a post), marked as test data by Scouting Forms.
 * Mail is only written to the test site's mail log. Run it on the test site only, and remove
 * what it made with tests/forms/remove-sent.php (it prints the numbers, also of any year or
 * place term the send made).
 *
 * Arguments: 1. the title to send; 2. (optional) JSON of more posted fields, for example
 * {"smt_form_subjects":["national-jamboree-1937"]}.
 *
 * Run: ddev wp --user=smtest_historian eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/send-form.php "A test title"
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Forms\Forms\DynamicFormRenderer;
use ScoutingMemories\Forms\Models\ArchiveRepository;

global $wpdb;

const SMT_TEST_FORM = 6; // "Add a Post".

$title = (string) ( $args[0] ?? 'Taxonomy test memory' );
$more  = json_decode( (string) ( $args[1] ?? '{}' ), true );
$more  = is_array( $more ) ? $more : array();

// Scouting Memories Core has the file legacy/Taxonomy.php but its class loader's list leaves
// the class out, so on a site without the old theme a sent "Add a Post" form stops with
// 'Class "Taxonomy" not found' after the memory is saved. Until Core is corrected, this test
// loads Core's own file, unchanged, so the rest of the send can be checked.
$core_class_loaded_here = false;
if ( ! class_exists( 'Taxonomy' ) && defined( 'SM_CORE_DIR' ) && is_file( SM_CORE_DIR . '/legacy/Taxonomy.php' ) ) {
	require_once SM_CORE_DIR . '/legacy/Taxonomy.php';
	$core_class_loaded_here = true;
}

// 1. Draw the form and read what a browser would send back untouched.
$html = (string) do_shortcode( '[sm_form id="' . SMT_TEST_FORM . '"]' );
$post = array();
preg_match_all( '/<input\b[^>]*>/', $html, $inputs );
foreach ( $inputs[0] as $input ) {
	if ( ! preg_match( '/\bname="([^"]+)"/', $input, $name ) || preg_match( '/type="(checkbox|radio|submit|button|file)"/', $input ) ) {
		continue;
	}
	$value = preg_match( '/\bvalue="([^"]*)"/', $input, $found ) ? html_entity_decode( $found[1], ENT_QUOTES ) : '';
	if ( preg_match( '/^item_meta\[(\d+)\]$/', $name[1], $field ) ) {
		$post['item_meta'][ (int) $field[1] ] = $value;
	} elseif ( false === strpos( $name[1], '[' ) ) {
		$post[ $name[1] ] = $value;
	}
}
$box_drawn = false !== strpos( $html, 'data-smt-suggestions' );

// 2. A state and a council in it, the first of each by number, so every run sends the same.
$state_id   = 0;
$council_id = 0;
$states     = ArchiveRepository::getStates();
usort( $states, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
foreach ( $states as $state ) {
	$councils = ArchiveRepository::getCouncils( (int) $state['id'] );
	if ( $councils ) {
		usort( $councils, static fn( array $a, array $b ): int => (int) $a['id'] <=> (int) $b['id'] );
		$state_id   = (int) $state['id'];
		$council_id = (int) $councils[0]['id'];
		break;
	}
}
$category = preg_match( '/name="item_meta\[81\]\[\]"[^>]*value="(\d+)"|value="(\d+)"[^>]*name="item_meta\[81\]\[\]"/', $html, $found ) ? (int) ( $found[1] ?: $found[2] ) : 0;

$post['item_meta'][67]  = $title;
$post['item_meta'][81]  = array( (string) $category );
$post['item_meta'][288] = array( (string) $state_id );
$post['item_meta'][70]  = array( (string) $council_id );
$post['item_meta'][76]  = '1937';
$post['item_meta'][77]  = '1937';
$post['item_meta'][79]  = '<p>Scouts from the council went to the 1937 National Jamboree in Washington, D.C.</p>';
$post['item_meta'][234] = 'National Jamboree; Washington';
$post['item_meta'][465] = 'pending';
$post                   = array_merge( $post, $more );

$mail_before  = count( (array) get_option( 'sm_forms_test_mail_log', array() ) );
$entry_before = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}frm_items" );
$post_before  = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
$term_before  = (int) $wpdb->get_var( "SELECT MAX(term_taxonomy_id) FROM {$wpdb->term_taxonomy}" );

// 3. Send it.
sleep( 4 );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = wp_slash( $post );
$_REQUEST                  = $_POST;
$redirect                  = '';
add_filter(
	'wp_redirect',
	static function ( $location ) {
		throw new RuntimeException( 'redirect to ' . $location );
	}
);
try {
	DynamicFormRenderer::processSubmission();
} catch ( RuntimeException $stopped ) {
	$redirect = $stopped->getMessage();
}
$after = (string) do_shortcode( '[sm_form id="' . SMT_TEST_FORM . '"]' );

// 4. What was saved.
$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, item_key, name, post_id, user_id, form_id, is_draft FROM {$wpdb->prefix}frm_items WHERE id > %d AND form_id = %d ORDER BY id DESC LIMIT 1", $entry_before, SMT_TEST_FORM ), ARRAY_A );
$new   = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type, post_status FROM {$wpdb->posts} WHERE ID > %d ORDER BY ID", $post_before ), ARRAY_A );
$saved = $entry ? get_post( (int) $entry['post_id'] ) : null;

echo "== numbers (differ on every run)\n";
echo 'entry: ' . (int) ( $entry['id'] ?? 0 ) . "\n";
echo 'memory: ' . (int) ( $entry['post_id'] ?? 0 ) . "\n";
echo 'new rows in wp_posts: ' . wp_json_encode( $new ) . "\n";
// Saving a memory makes a term for a year or place no memory had before. sm_subject terms are this plugin's own and are not listed.
$made = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_taxonomy_id, tt.taxonomy, t.name FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.term_taxonomy_id > %d AND tt.taxonomy <> 'sm_subject' ORDER BY tt.term_taxonomy_id", $term_before ), ARRAY_A );
echo 'terms this send made (remove with remove-sent.php terms=...): ' . ( $made ? implode( ', ', array_map( static fn( array $t ): string => $t['term_taxonomy_id'] . ' (' . $t['taxonomy'] . ': ' . $t['name'] . ')', $made ) ) : 'none' ) . "\n";

echo "== what happened\n";
echo "Core's legacy class Taxonomy had to be loaded by this test: " . ( $core_class_loaded_here ? 'yes' : 'no' ) . "
";
echo 'suggestions box drawn in the form: ' . ( $box_drawn ? 'yes' : 'no' ) . "\n";
echo 'answer: ' . ( $redirect ? 'redirect' : ( false !== strpos( $after, 'frm_message' ) ? 'success message' : ( false !== strpos( $after, 'frm_error_style' ) ? 'ERROR SHOWN: ' . trim( wp_strip_all_tags( substr( $after, strpos( $after, 'frm_error_style' ) - 12, 400 ) ) ) : 'form shown again' ) ) ) . "\n";
echo 'mails written to the test mail log: ' . ( count( (array) get_option( 'sm_forms_test_mail_log', array() ) ) - $mail_before ) . "\n";

echo "== saved (the same on every run, when nothing changed)\n";
if ( ! $entry || ! $saved ) {
	echo "NOTHING WAS SAVED\n";
	return;
}
$ids = array( (string) $entry['id'], (string) $entry['post_id'] );
$fix = static fn( $value ): string => str_replace( $ids, array( 'ENTRY', 'MEMORY' ), is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value ) );
echo 'entry key begins smtest-: ' . ( 0 === strpos( (string) $entry['item_key'], 'smtest-' ) ? 'yes' : 'no' ) . "\n";
echo 'entry name: ' . $entry['name'] . ' | user ' . $entry['user_id'] . ' | draft ' . $entry['is_draft'] . "\n";
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT field_id, meta_value FROM {$wpdb->prefix}frm_item_metas WHERE item_id = %d ORDER BY field_id", $entry['id'] ) ) as $row ) {
	echo '  entry field ' . $row->field_id . ': ' . ( 0 === (int) $row->field_id ? '(unique id)' : $fix( $row->meta_value ) ) . "\n";
}
echo 'memory: type ' . $saved->post_type . ' | status ' . $saved->post_status . ' | author ' . $saved->post_author . ' | parent ' . $saved->post_parent . "\n";
echo 'title: ' . $saved->post_title . "\n";
echo 'text: ' . $saved->post_content . "\n";
echo 'summary: ' . $saved->post_excerpt . "\n";
$meta = get_post_meta( $saved->ID );
ksort( $meta );
foreach ( $meta as $key => $values ) {
	if ( in_array( $key, array( '_edit_lock' ), true ) ) {
		continue;
	}
	echo '  meta ' . $key . ': ' . $fix( 1 === count( $values ) ? $values[0] : $values ) . "\n";
}
$taxonomies = get_object_taxonomies( 'post' );
sort( $taxonomies );
foreach ( $taxonomies as $taxonomy ) {
	$terms = wp_get_object_terms( $saved->ID, $taxonomy, array( 'fields' => 'slugs' ) );
	if ( is_array( $terms ) && $terms ) {
		sort( $terms );
		echo '  terms ' . $taxonomy . ': ' . implode( ', ', $terms ) . "\n";
	}
}
