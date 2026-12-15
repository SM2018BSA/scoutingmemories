<?php
// Smoke check, run with: ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/smoke.php
$s   = ScoutingMemories\Taxonomy\Plugin::services();
$api = apply_filters( 'sm_taxonomy_api', null );
echo wp_json_encode( $s->examples()->enter_national_jamborees() ), "\n";
echo wp_json_encode( $s->entries()->counts() ), ' rules: ', count( $s->rules()->current() ), "\n";
foreach ( array( 3497, 6490, 4340, 699, 3369, 3599, 6492, 5353 ) as $id ) {
	$t   = microtime( true );
	$doc = $api->build_document( $id );
	if ( ! $doc ) { echo "$id: not a memory\n"; continue; }
	$res = $api->classify( $doc, array( 'include_drafts' => true ) );
	printf( "%d \"%s\" ocr_pages=%d %.0fms\n", $id, $doc['title'], count( $doc['ocr_pages'] ?? array() ), 1000 * ( microtime( true ) - $t ) );
	foreach ( $res as $r ) {
		printf( "   %s score=%d %s rule=%s reasons=%s matches=%d\n      e.g. [%s] %s\n", $r['entry_key'], $r['score'], $r['relationship'], $r['rule_key'], implode( ',', $r['reasons'] ), $r['matches'], $r['evidence'][0]['field'] ?? '', $r['evidence'][0]['snippet'] ?? '' );
	}
}
