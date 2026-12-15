<?php
/**
 * Prints what the test site holds of this plugin's: subjects, links, entries, rules, results,
 * jobs, batches. It reads only. Run it before and after a check that works in several
 * requests (forms.php), or before and after anything else, and compare the two lines that
 * begin PICTURE: they must be the same.
 *
 * Run: ddev wp eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/picture.php
 *
 * @package ScoutingMemories\Taxonomy
 */

require __DIR__ . '/fixture.php';

$picture = SmtTestFixture::picture();
echo 'PICTURE ' . md5( (string) wp_json_encode( $picture ) ) . "\n";
printf(
	"%d subjects, %d links between memories and subjects, %d filing batches in the log, %d memories noted as read.\nEntries: %s.\nRule versions: %s.\nJobs (number, kind, dry run, state): %s.\nResults (job, review, relationship, filed, how many):\n  %s\n",
	$picture['subjects'],
	$picture['links'],
	$picture['batches'],
	$picture['read'],
	implode( '; ', $picture['entries'] ),
	implode( '; ', $picture['rules'] ),
	implode( '; ', $picture['jobs'] ),
	implode( "\n  ", $picture['results'] )
);
