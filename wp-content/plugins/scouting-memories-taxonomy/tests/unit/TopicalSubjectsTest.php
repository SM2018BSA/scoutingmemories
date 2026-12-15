<?php
use PHPUnit\Framework\TestCase;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Classification\RuleSet;
use ScoutingMemories\Taxonomy\Domain\Classification\TextWeight;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Domain\Matching\FuzzyPhraseMatcher;
use ScoutingMemories\Taxonomy\Domain\Matching\NearWordIndex;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator;
use ScoutingMemories\Taxonomy\Domain\Rule\UsualRules;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;
use ScoutingMemories\Taxonomy\Domain\Text\WordForms;

/**
 * Topical subjects (a subject with no year): plural and singular, a find in the text only
 * weighed by how often and on how many pages, ruling-out words, the usual rules, and
 * near-spellings read in one pass.
 */
final class TopicalSubjectsTest extends TestCase {

	private const SCORING = array(
		'base'             => 40,
		'title_bonus'      => 35,
		'subject_bonus'    => 30,
		'proximity_bonus'  => 10,
		'supporting_bonus' => 10,
		'primary_at'       => 70,
		'secondary_at'     => 50,
	);

	/** @param array<string,mixed> $more */
	private static function entry( string $key, string $name, array $more = array() ): Entry {
		return Entry::from_array(
			$more + array(
				'entry_key'      => $key,
				'domain'         => 'camp-life',
				'canonical_name' => $name,
				'status'         => 'approved',
			)
		);
	}

	/** @return Rule[] The usual rules of an entry, validated. */
	private static function usual( Entry $entry, string $review = 'always' ): array {
		return array_map(
			static fn( array $rule ): Rule => Rule::from_array(
				array(
					'status' => 'validated',
					'review' => $review,
				) + $rule,
				self::SCORING
			),
			UsualRules::for_entry( $entry )
		);
	}

	/** @param Entry[] $entries */
	private static function set( array $entries, string $review = 'always' ): RuleSet {
		$rules = array();
		foreach ( $entries as $entry ) {
			$rules = array_merge( $rules, self::usual( $entry, $review ) );
		}
		return new RuleSet( $entries, $rules );
	}

	/** @param array<string,mixed> $data */
	private static function document( array $data ): Document {
		$data += array(
			'schema'  => Document::SCHEMA,
			'post_id' => 7,
			'title'   => '',
			'content' => '',
		);
		$data['content_hash'] = Document::hash( $data );
		return Document::from_array( $data );
	}

	/**
	 * @param string[] $texts One text for each PDF page.
	 * @return array<int,array<string,mixed>>
	 */
	private static function pages( array $texts ): array {
		$pages = array();
		foreach ( array_values( $texts ) as $index => $text ) {
			$pages[] = array(
				'page' => $index + 1,
				'text' => $text,
			);
		}
		return $pages;
	}

	/**
	 * @param array<int,array<string,mixed>> $results
	 * @return array<string,array<string,mixed>>
	 */
	private static function by_key( array $results ): array {
		return array_column( $results, null, 'entry_key' );
	}

	/** @param array<string,mixed> $result */
	private static function counts( array $result ): ?array {
		foreach ( $result['evidence'] as $item ) {
			if ( TextWeight::FIELD === $item['field'] ) {
				return $item;
			}
		}
		return null;
	}

	public function test_a_word_has_a_simple_other_number(): void {
		$this->assertSame( 'conclaves', WordForms::of_word( 'conclave' ) );
		$this->assertSame( 'conclave', WordForms::of_word( 'conclaves' ) );
		$this->assertSame( 'camporee', WordForms::of_word( 'camporees' ) );
		$this->assertSame( 'ceremonies', WordForms::of_word( 'ceremony' ) );
		$this->assertSame( 'ceremony', WordForms::of_word( 'ceremonies' ) );
		$this->assertSame( 'patches', WordForms::of_word( 'patch' ) );
		$this->assertSame( 'patch', WordForms::of_word( 'patches' ) );
		$this->assertSame( 'mailboxes', WordForms::of_word( 'mailbox' ) );
		$this->assertSame( 'mailbox', WordForms::of_word( 'mailboxes' ) );
		$this->assertSame( 'classes', WordForms::of_word( 'class' ) );
		$this->assertSame( 'class', WordForms::of_word( 'classes' ) );
		$this->assertSame( 'day', WordForms::of_word( 'days' ) );
		$this->assertSame( 'holidays', WordForms::of_word( 'holiday' ), 'a vowel before the y: only an s' );
		$this->assertSame( 'badge', WordForms::of_word( 'badges' ) );
	}

	public function test_some_words_have_no_other_number(): void {
		$this->assertNull( WordForms::of_word( 'bus' ), 'too short' );
		$this->assertNull( WordForms::of_word( '1937' ), 'a number' );
		$this->assertNull( WordForms::of_word( 'news' ), 'not a plural: "new" is another word' );
		$this->assertNull( WordForms::of_word( 'series' ) );
		$this->assertNull( WordForms::of_word( 'basis' ) );
		$this->assertNull( WordForms::of_word( 'café' ), 'only plain a to z' );
	}

	public function test_only_the_last_word_of_a_name_changes(): void {
		$this->assertSame( 'eagle scouts', WordForms::other_number( 'eagle scout' ) );
		$this->assertSame( 'merit badge', WordForms::other_number( 'merit badges' ) );
		$this->assertSame( 'camp staffs', WordForms::other_number( 'camp staff' ) );
		$this->assertNull( WordForms::other_number( 'national jamboree 1937' ) );
	}

	public function test_a_name_finds_its_plural_and_its_singular_and_says_so(): void {
		$conclave = self::entry( 'conclave', 'Conclave' );
		$camporee = self::entry( 'camporees', 'Camporees' );
		$set      = self::set( array( $conclave, $camporee ) );

		$results = self::by_key( ( new Classifier() )->classify( self::document( array( 'title' => 'Section Conclaves of the 1960s', 'content' => 'The district camporee came first.' ) ), $set ) );

		$this->assertSame( 'Conclaves', $results['conclave']['evidence'][0]['matched'] );
		$this->assertSame( 'other_number', $results['conclave']['evidence'][0]['form'] ?? '', 'the evidence says it is the plural of the name' );
		$this->assertSame( 'primary', $results['conclave']['relationship'] );
		$this->assertSame( 'conclave/names', $results['conclave']['rule_key'], 'found by the names rule, not as a misspelling' );
		$this->assertNotContains( 'fuzzy_match', $results['conclave']['reasons'] );

		$this->assertSame( 'camporee', $results['camporees']['evidence'][0]['matched'] );
		$this->assertSame( 'other_number', $results['camporees']['evidence'][0]['form'] ?? '' );
	}

	public function test_the_name_as_typed_is_not_marked_as_another_number(): void {
		$set    = self::set( array( self::entry( 'conclave', 'Conclave' ) ) );
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'The Conclave of 1962' ) ), $set )[0];
		$this->assertArrayNotHasKey( 'form', $result['evidence'][0] );
	}

	public function test_a_plural_is_found_on_word_boundaries_only(): void {
		$set = self::set( array( self::entry( 'camp', 'Camp Fire' ) ) );
		$this->assertSame( array(), ( new Classifier() )->classify( self::document( array( 'title' => 'Camp Firestone and the campfires' ) ), $set ) );
		$this->assertCount( 1, ( new Classifier() )->classify( self::document( array( 'title' => 'Songs for camp fires' ) ), $set ) );
	}

	public function test_a_form_somebody_typed_belongs_to_whoever_typed_it(): void {
		// Two unrelated subjects: one named "Explorer" (a magazine), one named "Explorers" (the programme).
		$magazine  = self::entry( 'explorer-magazine', 'Explorer' );
		$programme = self::entry( 'explorers', 'Explorers' );
		$set       = self::set( array( $magazine, $programme ) );

		$results = self::by_key( ( new Classifier() )->classify( self::document( array( 'title' => 'The Explorers of Post 12' ) ), $set ) );
		$this->assertArrayHasKey( 'explorers', $results );
		$this->assertArrayNotHasKey( 'explorer-magazine', $results, 'the plural is the other subject\'s own name' );
	}

	public function test_words_typed_into_a_rule_are_looked_for_as_typed(): void {
		$entry = self::entry( 'conclave', 'Section Meeting' );
		$rule  = Rule::from_array(
			array(
				'rule_key'   => 'conclave/words',
				'entry_key'  => 'conclave',
				'status'     => 'validated',
				'conditions' => array(
					'any' => array(
						array(
							'type'  => 'phrase',
							'field' => 'any',
							'value' => array( 'Conclave' ),
						),
					),
				),
			),
			self::SCORING
		);
		$set = new RuleSet( array( $entry ), array( $rule ) );
		$this->assertCount( 1, ( new Classifier() )->classify( self::document( array( 'title' => 'The Conclave' ) ), $set ) );
		$this->assertSame( array(), ( new Classifier() )->classify( self::document( array( 'title' => 'The Conclaves' ) ), $set ) );
	}

	public function test_one_mention_in_the_text_stays_a_passing_mention(): void {
		$set    = self::set( array( self::entry( 'camp-staff', 'Camp Staff' ) ) );
		$pages  = array_fill( 0, 12, 'The council met in March and heard the budget.' );
		$pages[4] = 'A word of thanks went to the camp staff of last summer.';
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'Council history', 'ocr_pages' => self::pages( $pages ) ) ), $set )[0];

		$this->assertSame( 'incidental', $result['relationship'] );
		$this->assertSame( 40, $result['score'] );
		$this->assertContains( 'text_only', $result['reasons'] );
		$this->assertTrue( $result['needs_review'] );

		$counts = self::counts( $result );
		$this->assertNotNull( $counts );
		$this->assertSame( 1, $counts['occurrences'] );
		$this->assertSame( 1, $counts['pages'] );
		$this->assertSame( 12, $counts['pages_read'] );
		$this->assertSame( 'Found once in the text, on 1 of 12 PDF pages, and not in the title or the Subject field.', $counts['snippet'] );
		$this->assertSame( 1, $result['matches'] );
	}

	public function test_a_document_plainly_about_the_subject_reaches_partly_about(): void {
		$set   = self::set( array( self::entry( 'camp-staff', 'Camp Staff' ) ) );
		$pages = array();
		for ( $page = 1; $page <= 12; $page++ ) {
			$pages[] = $page % 2 ? 'Every member of the camp staff reports to the camp director. The camp staff eats first.' : 'Maps of the trails and the waterfront.';
		}
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'Handbook 1958', 'ocr_pages' => self::pages( $pages ) ) ), $set )[0];

		$this->assertSame( 'secondary', $result['relationship'], 'partly about' );
		$this->assertSame( 60, $result['score'], 'base 40 + found often 10 + found on many pages 10' );
		$this->assertContains( 'text_only', $result['reasons'] );
		$this->assertTrue( $result['needs_review'] );

		$counts = self::counts( $result );
		$this->assertSame( 12, $counts['occurrences'] );
		$this->assertSame( 6, $counts['pages'] );
		$this->assertSame( 'Found 12 times in the text, on 6 of 12 PDF pages, and not in the title or the Subject field.', $counts['snippet'] );
		$this->assertSame( $counts, end( $result['evidence'] ), 'the counts are the last piece of evidence' );
	}

	public function test_often_is_measured_against_the_length_of_the_document(): void {
		$set   = self::set( array( self::entry( 'camp-staff', 'Camp Staff' ) ) );
		$pages = array_fill( 0, 200, 'The lodge held its banquet and elected officers.' );
		// Six mentions, on two pages of two hundred: often in a leaflet, a passing mention in a book.
		$pages[10] = 'The camp staff, the camp staff and the camp staff.';
		$pages[11] = 'The camp staff, the camp staff and the camp staff.';
		$result    = ( new Classifier() )->classify( self::document( array( 'title' => 'Fifty years', 'ocr_pages' => self::pages( $pages ) ) ), $set )[0];
		$this->assertSame( 'incidental', $result['relationship'] );
		$this->assertSame( 6, self::counts( $result )['occurrences'] );

		$leaflet = ( new Classifier() )->classify( self::document( array( 'title' => 'Leaflet', 'ocr_pages' => self::pages( array( $pages[10], $pages[11] ) ) ) ), $set )[0];
		$this->assertSame( 'secondary', $leaflet['relationship'] );
		$this->assertSame( 50, $leaflet['score'], 'found often; two pages are too few for "on many pages"' );
	}

	public function test_text_alone_never_makes_mainly_about_and_is_never_left_without_review(): void {
		$entry = self::entry( 'camp-staff', 'Camp Staff', array( 'supporting_terms' => array( 'waterfront' ) ) );
		// A rule that starts high and asks for no review: a person could write one.
		$rule = Rule::from_array(
			array(
				'rule_key'   => 'camp-staff/names',
				'entry_key'  => 'camp-staff',
				'status'     => 'validated',
				'auto_apply' => true,
				'review'     => 'never',
				'scoring'    => array( 'base' => 80 ),
				'conditions' => array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ),
			),
			self::SCORING
		);
		$set = new RuleSet( array( $entry ), array( $rule ) );

		$text   = ( new Classifier() )->classify( self::document( array( 'title' => 'Handbook', 'content' => str_repeat( 'The camp staff runs the waterfront. ', 9 ) ) ), $set )[0];
		$this->assertSame( 'secondary', $text['relationship'] );
		$this->assertSame( 69, $text['score'], 'held one below the rule\'s "mainly about" mark' );
		$this->assertTrue( $text['needs_review'], 'whatever the rule says' );
		$this->assertSame( 'Found 9 times in the text, and not in the title or the Subject field.', self::counts( $text )['snippet'] );

		$title = ( new Classifier() )->classify( self::document( array( 'title' => 'Camp Staff Handbook' ) ), $set )[0];
		$this->assertSame( 'primary', $title['relationship'] );
		$this->assertFalse( $title['needs_review'] );
		$this->assertNotContains( 'text_only', $title['reasons'] );
		$this->assertNull( self::counts( $title ), 'the counts are shown for a find in the text only' );
	}

	public function test_a_name_inside_a_longer_name_is_counted_once(): void {
		$set    = self::set( array( self::entry( 'camp-staff', 'Camp Staff', array( 'aliases' => array( 'Summer Camp Staff' ) ) ) ) );
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'Notes', 'content' => 'The summer camp staff met. Later the camp staff left.' ) ), $set )[0];
		$this->assertSame( 2, self::counts( $result )['occurrences'] );
	}

	public function test_a_ruling_out_word_works_for_a_topical_subject(): void {
		$entry = self::entry( 'camp-staff', 'Camp Staff', array( 'aliases' => array( 'Staff' ), 'exclusion_terms' => array( 'Sergeant' ) ) );
		$set   = self::set( array( $entry ) );

		$this->assertSame( array(), ( new Classifier() )->classify( self::document( array( 'title' => 'Staff Sergeant Miller comes home' ) ), $set ) );
		$this->assertSame( array(), ( new Classifier() )->classify( self::document( array( 'title' => 'Two Staff Sergeants visit' ) ), $set ), 'the ruling-out word in its plural' );
		$this->assertCount( 1, ( new Classifier() )->classify( self::document( array( 'title' => 'The staff of Camp Miller, 1958' ) ), $set ) );
	}

	public function test_a_ruled_out_find_is_not_counted(): void {
		$entry  = self::entry( 'camp-staff', 'Camp Staff', array( 'aliases' => array( 'Staff' ), 'exclusion_terms' => array( 'Sergeant' ) ) );
		$text   = str_repeat( 'Staff Sergeant Miller spoke. ', 8 ) . 'Then one two three four five six seven eight nine ten words on, the staff sang.';
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'Banquet', 'content' => $text ) ), self::set( array( $entry ) ) )[0];
		$this->assertSame( 1, self::counts( $result )['occurrences'] );
		$this->assertSame( 'incidental', $result['relationship'] );
	}

	public function test_the_usual_rules_are_two_drafts_made_from_the_names(): void {
		$entry = self::entry( 'camp-staff', 'Camp Staff', array( 'aliases' => array( 'Staff', 'Summer Camp Staff' ) ) );
		$rules = UsualRules::for_entry( $entry );

		$this->assertSame( array( 'camp-staff/names', 'camp-staff/near-spelling' ), array_column( $rules, 'rule_key' ) );
		$this->assertSame( 'alias_of_entry', $rules[0]['conditions']['any'][0]['type'] );
		$this->assertSame( array(), $rules[0]['conditions']['any'][0]['value'], 'the entry\'s own names, also those added later' );
		$this->assertSame( 'fuzzy', $rules[1]['conditions']['any'][0]['type'] );
		$this->assertSame( array( 'Camp Staff', 'Summer Camp Staff' ), $rules[1]['conditions']['any'][0]['value'], 'the short one-word name is left out' );
		$this->assertSame( 1, $rules[1]['conditions']['any'][0]['max_edits'] );
		$this->assertSame( 'always', $rules[0]['review'] );
		$this->assertSame( 'always', $rules[1]['review'] );

		foreach ( $rules as $rule ) {
			$this->assertArrayNotHasKey( 'status', $rule, 'saving makes it a draft' );
			$this->assertSame( array(), RuleValidator::errors( Rule::from_array( $rule, self::SCORING ) ) );
		}
	}

	public function test_a_short_one_word_name_gets_no_near_spelling_rule(): void {
		$this->assertCount( 1, UsualRules::for_entry( self::entry( 'troops', 'Troops' ) ) );
		$this->assertCount( 2, UsualRules::for_entry( self::entry( 'conclaves', 'Conclaves' ) ) );
		$this->assertFalse( UsualRules::safe_with_a_wrong_letter( 'Troop' ) );
		$this->assertTrue( UsualRules::safe_with_a_wrong_letter( 'Brotherhood' ) );
		$this->assertTrue( UsualRules::safe_with_a_wrong_letter( 'Camp Staff' ) );
	}

	public function test_a_near_spelling_of_a_topical_name_goes_to_a_historian(): void {
		$set    = self::set( array( self::entry( 'camp-staff', 'Camp Staff' ) ), 'never' );
		$result = ( new Classifier() )->classify( self::document( array( 'title' => 'The Camp Stafi of 1958' ) ), $set )[0];
		$this->assertSame( 'camp-staff/near-spelling', $result['rule_key'] );
		$this->assertContains( 'fuzzy_match', $result['reasons'] );
		$this->assertTrue( $result['needs_review'] );
		$this->assertSame( 'Camp Stafi', $result['evidence'][0]['matched'] );
	}

	public function test_the_one_pass_index_knows_the_words_one_letter_off(): void {
		$index = new NearWordIndex();
		$this->assertTrue( $index->is_empty() );
		$index->add( 'staff' );
		$index->add( 'conclave' );
		$index->add( '1937' ); // Must be spelled right: left out.
		$index->add( 'oa' );

		$this->assertTrue( $index->has( 'staff' ) );
		$this->assertFalse( $index->has( '1937' ) );
		$found = $index->among( array( 'the', 'staff', 'stafi', 'staf', 'staffs', 'stuff', 'stiffs', 'conclavc', 'enclave', '1937' ) );
		$this->assertSame( array( 1, 2, 3, 4, 5, 7 ), array_keys( $found ) );
		$this->assertSame( array( 'conclave' ), $found[7] );
	}

	public function test_the_one_pass_way_finds_exactly_what_the_phrase_by_phrase_way_finds(): void {
		$text    = 'The camp staff met. The Camp Stafi sang; the damp staff slept, the camps staff too. A camp stiff, camp staf and camp st aff. Camp staffing is not it, nor a cramp stuff. Staff camp. camp staff';
		$words   = Tokenizer::words( $text );
		$phrases = array( 'Camp Staff', 'Summer Camp Staff', 'Conclaves', 'Brotherhood Ceremony' );

		$entry = self::entry( 'camp-staff', 'Camp Staff' );
		$rule  = Rule::from_array(
			array(
				'rule_key'   => 'camp-staff/near-spelling',
				'entry_key'  => 'camp-staff',
				'conditions' => array(
					'any' => array(
						array(
							'type'      => 'fuzzy',
							'field'     => 'any',
							'value'     => $phrases,
							'max_edits' => 1,
						),
					),
				),
			),
			self::SCORING
		);
		$set = new RuleSet( array( $entry ), array( $rule ) );
		$this->assertFalse( $set->near_words()->is_empty() );

		$expected = array();
		foreach ( $phrases as $phrase ) {
			foreach ( FuzzyPhraseMatcher::find( $words, Tokenizer::words( $phrase ), 1 ) as $found ) {
				$expected[ $found[0] . '-' . $found[1] ] = true;
			}
		}
		$this->assertGreaterThan( 5, count( $expected ) );

		$result = ( new Classifier( 100 ) )->classify( self::document( array( 'title' => 'Notes', 'content' => $text ) ), $set )[0];
		$tokens = Tokenizer::tokenize( $text );
		$got    = array();
		foreach ( $result['evidence'] as $item ) {
			if ( 'content' === $item['field'] ) {
				$first = $tokens->word_at( strlen( mb_substr( $text, 0, $item['offset'], 'UTF-8' ) ) );
				$got[ $first . '-' . ( $first + count( Tokenizer::words( $item['matched'] ) ) - 1 ) ] = true;
			}
		}
		ksort( $expected );
		ksort( $got );
		$this->assertSame( array_keys( $expected ), array_keys( $got ) );
	}

	public function test_a_run_s_fingerprint_changes_with_the_classifier(): void {
		$entry = self::entry( 'camp-staff', 'Camp Staff' );
		$rules = self::usual( $entry );
		$plain = ( new RuleSet( array( $entry ), $rules ) )->hash();
		$this->assertSame( $plain, ( new RuleSet( array( $entry ), $rules ) )->hash() );
		$this->assertNotSame( $plain, ( new RuleSet( array( $entry ), $rules, array( Classifier::VERSION, Classifier::TEXT_WEIGHT ) ) )->hash() );
		$this->assertNotSame(
			( new RuleSet( array( $entry ), $rules, array( Classifier::VERSION, Classifier::TEXT_WEIGHT ) ) )->hash(),
			( new RuleSet( array( $entry ), $rules, array( Classifier::VERSION, array( 'often_at' => 9 ) + Classifier::TEXT_WEIGHT ) ) )->hash()
		);
	}
}
