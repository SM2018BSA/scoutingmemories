<?php
/**
 * The validated rules of four topical subjects find section and area numbers, units by their
 * number and the national conference however they are written, and pass over what only looks
 * like them. Tries the site's own rules on memories of its own and leaves the site as it found it.
 *
 * ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/numbered.php
 */
require_once __DIR__ . '/fixture.php';
$fixture = new SmtTestFixture();
if ( ! SmtTestFixture::may_run( 'numbered.php' ) ) { return; }
$fixture->sweep();
$before = SmtTestFixture::picture();
$s      = \ScoutingMemories\Taxonomy\Plugin::services();
$pass   = 0;
$fail   = 0;
$check  = static function ( string $what, bool $ok, $shown = null ) use ( &$pass, &$fail ): void {
	$ok ? $pass++ : $fail++;
	echo ( $ok ? 'PASS  ' : 'FAIL  ' ) . $what . ( $ok || null === $shown ? '' : '  => ' . wp_json_encode( $shown ) ) . "\n";
};
/** The best score a subject's validated rules give a memory: 0 when none finds it. */
$score = static function ( string $entry_key, int $post_id ) use ( $s ): int {
	$best = 0;
	foreach ( $s->rules()->current() as $rule ) {
		if ( $entry_key === $rule->entry_key && $rule->is_validated() ) {
			foreach ( (array) ( $s->rule_service()->preview( get_object_vars( $rule ), array( $post_id ) )['results'] ?? array() ) as $result ) {
				$best = max( $best, (int) $result['score'] );
			}
		}
	}
	return $best;
};

$sections = 'sections-and-regions';
$units    = 'troop-and-unit-memories';
$cases    = array(
	$sections                    => array(
		'found'  => array( 'IIG Third Place Trophy', 'II-B Mug', 'Area 2-B Trophy', 'Section 2-B Trophy', 'Area 2 & 3 Neckerchief', 'NE-6 Conclave', 'NE-4C Conclave', 'Area IIG Neckerchief', 'Region Seven Guidebook' ),
		'passed' => array( 'Swimming Area in the Lake', 'World War II Badge', 'Chapter IV of the Handbook', 'Boy Scout Handbook Volume VII', 'Vic and the Canoe', 'Y2K Patch', 'Baltimore Area Council 220' ),
	),
	$units                       => array(
		'found'  => array( 'Den Mothers of Pack 6', '1975 Post 113 Olympics', 'Post 6201', 'VENTURE CREW 293 HISTORY', 'Post No. 46 Patch', 'Pack #12 Banquet' ),
		'passed' => array( 'American Legion Post 90 Dinner', 'Dinner at Post 90, American Legion', 'VFW Post 6201 Hall', 'Camp Trading Post 1975', 'Post Card (1975-10)', 'Post 1945 Uniform', 'Scouts Carry Their Packs', 'New Scout Post at Oswego' ),
	),
	'national-conferences'       => array(
		'found'  => array( 'National Order of the Arrow Conference Mug (1992)', 'National OA Conference 1990', 'National Conference Order of the Arrow Mug' ),
		'passed' => array( 'Order of the Arrow Conference Buckle', 'Area Conference at a National Forest' ),
	),
	'camporees-and-local-events' => array(
		'found'  => array( 'Council Campree Flyer' ),
		'passed' => array( 'Council Campfire Flyer' ),
	),
);
foreach ( $cases as $entry_key => $lists ) {
	foreach ( $lists as $want => $titles ) {
		foreach ( $titles as $title ) {
			$is = $score( $entry_key, $fixture->memory( $title ) );
			$check( $entry_key . ( 'found' === $want ? ' finds ' : ' passes over ' ) . '"' . $title . '"', 'found' === $want ? $is >= 70 : $is < 70, $is );
		}
	}
}

$text = $fixture->memory( 'a letter', array(), array( 'content' => 'He joined Post 113 in spring. The area in which they lived was small. World War IIB notes.' ) );
$check( 'in the text only, "Post 113" and "area in" are not taken for a unit or an area', 0 === $score( $units, $text ) && 0 === $score( $sections, $text ), array( $score( $units, $text ), $score( $sections, $text ) ) );

$fixture->remove();
$check( 'end: the site is as it was found', SmtTestFixture::picture() === $before );
echo "\n$pass passed, $fail failed\n" . ( $fail ? "$fail CHECKS FAILED\n" : "ALL CHECKS PASSED\n" );
