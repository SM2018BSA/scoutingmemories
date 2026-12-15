<?php
/**
 * Removes what tests/forms/send-form.php made: the entries, memories and terms whose numbers
 * are handed over, and nothing else.
 *
 * It refuses a memory that Scouting Forms did not mark as test data, and an entry whose key
 * does not begin "smtest-". A memory is deleted for good (not put in the trash), with its
 * meta and its term links, as WordPress does.
 *
 * Saving a memory can make a new place or year term (a year no memory had before). send-form.php
 * prints the numbers of the terms its send made. Such a term is removed here only when no
 * memory at all is filed under it any more, and only in the place and year taxonomies the
 * form fills. Hand the memories over in the same run or before, so the terms are free.
 *
 * Run: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/forms/remove-sent.php entries=101,102 memories=7001,7002 terms=1094,1095
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Forms\Models\EntryRepository;

global $wpdb;

$numbers = array(
	'entries'  => array(),
	'memories' => array(),
	'terms'    => array(),
);
foreach ( $args as $arg ) {
	if ( preg_match( '/^(entries|memories|terms)=([\d,]+)$/', (string) $arg, $found ) ) {
		$numbers[ $found[1] ] = array_values( array_filter( array_map( 'intval', explode( ',', $found[2] ) ) ) );
	}
}

foreach ( $numbers['memories'] as $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		echo "memory {$post_id}: not there\n";
		continue;
	}
	if ( 'post' !== $post->post_type || ! get_post_meta( $post_id, '_sm_test_data', true ) ) {
		echo "memory {$post_id}: REFUSED, it is not marked as test data\n";
		continue;
	}
	echo "memory {$post_id}: " . ( wp_delete_post( $post_id, true ) ? 'removed' : 'COULD NOT BE REMOVED' ) . "\n";
}

foreach ( $numbers['entries'] as $entry_id ) {
	$key = (string) $wpdb->get_var( $wpdb->prepare( "SELECT item_key FROM {$wpdb->prefix}frm_items WHERE id = %d", $entry_id ) );
	if ( '' === $key ) {
		echo "entry {$entry_id}: not there\n";
		continue;
	}
	if ( 0 !== strpos( $key, 'smtest-' ) ) {
		echo "entry {$entry_id}: REFUSED, its key does not begin smtest-\n";
		continue;
	}
	echo "entry {$entry_id}: " . ( EntryRepository::delete( $entry_id ) ? 'removed' : 'COULD NOT BE REMOVED' ) . "\n";
}

// Terms are named by their term_taxonomy_id, the number send-form.php prints.
foreach ( $numbers['terms'] as $link_id ) {
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT term_id, taxonomy, count FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id = %d", $link_id ) );
	if ( ! $row ) {
		echo "term {$link_id}: not there\n";
		continue;
	}
	$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $link_id ) );
	if ( ! in_array( $row->taxonomy, array( 'start_date', 'end_date', 'state', 'council', 'camp', 'lodge' ), true ) ) {
		echo "term {$link_id}: REFUSED, it is in the taxonomy {$row->taxonomy}, which the form does not fill\n";
		continue;
	}
	if ( $used > 0 || (int) $row->count > 0 ) {
		echo "term {$link_id}: REFUSED, {$used} memories are filed under it\n";
		continue;
	}
	$name = (string) get_term( (int) $row->term_id, $row->taxonomy )->name;
	echo "term {$link_id} ({$row->taxonomy}: {$name}): " . ( true === wp_delete_term( (int) $row->term_id, $row->taxonomy ) ? 'removed' : 'COULD NOT BE REMOVED' ) . "\n";
}
