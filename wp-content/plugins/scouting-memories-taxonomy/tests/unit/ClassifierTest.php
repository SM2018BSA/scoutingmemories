<?php
use PHPUnit\Framework\TestCase;
use ScoutingMemories\Taxonomy\Domain\Classification\Classifier;
use ScoutingMemories\Taxonomy\Domain\Classification\RuleSet;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Document\Document;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;

/**
 * The classifier, with a small made-up dictionary: a parent subject, two dated editions
 * under it, and one unrelated subject that shares a word.
 */
final class ClassifierTest extends TestCase {

	private const SCORING = array(
		'base'             => 40,
		'title_bonus'      => 35,
		'subject_bonus'    => 25,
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
				'domain'         => 'national-jamborees',
				'canonical_name' => $name,
			)
		);
	}

	/**
	 * @param array<string,mixed> $conditions
	 * @param array<string,mixed> $more
	 */
	private static function rule( string $key, array $conditions, array $more = array() ): Rule {
		return Rule::from_array(
			$more + array(
				'rule_key'   => $key,
				'entry_key'  => explode( '/', $key )[0],
				'conditions' => $conditions,
			),
			self::SCORING
		);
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

	private static function set( bool $approved = false, bool $validated = false ): RuleSet {
		$status  = $approved ? 'approved' : 'candidate';
		$rule    = $validated ? 'validated' : 'draft';
		$entries = array(
			self::entry( 'national-jamborees', 'National Jamborees', array( 'aliases' => array( 'National Jamboree' ), 'exclusion_terms' => array( 'World Jamboree' ), 'status' => $status ) ),
			self::entry( 'national-jamboree-1937', '1937 National Jamboree', array( 'parent_entry_key' => 'national-jamborees', 'date_start' => '1937-06-30', 'date_end' => '1937-07-09', 'supporting_terms' => array( 'Washington' ), 'status' => $status ) ),
			self::entry( 'national-jamboree-1950', '1950 National Jamboree', array( 'parent_entry_key' => 'national-jamborees', 'date_start' => '1950-06-27', 'date_end' => '1950-07-06', 'status' => $status ) ),
			self::entry( 'camp-jamboree', 'Camp Jamboree', array( 'domain' => 'camps', 'aliases' => array( 'Jamboree Neckerchief' ), 'status' => $status ) ),
		);
		$names   = array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) );
		$rules   = array(
			self::rule( 'national-jamborees/mentions', $names, array( 'status' => $rule ) ),
			self::rule( 'national-jamboree-1937/names', $names, array( 'status' => $rule, 'review' => 'below_primary' ) ),
			self::rule( 'national-jamboree-1950/names', $names, array( 'status' => $rule ) ),
			self::rule( 'camp-jamboree/names', $names, array( 'status' => $rule ) ),
		);
		return new RuleSet( $entries, $rules );
	}

	/**
	 * @param array<int,array<string,mixed>> $results
	 * @return array<string,array<string,mixed>>
	 */
	private static function by_key( array $results ): array {
		return array_column( $results, null, 'entry_key' );
	}

	public function test_a_name_in_the_title_is_a_primary_result_in_the_contracts_shape(): void {
		$document = self::document( array( 'title' => 'Scouts at the 1937 National Jamboree', 'content' => 'A photograph taken in Washington.' ) );
		$results  = self::by_key( ( new Classifier() )->classify( $document, self::set() ) );

		$this->assertArrayHasKey( 'national-jamboree-1937', $results );
		$result = $results['national-jamboree-1937'];
		$this->assertSame( 'sm-hds/classification-result/1', $result['schema'] );
		$this->assertSame( 7, $result['post_id'] );
		$this->assertSame( 'sm_subject', $result['taxonomy'] );
		$this->assertSame( 'national-jamboree-1937/names', $result['rule_key'] );
		$this->assertSame( 85, $result['score'], 'base 40 + title 35 + supporting word 10' );
		$this->assertSame( 'primary', $result['relationship'] );
		$this->assertSame( $document->content_hash(), $result['content_hash'] );
		$this->assertSame( 'title', $result['evidence'][0]['field'] );
		$this->assertSame( '1937 National Jamboree', $result['evidence'][0]['matched'] );
		$this->assertArrayNotHasKey( '_hits', $result );
	}

	public function test_the_wider_subject_is_left_out_when_its_edition_is_found(): void {
		$document = self::document( array( 'title' => 'Scouts at the 1937 National Jamboree' ) );
		$results  = self::by_key( ( new Classifier() )->classify( $document, self::set() ) );
		$this->assertArrayNotHasKey( 'national-jamborees', $results );
	}

	public function test_a_candidate_subject_or_a_draft_rule_always_needs_review(): void {
		$document = self::document( array( 'title' => 'Scouts at the 1937 National Jamboree' ) );
		$result   = self::by_key( ( new Classifier() )->classify( $document, self::set() ) )['national-jamboree-1937'];
		$this->assertTrue( $result['needs_review'] );
		$this->assertContains( 'rule_not_validated', $result['reasons'] );
		$this->assertContains( 'entry_not_approved', $result['reasons'] );
		$this->assertSame( '', $result['term_slug'] );
	}

	public function test_an_approved_subject_with_a_validated_rule_can_go_without_review(): void {
		$document = self::document( array( 'title' => 'Scouts at the 1937 National Jamboree' ) );
		$result   = self::by_key( ( new Classifier() )->classify( $document, self::set( true, true ) ) )['national-jamboree-1937'];
		$this->assertFalse( $result['needs_review'], 'the rule says: review only below primary' );
		$this->assertSame( array(), $result['reasons'] );
		$this->assertSame( 'national-jamboree-1937', $result['term_slug'] );
	}

	public function test_a_name_only_in_the_text_is_a_passing_mention(): void {
		$document = self::document( array( 'title' => 'Lodge history', 'content' => 'Two members went to the 1950 National Jamboree that summer.' ) );
		$result   = self::by_key( ( new Classifier() )->classify( $document, self::set() ) )['national-jamboree-1950'];
		$this->assertSame( 40, $result['score'] );
		$this->assertSame( 'incidental', $result['relationship'] );
		$this->assertSame( 'content', $result['evidence'][0]['field'] );
	}

	public function test_a_ruling_out_word_close_by_stops_the_match(): void {
		$document = self::document( array( 'title' => 'The World Jamboree and the National Jamboree compared' ) );
		$results  = self::by_key( ( new Classifier() )->classify( $document, self::set() ) );
		$this->assertArrayNotHasKey( 'national-jamborees', $results );
	}

	public function test_a_year_that_is_no_known_edition_is_flagged(): void {
		$document = self::document( array( 'title' => 'Patch from the 1941 National Jamboree' ) );
		$result   = self::by_key( ( new Classifier() )->classify( $document, self::set( true, true ) ) )['national-jamborees'];
		$this->assertContains( 'unknown_entity', $result['reasons'] );
		$this->assertTrue( $result['needs_review'] );
	}

	public function test_words_that_fit_two_unrelated_subjects_are_ambiguous(): void {
		$set = new RuleSet(
			array(
				self::entry( 'camp-jamboree', 'Camp Jamboree', array( 'domain' => 'camps', 'aliases' => array( 'Jamboree Neckerchief' ) ) ),
				self::entry( 'neckerchiefs', 'Neckerchiefs', array( 'domain' => 'insignia', 'aliases' => array( 'Neckerchief' ) ) ),
			),
			array(
				self::rule( 'camp-jamboree/names', array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ) ),
				self::rule( 'neckerchiefs/names', array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ) ),
			)
		);
		$results = self::by_key( ( new Classifier() )->classify( self::document( array( 'title' => 'A Jamboree Neckerchief' ) ), $set ) );
		$this->assertSame( 'ambiguous', $results['camp-jamboree']['relationship'] );
		$this->assertSame( 'ambiguous', $results['neckerchiefs']['relationship'] );
		$this->assertContains( 'ambiguous_match', $results['neckerchiefs']['reasons'] );
	}

	public function test_a_misspelling_is_found_only_by_a_fuzzy_rule_and_always_needs_review(): void {
		$entry    = self::entry( 'national-jamboree-1937', '1937 National Jamboree', array( 'status' => 'approved' ) );
		$fuzzy    = self::rule( 'national-jamboree-1937/near-spelling', array( 'any' => array( array( 'type' => 'fuzzy', 'value' => 'National Jamboree', 'max_edits' => 1 ) ) ), array( 'status' => 'validated', 'review' => 'never' ) );
		$document = self::document( array( 'title' => 'The first National Jamborce' ) );

		$results = ( new Classifier() )->classify( $document, new RuleSet( array( $entry ), array( $fuzzy ) ) );
		$this->assertCount( 1, $results );
		$this->assertContains( 'fuzzy_match', $results[0]['reasons'] );
		$this->assertTrue( $results[0]['needs_review'], 'a rule cannot switch this safeguard off' );

		$exact = self::rule( 'national-jamboree-1937/names', array( 'any' => array( array( 'type' => 'phrase', 'value' => 'National Jamboree' ) ) ) );
		$this->assertSame( array(), ( new Classifier() )->classify( $document, new RuleSet( array( $entry ), array( $exact ) ) ) );
	}

	public function test_nearness_a_pattern_and_the_none_group(): void {
		$entry = self::entry( 'national-jamboree-1950', '1950 National Jamboree' );
		$near  = self::rule( 'national-jamboree-1950/year-near', array( 'any' => array( array( 'type' => 'near', 'value' => 'Jamboree', 'with' => '1950', 'distance' => 4 ) ) ) );
		$set   = new RuleSet( array( $entry ), array( $near ) );

		$close = ( new Classifier() )->classify( self::document( array( 'content' => 'The Jamboree held in 1950 at Valley Forge' ) ), $set );
		$far   = ( new Classifier() )->classify( self::document( array( 'content' => 'The Jamboree was a great one and many years after it, in 1950, he wrote' ) ), $set );
		$this->assertCount( 1, $close );
		$this->assertSame( 50, $close[0]['score'], 'base 40 + nearness 10' );
		$this->assertSame( array(), $far );

		$pattern = self::rule( 'national-jamboree-1950/pattern', array( 'any' => array( array( 'type' => 'regex', 'value' => 'jamboree\s+of\s+1950' ) ), 'none' => array( array( 'type' => 'phrase', 'value' => 'World' ) ) ) );
		$set     = new RuleSet( array( $entry ), array( $pattern ) );
		$this->assertCount( 1, ( new Classifier() )->classify( self::document( array( 'content' => 'At the Jamboree of 1950.' ) ), $set ) );
		$this->assertSame( array(), ( new Classifier() )->classify( self::document( array( 'content' => 'At the World Jamboree of 1950.' ) ), $set ) );
	}

	public function test_the_memorys_years_must_lie_inside_the_rules_years(): void {
		$entry = self::entry( 'national-jamboree-1957', '1957 National Jamboree', array( 'date_start' => '1957-07-12' ) );
		$rule  = self::rule( 'national-jamboree-1957/name-and-date', array( 'all' => array( array( 'type' => 'phrase', 'value' => 'National Jamboree' ), array( 'type' => 'year_between', 'from' => 1957, 'to' => 1957 ) ) ) );
		$set   = new RuleSet( array( $entry ), array( $rule ) );

		$dated = ( new Classifier() )->classify( self::document( array( 'title' => 'National Jamboree', 'years' => array( 'start' => 1957, 'end' => 1957 ) ) ), $set );
		$wide  = ( new Classifier() )->classify( self::document( array( 'title' => 'National Jamboree', 'years' => array( 'start' => 1900, 'end' => 2021 ) ) ), $set );
		$none  = ( new Classifier() )->classify( self::document( array( 'title' => 'National Jamboree' ) ), $set );
		$this->assertCount( 1, $dated );
		$this->assertSame( array(), $wide, 'a memory dated 1900 to 2021 says nothing about 1957' );
		$this->assertSame( array(), $none );
	}

	public function test_a_memory_dated_wholly_apart_from_the_subject_is_a_date_conflict(): void {
		$entry = self::entry( 'national-jamboree-1937', '1937 National Jamboree', array( 'date_start' => '1937-06-30', 'date_end' => '1937-07-09', 'status' => 'approved' ) );
		$rule  = self::rule( 'national-jamboree-1937/names', array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ), array( 'status' => 'validated', 'review' => 'never' ) );
		$set   = new RuleSet( array( $entry ), array( $rule ) );

		$clash = ( new Classifier() )->classify( self::document( array( 'title' => '1937 National Jamboree', 'years' => array( 'start' => 1960, 'end' => 1961 ) ) ), $set );
		$fits  = ( new Classifier() )->classify( self::document( array( 'title' => '1937 National Jamboree', 'years' => array( 'start' => 1930, 'end' => 1940 ) ) ), $set );
		$this->assertContains( 'date_conflict', $clash[0]['reasons'] );
		$this->assertTrue( $clash[0]['needs_review'] );
		$this->assertSame( array(), $fits[0]['reasons'] );
		$this->assertFalse( $fits[0]['needs_review'] );
	}

	public function test_terms_and_places_are_facts_with_evidence(): void {
		$entry = self::entry( 'michigan-papers', 'Michigan papers', array( 'domain' => 'places' ) );
		$rule  = self::rule( 'michigan-papers/filed', array( 'all' => array( array( 'type' => 'has_term', 'value' => 'category:newsletters' ), array( 'type' => 'place_is', 'value' => 'sf:state:326' ) ) ) );
		$set   = new RuleSet( array( $entry ), array( $rule ) );

		$yes = ( new Classifier() )->classify( self::document( array( 'title' => 'x', 'terms' => array( 'category' => array( 'newsletters' ) ), 'places' => array( array( 'kind' => 'state', 'ref' => 'sf:state:326', 'name' => 'Michigan' ) ) ) ), $set );
		$no  = ( new Classifier() )->classify( self::document( array( 'title' => 'x', 'terms' => array( 'category' => array( 'newsletters' ) ) ) ), $set );
		$this->assertCount( 1, $yes );
		$this->assertSame( array( 'terms', 'places' ), array_column( $yes[0]['evidence'], 'field' ) );
		$this->assertSame( array(), $no );
	}

	public function test_a_term_condition_can_ask_for_any_term_of_a_taxonomy(): void {
		$entry = self::entry( 'camp-staff-memories', 'Camp Staff Memories', array( 'domain' => 'camp-life' ) );
		$rule  = self::rule( 'camp-staff-memories/staff-at-a-camp', array( 'all' => array( array( 'type' => 'phrase', 'value' => 'Staff' ), array( 'type' => 'has_term', 'value' => 'camp:*' ) ) ) );
		$set   = new RuleSet( array( $entry ), array( $rule ) );

		$at_camp = ( new Classifier() )->classify( self::document( array( 'title' => 'The 1965 staff', 'terms' => array( 'camp' => array( 'camp-quillbrook' ) ) ) ), $set );
		$no_camp = ( new Classifier() )->classify( self::document( array( 'title' => 'The 1965 staff', 'terms' => array( 'council' => array( 'some-council' ) ) ) ), $set );
		$this->assertCount( 1, $at_camp );
		$this->assertSame( 'primary', $at_camp[0]['relationship'] );
		$this->assertSame( array(), $no_camp );
	}

	public function test_a_page_of_pdf_text_is_named_in_the_evidence(): void {
		$entry    = self::entry( 'national-jamboree-1950', '1950 National Jamboree' );
		$rule     = self::rule( 'national-jamboree-1950/names', array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ) );
		$document = self::document( array( 'title' => 'Newsletter', 'ocr_pages' => array( array( 'page' => 1, 'text' => 'Nothing here.' ), array( 'page' => 2, 'text' => "Off to the 1950 National Jam-\nboree in June." ) ) ) );

		$results = ( new Classifier() )->classify( $document, new RuleSet( array( $entry ), array( $rule ) ) );
		$this->assertCount( 1, $results );
		$this->assertSame( 'ocr', $results[0]['evidence'][0]['field'] );
		$this->assertSame( 2, $results[0]['evidence'][0]['page'] );
	}

	public function test_an_exact_name_wins_over_a_looser_find_of_another_subject_in_the_same_words(): void {
		$names = array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) );
		$near  = static fn( string $year ): array => array( 'any' => array( array( 'type' => 'near', 'value' => 'Jamboree', 'with' => $year, 'distance' => 8 ) ) );
		$set   = new RuleSet(
			array(
				self::entry( 'national-jamboree-1981', '1981 National Jamboree' ),
				self::entry( 'national-jamboree-1985', '1985 National Jamboree' ),
			),
			array(
				self::rule( 'national-jamboree-1981/names', $names ),
				self::rule( 'national-jamboree-1981/year-near-jamboree', $near( '1981' ), array( 'scoring' => array( 'base' => 30 ) ) ),
				self::rule( 'national-jamboree-1985/names', $names ),
				self::rule( 'national-jamboree-1985/year-near-jamboree', $near( '1985' ), array( 'scoring' => array( 'base' => 30 ) ) ),
			)
		);

		// "Jamboree" belongs to the name "1981 National Jamboree"; 1985 is the next sentence's year.
		$one = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'He went with the contingent to the 1981 National Jamboree. Tom received his Vigil in 1985.' ) ), $set ) );
		$this->assertSame( array( 'national-jamboree-1981' ), array_keys( $one ) );
		$this->assertSame( 'incidental', $one['national-jamboree-1981']['relationship'] );
		$this->assertNotContains( 'ambiguous_match', $one['national-jamboree-1981']['reasons'] );

		// The looser find stays where it has words of its own.
		$two = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'He went to the 1981 National Jamboree. Tom went to the Jamboree of 1985 too.' ) ), $set ) );
		$this->assertSame( array( 'national-jamboree-1981', 'national-jamboree-1985' ), array_keys( $two ) );
		$this->assertNotSame( 'ambiguous', $two['national-jamboree-1985']['relationship'] );

		// Two looser finds in the same words are still unclear: neither is an exact name.
		$three = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'Jamboree appearances: 1981, 1985.' ) ), $set ) );
		$this->assertSame( 'ambiguous', $three['national-jamboree-1981']['relationship'] );
		$this->assertSame( 'ambiguous', $three['national-jamboree-1985']['relationship'] );
	}

	public function test_an_unknown_year_must_stand_in_the_same_sentence_as_the_words(): void {
		$next_sentence = self::document( array( 'title' => 'The troop at the 1937 National Jamboree', 'content' => 'They camped at the National Jamboree. Also during 1962 the troop grew.' ) );
		$same_sentence = self::document( array( 'content' => 'They camped at the National Jamboree, 1962, with the council.' ) );
		$set           = self::set( true, true );

		$none = self::by_key( ( new Classifier() )->classify( $next_sentence, $set ) );
		$this->assertArrayNotHasKey( 'national-jamborees', $none, 'the edition was found and the wider subject has no question of its own' );

		$flagged = self::by_key( ( new Classifier() )->classify( $same_sentence, $set ) );
		$this->assertContains( 'unknown_entity', $flagged['national-jamborees']['reasons'] );
	}

	public function test_the_example_names_a_jamboree_by_its_number_but_not_somebodys_own_first(): void {
		$example = require dirname( __DIR__, 2 ) . '/config/national-jamborees.php';
		$entries = array_map( array( Entry::class, 'from_array' ), $example['entries'] );
		$rules   = array_map( static fn( array $rule ): Rule => Rule::from_array( $rule, self::SCORING ), $example['rules'] );
		foreach ( $rules as $rule ) {
			$this->assertSame( array(), \ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator::errors( $rule ), $rule->rule_key );
			$this->assertSame( 'draft', $rule->status );
		}
		foreach ( $entries as $entry ) {
			$this->assertSame( 'candidate', $entry->status );
			$this->assertSame( 'unverified', $entry->verification_status );
		}
		$set   = new RuleSet( $entries, $rules );
		$found = static fn( string $text ): array => array_column( ( new Classifier() )->classify( self::document( array( 'content' => $text ) ), $set ), 'rule_key', 'entry_key' );

		$this->assertSame( array( 'national-jamboree-1937' => 'national-jamboree-1937/names' ), $found( 'The tent was made for use at the first national jamboree in Washington.' ) );
		$this->assertSame( array( 'national-jamboree-1964' => 'national-jamboree-1964/names' ), $found( 'Aerial photo of the B.S.A. Sixth National Jamboree.' ) );
		$this->assertSame( array( 'national-jamboree-1957' => 'national-jamboree-1957/names' ), $found( 'Letter announcing the 4th National Jamboree.' ) );
		$this->assertSame( array( 'national-jamboree-1937' => 'national-jamboree-1937/names' ), $found( "It was the BSA\u{2019}s first National Jamboree." ) );
		$this->assertSame( array( 'national-jamboree-2026' => 'national-jamboree-2026/names' ), $found( 'Plans for the twenty-first National Jamboree.' ), '"twenty-first" is not "first"' );

		// Somebody's own first or second is not the jamboree with that number.
		foreach ( array(
			"The lodge's first National Jamboree was also in this year.",
			"The lodge\u{2019}s first National Jamboree was also in this year.",
			'The lodge took part in its second National Jamboree.',
			'It was our first National Jamboree as a troop.',
			'He attended his third National Jamboree as a Scoutmaster.',
		) as $text ) {
			$this->assertSame( array( 'national-jamborees' => 'national-jamborees/mentions' ), $found( $text ), $text );
		}
	}

	public function test_in_the_example_an_editions_full_name_wins_over_the_bare_name_inside_it(): void {
		$example = require dirname( __DIR__, 2 ) . '/config/national-jamborees.php';
		$set     = new RuleSet(
			array_map( array( Entry::class, 'from_array' ), $example['entries'] ),
			array_map( static fn( array $rule ): Rule => Rule::from_array( $rule, self::SCORING ), $example['rules'] )
		);

		// A programme of 2001 that names the 1997 edition is about 1997, and nothing is unclear.
		$found = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'He attended the 1997 National Jamboree.', 'years' => array( 'start' => 2001, 'end' => 2001 ) ) ), $set ) );
		$this->assertSame( array( 'national-jamboree-1997' ), array_keys( $found ) );
		$this->assertNotContains( 'ambiguous_match', $found['national-jamboree-1997']['reasons'] );

		// The bare name elsewhere in the same paper still counts for the paper's own year.
		$both = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'He attended the 1997 National Jamboree. This summer the troop goes to the National Jamboree.', 'years' => array( 'start' => 2001, 'end' => 2001 ) ) ), $set ) );
		$this->assertSame( array( 'national-jamboree-1997', 'national-jamboree-2001' ), array_keys( $both ) );
		$this->assertSame( 'national-jamboree-2001/name-and-date', $both['national-jamboree-2001']['rule_key'] );
		$this->assertNotContains( 'ambiguous_match', $both['national-jamboree-2001']['reasons'] );
	}

	public function test_the_example_finds_a_pdf_reading_slip_and_sends_it_to_a_historian(): void {
		$example = require dirname( __DIR__, 2 ) . '/config/national-jamborees.php';
		$set     = new RuleSet(
			array_map( array( Entry::class, 'from_array' ), $example['entries'] ),
			array_map( static fn( array $rule ): Rule => Rule::from_array( $rule, self::SCORING ), $example['rules'] )
		);

		$slip = self::by_key( ( new Classifier() )->classify( self::document( array( 'title' => 'Newsletter', 'ocr_pages' => array( array( 'doc_key' => 'k', 'page' => 3, 'text' => 'Off to the 1957 National Jamborce at Valley Forge.' ) ) ) ), $set ) );
		$this->assertSame( array( 'national-jamboree-1957' ), array_keys( $slip ) );
		$this->assertSame( 'national-jamboree-1957/near-spelling', $slip['national-jamboree-1957']['rule_key'] );
		$this->assertContains( 'fuzzy_match', $slip['national-jamboree-1957']['reasons'] );
		$this->assertTrue( $slip['national-jamboree-1957']['needs_review'] );

		$no_year = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'A patch from the Natlonal Jamboree.' ) ), $set ) );
		$this->assertSame( 'national-jamborees/near-spelling', $no_year['national-jamborees']['rule_key'] );
		$this->assertContains( 'fuzzy_match', $no_year['national-jamborees']['reasons'] );

		// Spelled right, the exact rule speaks, and nothing is called a near-spelling.
		$right = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'Off to the 1957 National Jamboree at Valley Forge.' ) ), $set ) );
		$this->assertSame( 'national-jamboree-1957/names', $right['national-jamboree-1957']['rule_key'] );
		$this->assertNotContains( 'fuzzy_match', $right['national-jamboree-1957']['reasons'] );

		// A year one digit off is another year, not a slip.
		$other = self::by_key( ( new Classifier() )->classify( self::document( array( 'content' => 'Off to the 1958 National Jamborce.' ) ), $set ) );
		$this->assertArrayNotHasKey( 'national-jamboree-1957', $other );
	}

	public function test_the_fingerprint_changes_with_the_words_and_not_with_the_post_number(): void {
		$one = array( 'post_id' => 1, 'title' => 'A', 'content' => 'B' );
		$this->assertSame( Document::hash( $one ), Document::hash( array( 'post_id' => 2 ) + $one ) );
		$this->assertNotSame( Document::hash( $one ), Document::hash( array( 'content' => 'C' ) + $one ) );
	}
}
