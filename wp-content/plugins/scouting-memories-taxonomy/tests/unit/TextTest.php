<?php
use PHPUnit\Framework\TestCase;
use ScoutingMemories\Taxonomy\Domain\Matching\FuzzyPhraseMatcher;
use ScoutingMemories\Taxonomy\Domain\Matching\PhraseAutomaton;
use ScoutingMemories\Taxonomy\Domain\Text\Tokenizer;

final class TextTest extends TestCase {

	public function test_words_are_lower_case_and_keep_their_place(): void {
		$text   = 'The 1964 National Jamboree, at Valley Forge.';
		$tokens = ( new Tokenizer() )->tokenize( $text );
		$this->assertSame( array( 'the', '1964', 'national', 'jamboree', 'at', 'valley', 'forge' ), $tokens->words );
		$this->assertSame( 'Jamboree', substr( $text, $tokens->starts[3], $tokens->ends[3] - $tokens->starts[3] ) );
	}

	public function test_a_word_broken_over_two_lines_is_one_word(): void {
		$tokens = ( new Tokenizer() )->tokenize( "the National Jam-\nboree was held" );
		$this->assertContains( 'jamboree', $tokens->words );
		$this->assertNotContains( 'boree', $tokens->words );
	}

	public function test_a_hyphen_between_numbers_does_not_join_them(): void {
		$tokens = ( new Tokenizer() )->tokenize( "1919-\n2004" );
		$this->assertSame( array( '1919', '2004' ), $tokens->words );
	}

	public function test_the_automaton_finds_whole_words_only(): void {
		$automaton = new PhraseAutomaton();
		$automaton->add( 1, array( 'national', 'jamboree' ) );
		$automaton->add( 2, array( 'jamboree' ) );
		$automaton->add( 3, array( 'camp' ) );

		$found = $automaton->search( array( 'the', 'national', 'jamboree', 'campers', 'jamborees' ) );
		$ids   = array_column( $found, 0 );
		sort( $ids );
		$this->assertSame( array( 1, 2 ), $ids, '"campers" is not "camp" and "jamborees" is not "jamboree"' );
	}

	public function test_the_automaton_finds_overlapping_phrases_and_their_places(): void {
		$automaton = new PhraseAutomaton();
		$automaton->add( 7, array( 'valley', 'forge' ) );
		$automaton->add( 8, array( 'forge', 'pa' ) );
		$found = $automaton->search( array( 'at', 'valley', 'forge', 'pa' ) );
		$this->assertContains( array( 7, 1, 2 ), $found );
		$this->assertContains( array( 8, 2, 3 ), $found );
	}

	public function test_a_misspelling_within_the_allowed_edits_is_found(): void {
		$found = FuzzyPhraseMatcher::find( array( 'first', 'national', 'jamborce', 'in', 'washington' ), array( 'national', 'jamboree' ), 1 );
		$this->assertSame( array( array( 1, 2, 1 ) ), $found );
	}

	public function test_a_phrase_with_a_year_is_found_where_the_year_stands(): void {
		$words = array( 'the', '1957', 'national', 'jamborce', 'and', 'the', 'natlonal', 'jamboree', '1957', 'were', 'in', '1957' );
		$this->assertSame( array( array( 1, 3, 1 ) ), FuzzyPhraseMatcher::find( $words, array( '1957', 'national', 'jamboree' ), 1 ) );
		$this->assertSame( array( array( 6, 8, 1 ) ), FuzzyPhraseMatcher::find( $words, array( 'national', 'jamboree', '1957' ), 1 ) );
		$this->assertSame( array(), FuzzyPhraseMatcher::find( array( 'jamboree', '1957' ), array( 'national', 'jamboree', '1957' ), 1 ), 'no room before the year for the rest of the phrase' );
	}

	public function test_too_many_wrong_letters_is_not_found(): void {
		$this->assertSame( array(), FuzzyPhraseMatcher::find( array( 'national', 'jamburoo' ), array( 'national', 'jamboree' ), 1 ) );
	}

	public function test_a_year_or_a_short_word_must_match_exactly(): void {
		$this->assertSame( array(), FuzzyPhraseMatcher::find( array( '1958', 'jamboree' ), array( '1957', 'jamboree' ), 2 ), 'a year one digit off is another year' );
		$this->assertSame( array(), FuzzyPhraseMatcher::find( array( 'bsb', 'camp' ), array( 'bsa', 'camp' ), 2 ), 'a three-letter word must match exactly' );
	}
}
