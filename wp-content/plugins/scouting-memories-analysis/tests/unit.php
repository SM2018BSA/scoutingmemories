<?php
/**
 * Unit tests of the plugin's own rules: text, counting, scoring, filing. No WordPress and
 * no database is needed, and nothing is written.
 *
 * Run (from the site's folder):  ddev exec php wp-content/plugins/scouting-memories-analysis/tests/unit.php
 * It ends with "All N checks passed." or lists what failed and ends with an error.
 */

define( 'ABSPATH', __DIR__ );
define( 'SMA_DIR', dirname( __DIR__ ) . '/' );
define( 'SMA_CONTRACT', '1.3.0' );
require SMA_DIR . 'src/Autoloader.php';
ScoutingMemories\Analysis\Autoloader::register();

use ScoutingMemories\Analysis\Application\Scan\DocumentAnalyzer;
use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Contract\ContractVersion;
use ScoutingMemories\Analysis\Domain\Coverage\Aboutness;
use ScoutingMemories\Analysis\Domain\Coverage\Breakdown;
use ScoutingMemories\Analysis\Domain\Coverage\Concentration;
use ScoutingMemories\Analysis\Domain\Coverage\Decades;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Hierarchy\DraftOrder;
use ScoutingMemories\Analysis\Domain\Recommendation\CollectionState;
use ScoutingMemories\Analysis\Domain\Hierarchy\GroupingRule;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Hierarchy\SiblingOverlap;
use ScoutingMemories\Analysis\Domain\Hierarchy\Verdict;
use ScoutingMemories\Analysis\Domain\Document\Document;
use ScoutingMemories\Analysis\Domain\Document\FilingComparison;
use ScoutingMemories\Analysis\Domain\Document\FilingFlags;
use ScoutingMemories\Analysis\Domain\Document\PdfText;
use ScoutingMemories\Analysis\Domain\Document\PublicVisibility;
use ScoutingMemories\Analysis\Domain\Document\SubjectField;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidatePlacement;
use ScoutingMemories\Analysis\Domain\Recommendation\Overlap;
use ScoutingMemories\Analysis\Domain\Recommendation\CandidateScorer;
use ScoutingMemories\Analysis\Domain\Recommendation\CardFinding;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Domain\Recommendation\DisplayName;
use ScoutingMemories\Analysis\Domain\Recommendation\LeftOutTerms;
use ScoutingMemories\Analysis\Domain\Recommendation\NameHolder;
use ScoutingMemories\Analysis\Domain\Recommendation\PhraseNesting;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Domain\Report\SubjectTidyUp;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Domain\Text\FieldFlags;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Domain\Text\PhraseExtractor;
use ScoutingMemories\Analysis\Domain\Text\PluralFolder;
use ScoutingMemories\Analysis\Domain\Text\StopWords;
use ScoutingMemories\Analysis\Domain\Text\TfIdf;

$sma_checks = 0;
$sma_failed = array();

function sma_same( string $what, $expected, $actual ): void {
	global $sma_checks, $sma_failed;
	++$sma_checks;
	if ( $expected !== $actual ) {
		$sma_failed[] = $what . "\n    expected: " . json_encode( $expected ) . "\n    got:      " . json_encode( $actual );
	}
}

function sma_true( string $what, bool $is ): void {
	sma_same( $what, true, $is );
}

// ---- Text: clean-up that keeps the original, and word splitting -------------------------

$normalizer = new Normalizer( 30 );
$original   = "The 1937 National Jamboree, Washington D.C.\nScouts' camp-\nfire at Valley Forge.";
$copy       = $original;
$runs       = $normalizer->runs( $original );
sma_same( 'Clean-up leaves the original text as it was', $copy, $original );
sma_same( 'Punctuation ends a run of words; a word split over two lines is joined', array( array( 'the', '1937', 'national', 'jamboree' ), array( 'washington', 'd' ), array( 'c' ), array( 'scouts', 'campfire', 'at', 'valley', 'forge' ) ), $runs );
sma_same( 'A phrase is made lower case with single spaces', 'national jamboree', $normalizer->phrase( '  National   JAMBOREE ' ) );
sma_same( "An apostrophe-s is dropped: the troop's flag", array( array( 'the', 'troop', 'flag' ) ), $normalizer->runs( 'the troop’s flag' ) );
sma_same( 'A "word" longer than 30 letters ends the run and is left out', array( array( 'see' ), array( 'now' ) ), $normalizer->runs( 'see ' . str_repeat( 'x', 31 ) . ' now' ) );

// ---- Text: stop words and 1- to 4-word phrases ------------------------------------------

$stop      = new StopWords( array( 'the', 'of', 'at', 'and', 'in', 'a' ) );
$extractor = new PhraseExtractor( $stop, 4, 3 );
sma_true( '"the" is a stop word', $stop->blocks( 'the' ) );
sma_true( 'A single letter is never a phrase', $stop->blocks( 'd' ) );
sma_true( '"jamboree" is not a stop word', ! $stop->blocks( 'jamboree' ) );

$counted = $extractor->count( $normalizer->runs( 'Order of the Arrow. Order of the Arrow lodge.' ) );
sma_same( 'A phrase may hold stop words inside it, but never starts or ends with one', 2, $counted['order of the arrow'] ?? 0 );
sma_true( '"of the" is not a phrase', ! isset( $counted['of the'] ) && ! isset( $counted['order of'] ) && ! isset( $counted['the arrow'] ) );
sma_same( 'Single words are counted', 2, $counted['arrow'] ?? 0 );
sma_same( 'A phrase does not cross a full stop', 0, $counted['arrow order'] ?? 0 );
sma_same( 'Four words is the longest phrase', 0, $counted['order of the arrow lodge'] ?? 0 );
sma_same( 'A phrase ending at the last word is counted', 1, $counted['arrow lodge'] ?? 0 );

$counted = $extractor->count( $normalizer->runs( 'National Jamboree 1937 at Valley Forge' ) );
sma_same( 'Known text, expected phrases', array( 'national', 'national jamboree', 'national jamboree 1937', 'jamboree', 'jamboree 1937', 'jamboree 1937 at valley', '1937 at valley', '1937 at valley forge', 'valley', 'valley forge', 'forge' ), array_keys( $counted ) );
sma_true( 'A number alone is not a phrase, but it may be part of one', ! isset( $counted['1937'] ) && isset( $counted['jamboree 1937'] ) );
sma_same( 'Words are counted with stop words', 6, PhraseExtractor::word_count( $normalizer->runs( 'National Jamboree 1937 at Valley Forge' ) ) );

// ---- Text: weight (TF-IDF) with known numbers --------------------------------------------

sma_same( 'A phrase in every memory weighs nothing', 0.0, TfIdf::weight( 5, 100, 100 ) );
sma_same( 'Once in 1 of 100 memories: ln(100)', round( log( 100 ), 4 ), round( TfIdf::weight( 1, 1, 100 ), 4 ) );
sma_same( 'Ten times in 4 of 2,000 memories: (1 + ln 10) x ln 500', round( ( 1 + log( 10 ) ) * log( 500 ), 4 ), round( TfIdf::weight( 10, 4, 2000 ), 4 ) );
sma_true( 'Rarer weighs more', TfIdf::weight( 3, 5, 1000 ) > TfIdf::weight( 3, 50, 1000 ) );

// ---- Text: singular and plural -----------------------------------------------------------

sma_same( 'jamborees and jamboree share a key', PluralFolder::key( 'jamboree' ), PluralFolder::key( 'jamborees' ) );
sma_same( 'ceremonies becomes ceremony', 'ceremony', PluralFolder::word( 'ceremonies' ) );
sma_same( 'patches becomes patch', 'patch', PluralFolder::word( 'patches' ) );
sma_same( 'A word ending in "ss" is left alone', 'compass', PluralFolder::word( 'compass' ) );
sma_same( 'A year is left alone', '1937', PluralFolder::word( '1937' ) );
sma_same( 'Each word of a phrase is folded', 'merit badge', PluralFolder::key( 'merit badges' ) );

// ---- Document: the Subject field, PDF text, who may see it ------------------------------

sma_same( 'The Subject field is split on ";" and trimmed', array( 'Camping', 'Youth organizations', 'National Jamboree' ), SubjectField::split( ' Camping ; Youth organizations;; National Jamboree ' ) );
sma_same( 'A value is compared in lower case without end punctuation', 'youth organizations', SubjectField::plain( ' Youth  Organizations. ' ) );

$pdf = PdfText::parse( "key-abc\nPage one text\f\x1A\f\fPage four text" );
sma_same( 'The first line of PDF text is the document key', 'key-abc', $pdf['key'] ?? null );
sma_same( 'Pages not read yet and empty pages are skipped; page numbers are kept; each page carries the document key (contract 5.1)', array( array( 'doc_key' => 'key-abc', 'page' => 1, 'text' => 'Page one text' ), array( 'doc_key' => 'key-abc', 'page' => 4, 'text' => 'Page four text' ) ), $pdf['pages'] ?? null );
sma_same( 'Empty PDF text is no PDF text', null, PdfText::parse( '' ) );

sma_true( 'Published, no password, no role limit: public', PublicVisibility::is_public( 'publish', '', false ) );
sma_true( 'A memory limited to a role is not public', ! PublicVisibility::is_public( 'publish', '', true ) );
sma_true( 'A memory with a password is not public', ! PublicVisibility::is_public( 'publish', 'secret', false ) );
sma_true( 'A draft is not public', ! PublicVisibility::is_public( 'draft', '', false ) );
sma_true( 'A private memory is not public', ! PublicVisibility::is_public( 'private', '', false ) );

$document = new Document( 7, 'Title', '', 'Text', array( 'Camping' ), array( 'camp' => array( 'camp_russell_385' ) ), array(), array( 'start' => 1950, 'end' => null ), null, true );
$again    = new Document( 7, 'Title', '', 'Text', array( 'Camping' ), array( 'camp' => array( 'camp_russell_385' ) ), array(), array( 'start' => 1950, 'end' => null ), null, true );
$changed  = new Document( 7, 'Title!', '', 'Text', array( 'Camping' ), array( 'camp' => array( 'camp_russell_385' ) ), array(), array( 'start' => 1950, 'end' => null ), null, true );
sma_same( 'The same memory has the same fingerprint', $document->content_hash(), $again->content_hash() );
sma_true( 'A changed title changes the fingerprint', $document->content_hash() !== $changed->content_hash() );
sma_same( 'A fingerprint is a sha1', 40, strlen( $document->content_hash() ) );
sma_same( 'The document says which shape it has', 'sm-hds/document/1', $document->to_array()['schema'] ?? '' );
sma_same( 'Without PDF text the document leaves "ocr_pages" out, as contract 5.1 says', array( 'schema', 'post_id', 'content_hash', 'title', 'excerpt', 'content', 'subject', 'terms', 'places', 'years', 'is_public' ), array_keys( $document->to_array() ) );
$with_pdf = new Document( 7, 'Title', '', 'Text', array( 'Camping' ), array( 'camp' => array( 'camp_russell_385' ) ), array(), array( 'start' => 1950, 'end' => null ), array( array( 'page' => 1, 'text' => 'A page.' ) ), true );
sma_same( 'With PDF text the document carries every part of contract 5.1, in its order', array( 'schema', 'post_id', 'content_hash', 'title', 'excerpt', 'content', 'subject', 'terms', 'places', 'years', 'ocr_pages', 'is_public' ), array_keys( $with_pdf->to_array() ) );
sma_true( 'PDF text is part of the fingerprint', $with_pdf->content_hash() !== $document->content_hash() );

// ---- Document: terms and settings -------------------------------------------------------

sma_same( 'Setting and term the same (capitals do not matter)', FilingComparison::SAME, FilingComparison::compare( array( 'Camp_Russell_385' ), array( 'camp_russell_385' ) ) );
sma_same( 'A setting but no term', FilingComparison::SETTING_ONLY, FilingComparison::compare( array( 'camp_russell_385' ), array() ) );
sma_same( 'A term but no setting', FilingComparison::TERM_ONLY, FilingComparison::compare( array( '' ), array( 'NY' ) ) );
sma_same( 'They say different things', FilingComparison::DIFFERENT, FilingComparison::compare( array( 'PA' ), array( 'NY' ) ) );
sma_same( 'Neither is there', FilingComparison::SAME, FilingComparison::compare( array(), array() ) );

$flags = FilingFlags::disagreements( array( 'state' => array( 'NY' ), 'camp' => array( 'camp_russell_385' ) ), array( 'state' => array( 'NY' ), 'lodge' => array( 'kamargo_lodge_294' ) ), array( 'state', 'council', 'camp', 'lodge' ) );
sma_same( 'State agrees', FilingComparison::SAME, FilingComparison::at( $flags, 0 ) );
sma_same( 'Camp: a setting but no term', FilingComparison::SETTING_ONLY, FilingComparison::at( $flags, 2 ) );
sma_same( 'Lodge: a term but no setting', FilingComparison::TERM_ONLY, FilingComparison::at( $flags, 3 ) );
sma_same( 'Filed under camp and lodge only', 4 | 8, FilingFlags::coverage( array( 'camp' => array( 'x' ), 'lodge' => array( 'y' ), 'state' => array() ), array( 'state' => 2, 'camp' => 4, 'lodge' => 8 ) ) );

// ---- Scan: stages and the size of one step ----------------------------------------------

sma_same( 'A quick scan skips the PDF text', array( 'typed_fields', 'vocabulary', 'count', 'prune', 'together', 'coverage', 'recommend', 'hierarchy', 'cleanup', 'done' ), ScanStage::order( ScanStage::MODE_METADATA ) );
sma_same( 'A full scan reads the PDF text after the typed fields', 'pdf_text', ScanStage::after( ScanStage::VOCABULARY, ScanStage::MODE_FULL ) );
sma_same( 'After the last stage the scan is done', ScanStage::DONE, ScanStage::after( ScanStage::CLEANUP, ScanStage::MODE_FULL ) );
sma_true( '"full" and "metadata" are the two kinds of scan', ScanStage::is_mode( 'full' ) && ScanStage::is_mode( 'metadata' ) && ! ScanStage::is_mode( 'everything' ) );

$now    = 100.0;
$budget = new StepBudget( 25, 20.0, static function () use ( &$now ): float {
	return $now;
} );
for ( $i = 0; $i < 24; $i++ ) {
	$budget->count_one();
}
sma_true( '24 memories: the step may read one more', ! $budget->is_spent() && 1 === $budget->items_left() );
$budget->count_one();
sma_true( '25 memories: the step is over', $budget->is_spent() );
$budget = new StepBudget( 25, 20.0, static function () use ( &$now ): float {
	return $now;
} );
$budget->count_one();
$now = 109.9;
sma_true( '9.9 seconds: a stage that works in slices may start another slice', ! $budget->half_time_is_up() );
$now = 110.0;
sma_true( '10 seconds, half the time: a stage that works in slices starts no new slice', $budget->half_time_is_up() && ! $budget->time_is_up() );
$now = 119.9;
sma_true( '19.9 seconds and one memory read: the step may go on', ! $budget->time_is_up() && ! $budget->is_spent() );
$now = 120.0;
sma_true( '20 seconds: the step is over even with memories left', $budget->time_is_up() && $budget->is_spent() );

// ---- Contract versions -------------------------------------------------------------------

sma_true( 'The same version fits', ContractVersion::fits( '1.0.0', '1.0.0' ) );
sma_true( 'A newer second number fits', ContractVersion::fits( '1.2.0', '1.0.0' ) );
sma_true( 'An older second number does not fit', ! ContractVersion::fits( '1.0.0', '1.1.0' ) );
sma_true( 'Another first number does not fit', ! ContractVersion::fits( '2.0.0', '1.0.0' ) );
sma_true( 'No version does not fit', ! ContractVersion::fits( '', '1.0.0' ) );

// ---- Reading one memory: typed fields above passing mentions ----------------------------

$analyzer = new DocumentAnalyzer( $normalizer, $extractor, array( 'title', 'content', 'excerpt', 'subject', 'ocr' ), 3, 1000 );
$memory   = new Document( 1, 'National Jamboree patch', 'A patch.', 'The patch was sold at the trading post.', array( 'Patches', 'National Jamboree' ), array(), array(), array( 'start' => null, 'end' => null ), array( array( 'page' => 1, 'text' => 'Trading post. Trading post. Trading post prices. The jamboree. A canoe.' ) ), true );
$typed    = $analyzer->typed( $memory );
sma_same( '"national jamboree": in the title and the Subject field, twice', array( 2, FieldFlags::TITLE | FieldFlags::SUBJECT ), $typed['phrases']['national jamboree'] ?? null );
sma_same( '"patch": title, excerpt and description', array( 3, FieldFlags::TITLE | FieldFlags::EXCERPT | FieldFlags::CONTENT ), $typed['phrases']['patch'] ?? null );
sma_same( '"patches" in the Subject field is its own phrase until candidates are chosen', array( 1, FieldFlags::SUBJECT ), $typed['phrases']['patches'] ?? null );

$known = array( 'jamboree' => true, 'trading post' => true, 'canoe' => true, 'patch' => true );
$pdf   = $analyzer->pdf( $memory, $typed['phrases'], static fn( string $phrase ): bool => isset( $known[ $phrase ] ) );
sma_same( 'Repeated three times in the PDF: the memory is about it', array( 3, FieldFlags::OCR | FieldFlags::OCR_REPEATED ), $pdf['about']['trading post'] ?? null );
sma_same( 'Typed in this memory and once in its PDF: counted with the memory, not as repeated', array( 1, FieldFlags::OCR ), $pdf['about']['jamboree'] ?? null );
sma_same( 'Known from another memory and once in this PDF: a passing mention', 1, $pdf['passing']['canoe'] ?? null );
sma_true( 'Unknown and seen fewer than three times in the PDF: dropped', ! isset( $pdf['about']['prices'] ) && ! isset( $pdf['passing']['prices'] ) );

// ---- Candidates: the score, explained ----------------------------------------------------

$scored = CandidateScorer::score(
	array(
		'public_memories'     => 50,
		'primary'             => 42,
		'secondary'           => 8,
		'all_public_memories' => 2030,
		'is_subject_value'    => false,
		'in_index'            => false,
		'same_as_term'        => false,
		'same_as_collection'  => false,
	)
);
sma_same( 'Jamboree on the test site: 35 + 20 + 11 + 12', 78, $scored['score'] );
sma_same( 'Each part of the score says its points', array( 35, 20, 11, 12 ), array_column( $scored['parts'], 'points' ) );
sma_true( 'Each part of the score says why', '' !== $scored['parts'][0]['why'] );

$passing = CandidateScorer::score( array( 'public_memories' => 400, 'primary' => 3, 'secondary' => 0, 'all_public_memories' => 2030, 'is_subject_value' => false, 'in_index' => false, 'same_as_term' => false, 'same_as_collection' => false ) );
$named   = CandidateScorer::score( array( 'public_memories' => 12, 'primary' => 12, 'secondary' => 0, 'all_public_memories' => 2030, 'is_subject_value' => true, 'in_index' => false, 'same_as_term' => false, 'same_as_collection' => false ) );
sma_true( 'Twelve titles beat four hundred passing mentions', $named['score'] > $passing['score'] );
sma_true( 'A small subject a person typed in the Subject field still scores 60 or more', $named['score'] >= 60 );

$one_more = array_column( CandidateScorer::score( array( 'public_memories' => 1300, 'primary' => 1, 'secondary' => 1, 'all_public_memories' => 2030, 'is_subject_value' => false, 'in_index' => false, 'same_as_term' => false, 'same_as_collection' => false ) )['parts'], 'why' );
sma_same( 'The sentences of a score are right for one memory, and write thousands as the rest of the page does', array( '1 public memory names it in the title or the Subject field.', '2 of the 1,300 public memories that hold it are about it; the rest mention it in passing.', 'It is in 1,300 of 2,030 public memories, so it tells memories apart.', '1 more public memory repeats it in its description or PDF text.' ), $one_more );
sma_true( 'When every memory is about it, the score does not speak of a rest', in_array( 'Every public memory that holds it is about it; none only mentions it in passing.', array_column( $named['parts'], 'why' ), true ) );
$in_index = CandidateScorer::score( array( 'public_memories' => 50, 'primary' => 42, 'secondary' => 8, 'all_public_memories' => 2030, 'is_subject_value' => false, 'in_index' => true, 'same_as_term' => true, 'same_as_collection' => false ) );
sma_same( 'In the index and the same as a term: 30 and 25 points off', 78 - 55, $in_index['score'] );

$limits = array( 'card_minimum' => 5, 'primary_card_minimum' => 15 );
$facts  = array( 'in_index' => false, 'is_category' => false, 'is_duplicate' => false, 'has_parent' => false, 'is_related' => false, 'primary' => 42, 'score' => 78 );
sma_same( 'Enough memories and a good score: a main card', 'primary', CandidatePlacement::decide( $facts, $limits ) );
sma_same( 'Already in the index', 'index_entry', CandidatePlacement::decide( array_merge( $facts, array( 'in_index' => true ) ), $limits ) );
sma_same( 'A category is a filter', 'filter', CandidatePlacement::decide( array_merge( $facts, array( 'is_category' => true ) ), $limits ) );
sma_same( 'Overlap: the very same memories share 1', 1.0, Overlap::share( 40, 40, 40 ) );
sma_same( 'Overlap: nothing in common shares 0', 0.0, Overlap::share( 40, 300, 0 ) );
sma_same( 'Overlap: 50 memories, all inside a collection of 1,400, share only 0.04: not a duplicate', 0.04, Overlap::share( 50, 1400, 50 ) );
sma_same( 'Overlap: 50 and 60 memories with 45 in both share 0.69: a duplicate', 0.69, Overlap::share( 50, 60, 45 ) );
sma_same( 'Overlap: two empty sets share 0', 0.0, Overlap::share( 0, 0, 0 ) );
sma_same( 'The same as a term', 'duplicate_candidate', CandidatePlacement::decide( array_merge( $facts, array( 'is_duplicate' => true ) ), $limits ) );
sma_same( 'Inside a wider subject', 'nested', CandidatePlacement::decide( array_merge( $facts, array( 'has_parent' => true ) ), $limits ) );
sma_same( 'Too few memories yet', 'future', CandidatePlacement::decide( array_merge( $facts, array( 'primary' => 3 ) ), $limits ) );
sma_same( 'Shares its memories with a stronger one', 'related', CandidatePlacement::decide( array_merge( $facts, array( 'is_related' => true ) ), $limits ) );
sma_same( 'Fewer than fifteen: a smaller card', 'secondary', CandidatePlacement::decide( array_merge( $facts, array( 'primary' => 9 ) ), $limits ) );
sma_same( 'Every placement of the contract has words a person reads', CandidatePlacement::PLACEMENTS, array_keys( CandidatePlacement::labels() ) );

// ---- Candidates: phrases inside phrases --------------------------------------------------

sma_true( '"national jamboree" holds "jamboree"', PhraseNesting::contains( 'national jamboree', 'jamboree' ) );
sma_true( '"jamboree" does not hold "national jamboree"', ! PhraseNesting::contains( 'jamboree', 'national jamboree' ) );
sma_true( 'Whole words only: "campfire" does not hold "camp"', ! PhraseNesting::contains( 'campfire', 'camp' ) );
sma_same( 'The wider subject is the parent', array( 'national jamboree' => 'jamboree', 'world jamboree' => 'jamboree' ), PhraseNesting::parents( array( 'jamboree' => 42, 'national jamboree' => 10, 'world jamboree' => 4, 'patch' => 30 ) ) );

$fisher = array_fill_keys( range( 1, 20 ), array( 1, FieldFlags::SUBJECT ) );
sma_same( '"fisher" is only a piece of "fisher collection" when they name the same memories', array( 'fisher' => 'fisher collection' ), PhraseNesting::pieces( array( 'fisher collection' => $fisher, 'fisher' => $fisher ), 0.85 ) );
sma_same( '"jamboree" is not a piece of "national jamboree": most jamboree memories are not national', array(), PhraseNesting::pieces( array( 'jamboree' => array_fill_keys( range( 1, 42 ), array( 1, 1 ) ), 'national jamboree' => array_fill_keys( range( 1, 10 ), array( 1, 1 ) ) ), 0.85 ) );

// ---- Candidates: the name and what is proposed -------------------------------------------

sma_same( 'The name is spelled the way most titles spell it', 'Order of the Arrow', DisplayName::from( 'order of the arrow', array( 'Order of the Arrow lodge', 'The Order of the Arrow', 'ORDER OF THE ARROW' ) ) );

$proposals = new ProposalFactory( array( 'world jamboree' => 'world-jamborees', 'jamboree' => 'national-jamborees' ), 'general' );
$entry     = $proposals->dictionary_entry( 'national jamboree', 'National Jamboree', ProposalFactory::entry_key( 'jamboree' ), array( 'national jamborees' ), array( 'valley forge' ), 'test' );
sma_same( 'A proposed subject is a candidate, never approved', 'candidate', $entry['status'] ?? '' );
sma_same( 'It is proposed for the subject taxonomy and has no term yet', array( 'sm_subject', '' ), array( $entry['taxonomy'] ?? null, $entry['term_slug'] ?? null ) );
sma_same( 'Its domain is guessed from its words', 'national-jamborees', $entry['domain'] ?? '' );
sma_same( 'A phrase with a hint gets the domain of the first hint that fits', array( 'world-jamborees', 'national-jamborees' ), array( $proposals->domain_of( '1937 world jamboree' ), $proposals->domain_of( '1937 national jamboree' ) ) );
sma_same( 'A phrase no hint fits gets the general domain, never an empty one', 'general', $proposals->domain_of( 'guides' ) );
sma_same( 'So the entry proposed for it names the general domain', 'general', $proposals->dictionary_entry( 'guides', 'Guides', '', array(), array(), 'test' )['domain'] ?? '' );
sma_same( 'An entry written with no domain is sent with the general domain', 'general', $proposals->with_domain( array( 'entry_key' => 'guides', 'domain' => '' ) )['domain'] );
sma_same( 'An entry that names a domain keeps it when sent', 'national-jamborees', $proposals->with_domain( $entry )['domain'] );
sma_same( 'It names its wider subject', ProposalFactory::entry_key( 'jamboree' ), $entry['parent_entry_key'] ?? '' );
$rule = $proposals->rule( 'national jamboree', array( 'national jamboree', 'national jamborees' ) );
sma_same( 'A proposed rule is a draft that never applies itself', array( 'draft', false ), array( $rule['status'] ?? null, $rule['auto_apply'] ?? null ) );

// ---- Subject-field tidy-up ---------------------------------------------------------------

$review = SubjectTidyUp::review(
	array(
		array( 'raw' => 'Youth organizations', 'plain' => 'youth organizations', 'memories' => 621, 'public' => 621 ),
		array( 'raw' => 'Youth Organizations', 'plain' => 'youth organizations', 'memories' => 343, 'public' => 343 ),
		array( 'raw' => 'Youth organizatinons', 'plain' => 'youth organizatinons', 'memories' => 1, 'public' => 1 ),
		array( 'raw' => 'NOAC 2022', 'plain' => 'noac 2022', 'memories' => 14, 'public' => 14 ),
		array( 'raw' => 'NOAC 2024', 'plain' => 'noac 2024', 'memories' => 3, 'public' => 3 ),
		array( 'raw' => 'Patch', 'plain' => 'patch', 'memories' => 5, 'public' => 5 ),
		array( 'raw' => 'Patches', 'plain' => 'patches', 'memories' => 9, 'public' => 9 ),
	)
);
sma_same( 'Capitals: the other spelling is listed', array( 'Youth Organizations', 'Youth organizatinons' ), $review[0]['other_spellings'] );
sma_same( 'The most used spelling is suggested for a typing slip', 'Youth organizations', $review[2]['suggested'] );
sma_same( 'The most used spelling needs no suggestion', '', $review[0]['suggested'] );
sma_same( 'Two years are two subjects', array(), $review[3]['other_spellings'] );
sma_same( 'Singular and plural are one subject; the more used is suggested', 'Patches', $review[5]['suggested'] );
sma_true( 'A value used once is marked', in_array( SubjectTidyUp::USED_ONCE, $review[2]['notes'], true ) );
sma_true( 'A value with a comma is marked', (bool) preg_grep( '/comma/', SubjectTidyUp::notes_on( 'Camping, hiking', 4 ) ) );

// ---- Decisions: what a person may choose, and when ---------------------------------------

sma_same( 'A recommendation not decided yet may be approved', '', Decision::refusal( Decision::UNDECIDED, Decision::APPROVED ) );
sma_same( 'An approved one may be rejected or taken back', '', Decision::refusal( Decision::APPROVED, Decision::REJECTED ) . Decision::refusal( Decision::APPROVED, Decision::UNDECIDED ) );
sma_true( 'What was sent on can no longer be changed', '' !== Decision::refusal( Decision::SENT, Decision::REJECTED ) && '' !== Decision::refusal( Decision::SENT, Decision::UNDECIDED ) );
sma_true( 'A person cannot choose "sent" or anything unknown', '' !== Decision::refusal( Decision::UNDECIDED, Decision::SENT ) && '' !== Decision::refusal( Decision::UNDECIDED, 'maybe' ) && ! Decision::is_choice( 'sent' ) );
sma_true( 'Approving and rejecting are announced; taking back is not', Decision::is_announced( 'approved' ) && Decision::is_announced( 'rejected' ) && ! Decision::is_announced( 'new' ) );
sma_true( 'A subject, a narrower subject and a rule go to the dictionary; a card does not', Decision::goes_to_taxonomy( 'subject' ) && Decision::goes_to_taxonomy( 'taxonomy_term' ) && Decision::goes_to_taxonomy( 'classification_rule' ) && ! Decision::goes_to_taxonomy( 'discovery_card' ) );
sma_same( 'Every state has words a person reads', array( 'new', 'approved', 'rejected', 'sent' ), array_keys( Decision::labels() ) );
sma_same( 'Every kind of recommendation has words a person reads', array( 'subject', 'taxonomy_term', 'classification_rule', 'discovery_card' ), array_keys( Decision::kinds() ) );

// ---- Answers in the shape of contract 5.7 --------------------------------------------------

sma_same( 'An answer that worked', array( 'ok' => true, 'errors' => array(), 'entry_key' => 'jamboree' ), Answer::ok( array( 'entry_key' => 'jamboree' ) ) );
sma_same( 'A refusal has a code and a message', array( 'ok' => false, 'errors' => array( array( 'code' => 'conflict', 'message' => 'Approve the subject first.' ) ) ), Answer::refusal( 'conflict', 'Approve the subject first.' ) );

// ---- Proposals of contract 1.1.0 -----------------------------------------------------------

$proposals = new ProposalFactory( array( 'jamboree' => 'national-jamborees' ), 'general' );
sma_same( 'A card proposal has exactly the entries of contract 5.6, with parent_recommendation_id', array( 'schema', 'title', 'description', 'placement', 'parent_collection_id', 'parent_recommendation_id', 'collection_type', 'source', 'show_categories', 'expected_public_count' ), array_keys( $proposals->collection( 'jamboree', 'Jamboree', 'primary', false, 50 ) ) );
sma_same( 'A card that sits inside no other card says 0', 0, $proposals->collection( 'jamboree', 'Jamboree', 'primary', false, 50 )['parent_recommendation_id'] );

// ---- The card text a visitor reads (contract 5.6, "description") ----------------------------

$card_text = $proposals->collection( 'national jamboree', 'National Jamboree', 'primary', false, 84 )['description'];
$finding   = CardFinding::in_words( 'National Jamboree', 9, 75 );
sma_same( 'A card is sent with no card text: the sentence is a historian\'s to write', '', $card_text );
sma_same( 'The finding is a sentence of its own, for the Laboratory', '9 public memories name "National Jamboree" in the title or the Subject field. 75 more repeat it in their description or PDF text.', $finding );
sma_same( 'One memory is said as one', '1 public memory names "Jamboree" in the title or the Subject field. 1 more repeats it in their description or PDF text.', CardFinding::in_words( 'Jamboree', 1, 1 ) );
sma_true( 'The finding is not in the card text', false === strpos( $card_text, 'public memories' ) && false === strpos( $card_text, 'Subject field' ) );
$old_card = array( 'title' => 'National Jamboree', 'description' => $finding, 'placement' => 'primary' );
sma_same( 'A card of an older scan that kept the finding (or a made-up sentence) as its description is sent with no card text', array( 'title' => 'National Jamboree', 'description' => '', 'placement' => 'primary' ), $proposals->with_card_text( $old_card ) );

sma_same( 'An entry proposal is a candidate, unverified', array( 'candidate', 'unverified' ), array( $proposals->dictionary_entry( 'jamboree', 'Jamboree', '', array(), array(), 'Archive analysis' )['status'], $proposals->dictionary_entry( 'jamboree', 'Jamboree', '', array(), array(), 'Archive analysis' )['verification_status'] ) );
sma_same( 'A rule proposal is a draft that never files by itself', array( 'draft', false, 'always' ), array( $proposals->rule( 'jamboree', array( 'jamboree' ) )['status'], $proposals->rule( 'jamboree', array( 'jamboree' ) )['auto_apply'], $proposals->rule( 'jamboree', array( 'jamboree' ) )['review'] ) );

// ---- Contract 1.2.0: a candidate that an approved subject already covers (5.6) -------------

$covered_entry = $proposals->dictionary_entry( 'national jamboree', 'National Jamborees', '', array(), array(), 'Archive analysis', 'national-jamborees' );
sma_same( 'An entry proposal for a covered candidate carries the approved subject\'s key', 'national-jamborees', $covered_entry['entry_key'] );
sma_same( 'Without an approved subject the key is made from the phrase, as before', 'national-jamboree', $proposals->dictionary_entry( 'national jamboree', 'National Jamboree', '', array(), array(), 'Archive analysis' )['entry_key'] );
$covered_rule = $proposals->rule( 'national jamboree', array( 'national jamboree' ), 'national-jamborees' );
sma_same( 'A rule proposal for a covered candidate carries the approved subject\'s key, and its own key begins with it', array( 'national-jamborees', 'national-jamborees/title-or-subject' ), array( $covered_rule['entry_key'], $covered_rule['rule_key'] ) );
sma_same( 'Without an approved subject the rule is keyed by the phrase, as before', array( 'national-jamboree', 'national-jamboree/title-or-subject' ), array( $proposals->rule( 'national jamboree', array( 'national jamboree' ) )['entry_key'], $proposals->rule( 'national jamboree', array( 'national jamboree' ) )['rule_key'] ) );
$covered_card = $proposals->collection( 'national jamboree', 'National Jamboree', 'primary', true, 84, 'national-jamborees' );
sma_same( 'A card for a covered candidate is fed by the approved subject\'s own term', array( array( 'taxonomy' => 'sm_subject', 'slug' => 'national-jamborees' ) ), $covered_card['source']['terms'] );
sma_same( 'When that subject has approved subjects under it, the card is a list of subjects holding that one subject', array( 'taxonomy_term_directory', 1 ), array( $covered_card['collection_type'], count( $covered_card['source']['terms'] ) ) );
sma_same( 'When it has none, the card is a list of memories', 'taxonomy_collection', $proposals->collection( 'national jamboree', 'National Jamboree', 'primary', false, 84, 'national-jamborees' )['collection_type'] );
sma_same( 'Without an approved subject the card names the slug made from the phrase, as before', 'national-jamboree', $proposals->collection( 'national jamboree', 'National Jamboree', 'primary', false, 84 )['source']['terms'][0]['slug'] );
sma_same( 'The card proposal still has exactly the entries of contract 5.6', array( 'schema', 'title', 'description', 'placement', 'parent_collection_id', 'parent_recommendation_id', 'collection_type', 'source', 'show_categories', 'expected_public_count' ), array_keys( $covered_card ) );

// ---- Contract 1.2.0: the dictionary's key wins (6.1) ---------------------------------------

sma_same( 'A rule written for one key follows the key the dictionary holds the subject under', 'national-jamborees/title-or-subject', ProposalFactory::rule_key( 'national-jamborees', 'national-jamboree/title-or-subject' ) );
sma_same( 'A rule key with no slash gets the usual ending', 'jamboree/title-or-subject', ProposalFactory::rule_key( 'jamboree', '' ) );
sma_same( 'The note kept beside a subject the dictionary already held is one fixed word', 'held', Decision::NOTE_HELD );

// ---- Contract 1.2.0: the subjects a draft collection was made without (6.2) ----------------

$left_out = LeftOutTerms::read( array( array( 'taxonomy' => 'sm_subject', 'slug' => 'national-jamboree' ), array( 'taxonomy' => 'sm_subject', 'slug' => 'national-jamboree' ), array( 'slug' => 'no-taxonomy' ), 'not a pair', array( 'taxonomy' => 'SM_Subject', 'slug' => 'World Jamboree!' ) ) );
sma_same( 'skipped_terms is read as whole pairs, each once, in plain letters', array( array( 'taxonomy' => 'sm_subject', 'slug' => 'national-jamboree' ), array( 'taxonomy' => 'sm_subject', 'slug' => 'worldjamboree' ) ), $left_out );
sma_same( 'Something that is not a list reads as nothing left out', array(), LeftOutTerms::read( 'none' ) );
sma_same( 'The pairs are kept as one short note', 'sm_subject:national-jamboree,sm_subject:worldjamboree', LeftOutTerms::to_note( $left_out ) );
sma_same( 'and read back from it', $left_out, LeftOutTerms::from_note( LeftOutTerms::to_note( $left_out ) ) );
sma_same( 'Nothing left out is an empty note, and an empty note is nothing left out', array( '', array() ), array( LeftOutTerms::to_note( array() ), LeftOutTerms::from_note( '' ) ) );
$many = array();
for ( $i = 0; $i < 30; $i++ ) {
	$many[] = array( 'taxonomy' => 'sm_subject', 'slug' => 'a-long-subject-slug-' . $i );
}
sma_true( 'A long list is cut at a whole pair and fits the column', strlen( LeftOutTerms::to_note( $many ) ) <= 191 && count( LeftOutTerms::from_note( LeftOutTerms::to_note( $many ) ) ) >= 5 && 'a-long-subject-slug-0' === LeftOutTerms::from_note( LeftOutTerms::to_note( $many ) )[0]['slug'] );
sma_same( 'Nothing left out: nothing is said', '', LeftOutTerms::in_words( array() ) );
sma_true( 'One subject left out: the person is told which, and to pick one in the draft', false !== strpos( LeftOutTerms::in_words( $left_out ), '"national-jamboree", "worldjamboree"' ) && false !== strpos( LeftOutTerms::in_words( array( $left_out[0] ) ), 'without its subject "national-jamboree"' ) && false !== strpos( LeftOutTerms::in_words( array( $left_out[0] ) ), 'pick a subject there' ) );

// ---- Which entry of the dictionary already holds a name (contract 6.1) ----------------------

$dictionary = array(
	array( 'entry_key' => 'old-jamborees', 'canonical_name' => 'National Jamboree', 'aliases' => array(), 'status' => 'deprecated' ),
	array( 'entry_key' => 'world-jamborees', 'canonical_name' => 'World Jamborees', 'aliases' => array( 'World Jamboree' ), 'status' => 'approved' ),
	array( 'entry_key' => 'national-jamborees', 'canonical_name' => 'National Jamborees', 'aliases' => array( 'National  Jamboree', 'Jamboree, National' ), 'status' => 'candidate' ),
	'not an entry',
	array( 'canonical_name' => 'No Key' ),
);
sma_same( 'A name that is another name of an entry is held by that entry, whatever the capitals and spaces', 'national-jamborees', NameHolder::among( array( 'NATIONAL JAMBOREE' ), $dictionary ) );
sma_same( 'An entry\'s own name holds too', 'world-jamborees', NameHolder::among( array( 'world jamborees' ), $dictionary ) );
sma_same( 'One of the other names that would be proposed is enough', 'world-jamborees', NameHolder::among( array( 'Jamboree Abroad', 'world jamboree' ), $dictionary ) );
sma_same( 'A deprecated entry holds nothing; an entry without a key is passed over', array( '', '' ), array( NameHolder::among( array( 'National Jamboree' ), array( $dictionary[0] ) ), NameHolder::among( array( 'No Key' ), $dictionary ) ) );
sma_same( 'A piece of a name is not the name, and no names find nothing', array( '', '', '' ), array( NameHolder::among( array( 'Jamboree' ), $dictionary ), NameHolder::among( array(), $dictionary ), NameHolder::among( array( '  ', 7 ), $dictionary ) ) );

// ---- Coverage: sets of memories, counted once ---------------------------------------------

$council = MemorySets::of( array( 1, 2, 3, 4 ) );
$camp    = MemorySets::of( array( 3, 4, 5 ) );
$lodge   = MemorySets::of( array( 4, 5, 6, 7 ) );
sma_same( 'Two sets share the memories that are in both', array( 3, 4 ), array_keys( MemorySets::both( $council, $camp ) ) );
sma_same( 'Three sets together hold each memory once: 7, not 4 + 3 + 4 = 11', 7, MemorySets::distinct( array( $council, $camp, $lodge ) ) );
sma_same( 'The memories in every one of three sets', array( 4 ), array_keys( MemorySets::every( array( $council, $camp, $lodge ) ) ) );
sma_same( 'What one set holds that another does not', array( 1, 2 ), array_keys( MemorySets::without( $council, $camp ) ) );
sma_same( 'The share two sets have in common is measured against all the memories the two hold together: 2 of 5', 0.4, round( MemorySets::share( $council, $camp ), 4 ) );
sma_same( 'No sets hold nothing', array( 0, array() ), array( MemorySets::distinct( array() ), MemorySets::every( array() ) ) );

sma_same( 'A memory in two categories is counted under both; the largest part comes first', array( 'history' => 3, 'photographs' => 2 ), Breakdown::count( $council, array( 1 => array( 'history' ), 2 => array( 'history', 'photographs' ), 3 => array( 'photographs' ), 4 => array( 'history' ) ) ) );
sma_same( 'Parts of the same size are in the order of their names', array( 'a', 'b' ), array_keys( Breakdown::count( MemorySets::of( array( 1, 2 ) ), array( 1 => array( 'b' ), 2 => array( 'a' ) ) ) ) );
sma_same( 'Memories with no part are counted apart', 1, Breakdown::without( $camp, array( 3 => array( 'NY' ), 4 => array( 'NY' ) ) ) );

sma_same( 'Start and end in one decade', array( '1930' ), Decades::of( 1935, 1937, 3 ) );
sma_same( 'A memory that spans three decades is in each of them', array( '1930', '1940', '1950' ), Decades::of( 1939, 1950, 3 ) );
sma_same( 'More decades than the most allowed: "several"', array( Decades::SEVERAL ), Decades::of( 1910, 2010, 3 ) );
sma_same( 'Only one year known: its decade', array( '1960' ), Decades::of( null, 1964, 3 ) );
sma_same( 'No year, or a year nobody could mean: "none"', array( array( Decades::NONE ), array( Decades::NONE ) ), array( Decades::of( null, null, 3 ), Decades::of( 0, 19, 3 ) ) );
sma_same( 'What a person reads for a decade', array( '1930s', 'Several periods', 'No year' ), array( Decades::label( '1930' ), Decades::label( Decades::SEVERAL ), Decades::label( Decades::NONE ) ) );

$rows = FilingRows::of( 7, true, array( 'state' => array( array( 'slug' => '336', 'name' => '336', 'name_key' => 'NY' ) ), 'camp' => array() ), array( 'start' => 1935, 'end' => 1935 ), 3 );
sma_same( 'A memory is filed under each term it carries and under its decade', array( array( 'state', '336', 'NY' ), array( 'decade', '1930', '1930' ) ), array_map( static fn( array $row ): array => array( $row['kind'], $row['slug'], $row['name_key'] ), $rows ) );

// ---- Coverage: about a subject, or a passing mention --------------------------------------

sma_true( 'In the title: about it', Aboutness::is_about( FieldFlags::TITLE ) );
sma_true( 'In the Subject field: about it', Aboutness::is_about( FieldFlags::SUBJECT ) );
sma_true( 'Only in the description: a passing mention', ! Aboutness::is_about( FieldFlags::EXCERPT ) );
sma_true( 'Only in the PDF text: a passing mention', ! Aboutness::is_about( FieldFlags::OCR ) );
$split = Aboutness::split( MemorySets::of( array( 1 ) ), array( 1 => FieldFlags::OCR, 2 => FieldFlags::TITLE | FieldFlags::OCR, 3 => FieldFlags::EXCERPT, 4 => FieldFlags::OCR ) );
sma_same( 'A memory that carries the term is about it, whatever its text says; one counted as about is never a passing mention too', array( array( 1, 2 ), array( 3, 4 ) ), array( array_keys( $split['about'] ), array_keys( $split['passing'] ) ) );

// ---- Coverage: one name that holds a large share -------------------------------------------

$names = array( 'herkimer' => MemorySets::of( range( 1, 50 ) ), 'baltimore' => MemorySets::of( range( 51, 60 ) ), 'small' => MemorySets::of( array( 61 ) ) );
sma_same( 'A name with a quarter or more of the memories of its kind is a leader; the others are not', array( 'herkimer' => 0.82 ), Concentration::leaders( $names, 61, 0.25 ) );
sma_same( 'Nothing to share out: no leader', array(), Concentration::leaders( $names, 0, 0.25 ) );
sma_same( 'Three leading names carried together by most memories of the smallest: that many', 40, Concentration::together( array( MemorySets::of( range( 1, 50 ) ), MemorySets::of( range( 5, 44 ) ), MemorySets::of( range( 1, 60 ) ) ), 0.8 ) );
sma_same( 'Rarely together, or only one name: nothing to say', array( 0, 0 ), array( Concentration::together( array( MemorySets::of( range( 1, 50 ) ), MemorySets::of( range( 45, 90 ) ) ), 0.8 ), Concentration::together( array( MemorySets::of( array( 1 ) ) ), 0.8 ) ) );

// ---- Coverage: names written with a number ------------------------------------------------

$patterns = array();
$collect  = static function ( array $lines ) use ( &$collect, &$patterns ): void {
	foreach ( $lines as $line ) {
		$patterns[ $line['key'] ] = $line['patterns'] ?? array();
		$collect( $line['children'] ?? array() );
	}
};
$collect( ScoutingMemories\Analysis\Config::hierarchy_candidates() );
$names_in = static fn( string $line, string $title ): bool => array() !== ScoutingMemories\Analysis\Domain\Coverage\NamePatterns::found_in( array( $normalizer->phrase( $title ) ), $patterns[ $line ] );
$misses   = static fn( string $line, array $titles, bool $expected ): array => array_values( array_filter( $titles, static fn( string $title ): bool => $expected !== $names_in( $line, $title ) ) );
sma_same( 'Sections and Regions: a section, area or region is found however its number is written', array(), $misses( 'sections-regions', array( 'Area IIG Conclave Neckerchief (1957)', 'Area II-G Conclave Mug (1971)', 'Second Place Individual Area 2-B Conclave Trophy', '1995 Nentico Lodge NE-4C Conclave', '1991 Nentico Lodge NE-6 Conclave', 'Section IIB Conclave Packet (1973)', 'II-B Conclave Camp Russell Mug', 'Region Two, BSA Letter', 'Standard Camper Region Three Cloth Patch' ), true ) );
sma_same( 'and not where the word means something else', array(), $misses( 'sections-regions', array( 'Pioneering Section Reprint of Boys Life Magazine', 'Camp Russell Swimming Area and Lodge Postcard', 'North Shore Area Council', 'Baltimore Area Council 220', 'Via Dolorosa Hike', 'Troop 23 Roster', 'C-130 Flight' ), false ) );
sma_same( 'Troop and Unit: a pack, post, crew, ship or den with its number is found', array(), $misses( 'troop-unit-memories', array( 'New Den Mothers of Pack 6', 'Post 6201', 'VENTURE CREW 293 HISTORY', 'Cub Pack #195' ), true ) );
sma_same( 'and not the packs on a back, a cruise ship or a post card', array(), $misses( 'troop-unit-memories', array( 'Scouts Struggle to Carry Their Packs', 'Cruise Ship Post Card', '100% Boys Life Unit Sign' ), false ) );
sma_same( 'Lodge Histories: the history of a lodge is found by the lodge\'s own name', array(), $misses( 'lodge-histories-mergers', array( 'The History of Achewon Nimat Lodge', 'The History of Wauna La-Mon\'tay Lodge', 'Lowanue Allanque Lodge #41 History Collection' ), true ) );
sma_same( 'and not the history of a council or a troop', array(), $misses( 'lodge-histories-mergers', array( 'A History of the Potawtomi Area Council 1931-2001', 'HISTORY OF TROOP 152', 'Indian Nations Council #488 Merger History' ), false ) );

sma_same( 'A phrase as whole words: not inside another word, nor in a word with a hyphen', array( 'campree' ), array_merge( ScoutingMemories\Analysis\Domain\Coverage\NamePatterns::found_in( array( 'general herkimer council campree flyer' ), array( 'campree' => ScoutingMemories\Analysis\Domain\Coverage\NamePatterns::of_phrase( 'campree' ) ) ), ScoutingMemories\Analysis\Domain\Coverage\NamePatterns::found_in( array( 'emerge merged', 'non-merge' ), array( 'merge' => ScoutingMemories\Analysis\Domain\Coverage\NamePatterns::of_phrase( 'merge' ) ) ) ) );

$near = $proposals->rule( 'camp publications', array( 'newsletter' ), '', array( 'camp', 'camps' ), array( '\bregion\s+\d' ) )['conditions']['any'];
sma_same( 'A word that counts only beside another is proposed as a "near" condition, and a pattern as a "regex" condition', array( array( 'near', array( 'camp', 'camps' ), 6 ), array( 'regex', array( '\bregion\s+\d' ) ) ), array( array( $near[0]['type'], $near[0]['with'], $near[0]['distance'] ), array( $near[1]['type'], $near[1]['value'] ) ) );

// ---- Hierarchy: the scan's number and the number visitors see ------------------------------

use ScoutingMemories\Analysis\Domain\Hierarchy\TwoNumbers;
sma_same( 'Both numbers in short: many, one, none, the same, not known', array( 'The scan found 47 memories; visitors see 39', 'The scan found 1 memory; visitors see none', 'The scan found none; visitors see 1', 'The scan found 60 memories; visitors see the same number', 'The scan found 1,731 memories; the number visitors see is on its card' ), array( TwoNumbers::in_short( 47, 39 ), TwoNumbers::in_short( 1, 0 ), TwoNumbers::in_short( 0, 1 ), TwoNumbers::in_short( 60, 60 ), TwoNumbers::in_short( 1731, null ) ) );
$split = array( 'filed' => 39, 'not_filed' => 8, 'only_filed' => 0 );
sma_same( 'A subject line says which number is which and why they differ', 'The newest scan found 47 public memories about it. Its collection shows visitors 39 now. The collection lists the memories that are filed under its subject; the scan counts the memories that name the subject in the title or the Subject field. 8 memories the scan found are not filed under it.', TwoNumbers::in_words( TwoNumbers::SUBJECT, 47, 39, $split ) );
sma_true( 'One memory is written as one, on both sides', str_ends_with( TwoNumbers::in_words( TwoNumbers::SUBJECT, 2, 2 - 1, array( 'filed' => 1, 'not_filed' => 1, 'only_filed' => 0 ) ), ' 1 memory the scan found is not filed under it.' ) && str_ends_with( TwoNumbers::in_words( TwoNumbers::SUBJECT, 1, 2, array( 'filed' => 2, 'not_filed' => 0, 'only_filed' => 1 ) ), ' 1 memory that is filed under it does not name it there.' ) );
sma_true( 'When the filings changed since the scan, it says so and gives no old number', str_ends_with( TwoNumbers::in_words( TwoNumbers::SUBJECT, 47, 41, $split ), ' Memories were filed or taken out since that scan.' ) );
sma_same( 'The same number is said to be the same', 'The newest scan found 1 public memory about it. Its collection shows visitors the same number now: 1.', TwoNumbers::in_words( TwoNumbers::SUBJECT, 1, 1 ) );
sma_true( 'A list of names, terms and a card that leads on each have their own reason', false !== strpos( TwoNumbers::in_words( TwoNumbers::NAMES, 1721, 1719, null, 'council' ), 'the scan counts every memory that carries a council' ) && false !== strpos( TwoNumbers::in_words( TwoNumbers::TERMS, 438, 446 ), 'says only "none"' ) && false !== strpos( TwoNumbers::in_words( TwoNumbers::LEADS, 1731, null ), 'does not pass that number on' ) );
sma_same( 'A published line below the smallest number says that it stays, and why', 'The newest scan found 4 public memories about it. That is fewer than 5, the smallest sub-collection, so the scan would not recommend it today. Its collection is published and stays published until a person changes it.', Verdict::kept_in_words( Verdict::NOT_ENOUGH, 4, 5, 'published' ) );
sma_true( 'An approved line with no collection says that the approval stays', str_ends_with( Verdict::kept_in_words( Verdict::NOT_ENOUGH, 1, 5, '' ), 'It was approved, and the approval stays until a person takes it back.' ) && str_starts_with( Verdict::kept_in_words( Verdict::NOT_ENOUGH, 1, 5, '' ), 'The newest scan found 1 public memory about it.' ) );

// ---- Hierarchy: recommended, not enough yet, or data that is missing ---------------------

sma_same( 'Five memories under a parent with 100, smallest sub-collection 5: recommended', Verdict::RECOMMENDED, Verdict::of( 5, 100, 5 ) );
sma_same( 'Four memories: not enough yet', Verdict::NOT_ENOUGH, Verdict::of( 4, 100, 5 ) );
sma_same( 'As many as the collection above it: it narrows nothing, so not enough', Verdict::NOT_ENOUGH, Verdict::of( 100, 100, 5 ) );
sma_same( 'A collection whose parent lists no memories of its own only needs the number', Verdict::RECOMMENDED, Verdict::of( 100, null, 5 ) );
sma_same( 'Nothing on the site to count it from: data that is missing, whatever the number', Verdict::MISSING, Verdict::of( 100, null, 5, false ) );
sma_true( 'The sentence names the number and the smallest sub-collection', false !== strpos( Verdict::in_words( Verdict::NOT_ENOUGH, 4, 100, 5 ), '4 public memories are about it' ) && false !== strpos( Verdict::in_words( Verdict::NOT_ENOUGH, 4, 100, 5 ), '5' ) );
sma_same( 'A word met often is listed, never recommended', 'Seen often, not recommended', Verdict::labels()[ Verdict::SEEN ] );

// ---- Hierarchy: how a line is shown --------------------------------------------------------

sma_same( 'A card that leads to sub-collections: cards for them', Presentation::NAVIGATION_GRID, Presentation::choose( Presentation::IS_CARD, true, false ) );
sma_same( 'Names with a way of grouping: names in groups', Presentation::GROUPED_DIRECTORY, Presentation::choose( Presentation::IS_NAMES, false, true ) );
sma_same( 'Names with no way of grouping are never an A to Z list: a list of memories', Presentation::CONTENT_LISTING, Presentation::choose( Presentation::IS_NAMES, false, false ) );
sma_same( 'The editions of an approved event', Presentation::EVENT_SERIES, Presentation::choose( Presentation::IS_SERIES, true, false ) );
sma_same( 'Memories by terms or conditions', Presentation::CONTENT_LISTING, Presentation::choose( Presentation::IS_LISTING, false, false ) );
sma_same( 'A parent with children and memories of its own', Presentation::MIXED_COLLECTION, Presentation::choose( Presentation::IS_CARD, true, false, true ) );
sma_same( 'One dominating name: its own page', Presentation::HISTORICAL_ENTITY, Presentation::choose( Presentation::IS_ONE, false, false ) );
sma_true( 'A main card is never a complete A to Z list; a line under it may be asked for one', ! Presentation::is_allowed( Presentation::ALPHABETICAL, true ) && Presentation::is_allowed( Presentation::ALPHABETICAL, false ) && ! Presentation::is_allowed( 'carousel', false ) );
sma_same( 'Each mode has its older kind of collection', array( 'navigation', 'historical_entity_directory', 'taxonomy_term_directory', 'taxonomy_collection', 'curated_collection' ), array( Presentation::collection_type( Presentation::NAVIGATION_GRID, false ), Presentation::collection_type( Presentation::GROUPED_DIRECTORY, false ), Presentation::collection_type( Presentation::EVENT_SERIES, true ), Presentation::collection_type( Presentation::CONTENT_LISTING, true ), Presentation::collection_type( Presentation::CONTENT_LISTING, false ) ) );
sma_same( 'Seven modes, each with words a person reads', 7, count( array_filter( array_map( array( Presentation::class, 'in_words' ), array_keys( Presentation::labels() ) ) ) ) );

// ---- Hierarchy: groupings and lines beside each other --------------------------------------

sma_true( 'By state: the memories carry it, two groups are enough', GroupingRule::allows( 'state', 0, 2 ) );
sma_true( 'One group is no grouping', ! GroupingRule::allows( 'state', 0, 1 ) && 'Only one group has memories. One group is no grouping.' === GroupingRule::refusal( 'state', 0, 1 ) );
sma_true( 'Active or former: only when the site lists that way of grouping', ! GroupingRule::allows( 'active_status', 0, 9 ) && GroupingRule::allows( 'active_status', 2, 0 ) && 'The site does not hold what this grouping needs.' === GroupingRule::refusal( 'active_status', 0, 9 ) );

$beside = SiblingOverlap::of( array( 'a' => MemorySets::of( range( 1, 10 ) ), 'b' => MemorySets::of( range( 3, 10 ) ), 'c' => MemorySets::of( array( 10, 11, 12, 13, 14 ) ), 'd' => MemorySets::of( array( 99 ) ) ), 0.6 );
sma_same( 'Lines that share most of their memories are flagged, most shared first; neither is dropped', array( array( 'b', 8, true ), array( 'c', 1, false ) ), array_map( static fn( array $one ): array => array( $one['key'], $one['shared'], $one['much_the_same'] ), $beside['a'] ) );
sma_same( 'A line that shares nothing has nothing beside it', array(), $beside['d'] );

// ---- Hierarchy: draft collections, parents first -------------------------------------------

$line = static fn( string $key, string $parent, bool $approved, int $collection = 0 ): array => array( 'key' => $key, 'parent_key' => $parent, 'approved' => $approved, 'collection_id' => $collection );
$plan = DraftOrder::plan( array( $line( 'oa', '', true, 6881 ), $line( 'lodges', 'oa', true ), $line( 'kamargo', 'lodges', true ), $line( 'conclaves', 'oa', false ), $line( 'camps', '', false ), $line( 'staff', 'camps', true ), $line( 'songs', 'staff', true ), $line( 'new', '', true ) ) );
sma_same(
	'A line with a collection is not made again; a line under it is made; a line under an unapproved line waits, and so does what is under that',
	array( 'oa' => DraftOrder::THERE, 'lodges' => DraftOrder::MAKE, 'kamargo' => DraftOrder::MAKE, 'conclaves' => DraftOrder::SKIPPED, 'camps' => DraftOrder::SKIPPED, 'staff' => DraftOrder::WAITS, 'songs' => DraftOrder::WAITS, 'new' => DraftOrder::MAKE ),
	array_column( $plan, 'step', 'key' )
);
sma_same( 'The steps keep the order given: a parent before the lines under it', array( 'oa', 'lodges', 'kamargo', 'conclaves', 'camps', 'staff', 'songs', 'new' ), array_column( $plan, 'key' ) );

// ---- The end ------------------------------------------------------------------------------

if ( $sma_failed ) {
	echo implode( "\n", $sma_failed ) . "\n\n" . count( $sma_failed ) . " of {$sma_checks} checks FAILED.\n";
	exit( 1 );
}
// What a collection is today, in words.
sma_same( 'A collection Discovery reports as "publish" is published', CollectionState::PUBLISHED, CollectionState::from_status( 'publish' ) );
sma_same( 'One it reports as "draft" is a draft', CollectionState::DRAFT, CollectionState::from_status( 'draft' ) );
sma_same( 'One waiting to be looked at ("pending") is not published yet: a draft', CollectionState::DRAFT, CollectionState::from_status( 'pending' ) );
sma_same( 'One in the bin is gone', CollectionState::GONE, CollectionState::from_status( 'trash' ) );
sma_same( 'One its list does not hold is gone', CollectionState::GONE, CollectionState::from_status( null ) );
sma_same( 'The marks on a line', array( 'Published', 'Draft, not published yet', 'Its collection was removed' ), array( CollectionState::label( CollectionState::PUBLISHED ), CollectionState::label( CollectionState::DRAFT ), CollectionState::label( CollectionState::GONE ) ) );
sma_same( 'The count line when all are published', '22 collections made: 22 published.', CollectionState::count_line( array( CollectionState::PUBLISHED => 22 ) ) );
sma_same( 'The count line with drafts', '22 collections made: 19 published, 3 still drafts.', CollectionState::count_line( array( CollectionState::DRAFT => 3, CollectionState::PUBLISHED => 19 ) ) );
sma_same( 'The count line with one draft and one removed', '3 collections made: 1 published, 1 still a draft, 1 removed since.', CollectionState::count_line( array( CollectionState::PUBLISHED => 1, CollectionState::DRAFT => 1, CollectionState::GONE => 1 ) ) );
sma_same( 'The count line for one', '1 collection made: 1 published.', CollectionState::count_line( array( CollectionState::PUBLISHED => 1 ) ) );
sma_same( 'The count line for none', 'No collection made from here yet.', CollectionState::count_line( array() ) );
sma_same( 'The sentence for a published collection', 'Its collection (number 8000) is published: visitors see it.', CollectionState::sentence( CollectionState::PUBLISHED, 8000 ) );
sma_same( 'The sentence for a removed collection', 'Its collection (number 8000) was removed: it is in the bin or deleted.', CollectionState::sentence( CollectionState::GONE, 8000 ) );

echo "All {$sma_checks} checks passed.\n";
