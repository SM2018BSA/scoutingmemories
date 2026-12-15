<?php
use PHPUnit\Framework\TestCase;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Dictionary\EntryValidator;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Domain\Rule\RuleValidator;

final class ValidatorsTest extends TestCase {

	private const DOMAINS = array( 'national-jamborees', 'awards' );

	public function test_a_key_is_made_from_a_name(): void {
		$this->assertSame( 'national-jamboree-1937', EntryValidator::key_from_name( 'National Jamboree — 1937!' ) );
	}

	public function test_a_good_entry_has_no_errors(): void {
		$entry = Entry::from_array( array( 'entry_key' => 'national-jamboree-1937', 'domain' => 'national-jamborees', 'canonical_name' => '1937 National Jamboree', 'date_start' => '1937-06-30', 'date_end' => '1937-07-09' ) );
		$this->assertSame( array(), EntryValidator::errors( $entry, self::DOMAINS ) );
	}

	public function test_what_is_wrong_with_an_entry_is_said(): void {
		$entry  = Entry::from_array( array( 'entry_key' => 'Bad Key', 'domain' => 'nowhere', 'canonical_name' => '', 'date_start' => '1937-07-09', 'date_end' => '1937-06-30', 'parent_entry_key' => 'Bad Key' ) );
		$errors = EntryValidator::errors( $entry, self::DOMAINS );
		$this->assertGreaterThanOrEqual( 4, count( $errors ) );
		$this->assertContains( 'The end date is before the start date.', $errors );
		$this->assertContains( 'The entry needs a name.', $errors );
		$this->assertContains( 'Choose a kind for the entry from the list under "Kind". A subject that fits none of the others goes under "Other subjects".', $errors );
	}

	public function test_an_entry_is_handed_out_in_the_contracts_shape(): void {
		$candidate = Entry::from_array( array( 'entry_key' => 'x-1', 'domain' => 'awards', 'canonical_name' => 'X' ) )->to_array();
		$approved  = Entry::from_array( array( 'entry_key' => 'x-1', 'domain' => 'awards', 'canonical_name' => 'X', 'status' => 'approved' ) )->to_array();
		$this->assertSame( 'sm-hds/dictionary-entry/1', $candidate['schema'] );
		$this->assertSame( 'sm_subject', $candidate['taxonomy'] );
		$this->assertSame( '', $candidate['term_slug'], 'a candidate has no term' );
		$this->assertSame( 'x-1', $approved['term_slug'], 'an approved entry\'s term slug is its key' );
		$this->assertArrayNotHasKey( 'id', $candidate );
	}

	public function test_a_good_rule_has_no_errors_and_takes_the_default_scoring(): void {
		$rule = Rule::from_array(
			array( 'rule_key' => 'x-1/names', 'entry_key' => 'x-1', 'conditions' => array( 'any' => array( array( 'type' => 'alias_of_entry' ) ) ), 'scoring' => array( 'base' => 30 ) ),
			array( 'base' => 40, 'title_bonus' => 35, 'primary_at' => 70, 'secondary_at' => 50 )
		);
		$this->assertSame( array(), RuleValidator::errors( $rule ) );
		$this->assertSame( 30, $rule->scoring['base'] );
		$this->assertSame( 35, $rule->scoring['title_bonus'] );
		$this->assertSame( 'draft', $rule->status );
		$this->assertSame( 'sm-hds/rule/1', $rule->to_array()['schema'] );
	}

	public function test_a_rule_that_can_never_match_or_cannot_be_read_is_refused(): void {
		$nothing = Rule::from_array( array( 'rule_key' => 'x-1/names', 'entry_key' => 'x-1', 'conditions' => array( 'none' => array( array( 'type' => 'phrase', 'value' => 'a' ) ) ) ) );
		$pattern = Rule::from_array( array( 'rule_key' => 'x-1/p', 'entry_key' => 'x-1', 'conditions' => array( 'any' => array( array( 'type' => 'regex', 'value' => '(unclosed' ) ) ) ) );
		$key     = Rule::from_array( array( 'rule_key' => 'no slash', 'entry_key' => 'x-1', 'conditions' => array( 'any' => array( array( 'type' => 'phrase', 'value' => 'a' ) ) ) ) );
		$this->assertNotSame( array(), RuleValidator::errors( $nothing ) );
		$this->assertNotSame( array(), RuleValidator::errors( $pattern ) );
		$this->assertNotSame( array(), RuleValidator::errors( $key ) );
	}

	public function test_what_is_too_long_to_keep_in_one_statement_is_refused(): void {
		$word  = Entry::from_array( array( 'entry_key' => 'x-1', 'domain' => 'awards', 'canonical_name' => 'X', 'aliases' => array( str_repeat( 'a', 191 ) ) ) );
		$notes = Entry::from_array( array( 'entry_key' => 'x-1', 'domain' => 'awards', 'canonical_name' => 'X', 'source_refs' => array( str_repeat( 'a', 3500 ), str_repeat( 'b', 3500 ) ) ) );
		$this->assertContains( 'A name or word can be 190 characters at most.', EntryValidator::errors( $word, self::DOMAINS ) );
		$this->assertNotSame( array(), EntryValidator::errors( $notes, self::DOMAINS ) );

		$phrases = array();
		for ( $i = 0; $i < 400; $i++ ) {
			$phrases[] = 'a phrase with number ' . $i . ' in it';
		}
		$rule = Rule::from_array( array( 'rule_key' => 'x-1/long', 'entry_key' => 'x-1', 'conditions' => array( 'any' => array( array( 'type' => 'phrase', 'value' => $phrases ) ) ) ) );
		$this->assertContains( 'The rule is too long to keep. Give it fewer or shorter conditions, or split it into two rules.', RuleValidator::errors( $rule ) );
	}

	public function test_only_a_validated_rule_can_file_by_itself(): void {
		$draft     = Rule::from_array( array( 'rule_key' => 'x-1/a', 'entry_key' => 'x-1', 'status' => 'draft', 'auto_apply' => true ) );
		$validated = Rule::from_array( array( 'rule_key' => 'x-1/a', 'entry_key' => 'x-1', 'status' => 'validated', 'auto_apply' => true ) );
		$this->assertFalse( $draft->auto_apply );
		$this->assertTrue( $validated->auto_apply );
	}
}
