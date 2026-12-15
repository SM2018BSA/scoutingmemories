<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Domain\Text\Normalizer;
use ScoutingMemories\Analysis\Domain\Text\PluralFolder;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\EverydayWordStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 2: notes which phrases the archive already knows.
 *
 * One job: mark each phrase people typed that is already covered, so the reports can tell
 * what is known from what is new:
 *   an approved subject of the Taxonomy plugin (its name, another name or a known
 *   misreading; the plural counts with the singular). These are also counted in PDF text
 *   even when no memory typed them. Skipped when the Taxonomy plugin is off;
 *   a name in the index (a category, council, camp, lodge or approved term that memories
 *   are filed under, or a record of the lodge, camp and council index);
 *   an everyday word (config/general-words.php, or set aside in the Laboratory).
 * What is left is the "unknown terminology".
 */
final class VocabularyStage implements Stage {

	private const PAGE = 100;

	/** @var array<string,string[]>|null Plural key => the typed phrases with that key. */
	private ?array $typed_by_key = null;

	public function __construct(
		private TaxonomyVocabulary $vocabulary,
		private TermStore $terms,
		private ExistingTerms $existing,
		private ScoutingFormsIndex $index,
		private EverydayWordStore $everyday
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$settings   = (array) $run['settings'];
		$normalizer = AnalyzerFactory::normalizer( $settings );
		$max_words  = (int) ( $settings['max_words'] ?? 4 );
		$offset     = (int) $run['stage_cursor'];
		$run_id     = (int) $run['id'];

		if ( 0 === $offset ) {
			$this->mark_known( $run_id, $normalizer );
		}

		do {
			$entries = $this->vocabulary->approved( self::PAGE, $offset );
			if ( ! $entries ) {
				return new StageResult( true );
			}
			$phrases = array();
			foreach ( $entries as $entry ) {
				$names = array_merge(
					array( (string) ( $entry['canonical_name'] ?? '' ) ),
					array_map( 'strval', (array) ( $entry['aliases'] ?? array() ) ),
					array_map( 'strval', (array) ( $entry['ocr_variants'] ?? array() ) )
				);
				foreach ( $names as $name ) {
					$phrase = $normalizer->phrase( $name );
					// A name longer than a phrase can be (4 words) is not looked for.
					if ( '' === $phrase || substr_count( $phrase, ' ' ) >= $max_words ) {
						continue;
					}
					$phrases[ $phrase ] = (string) $entry['entry_key'];
					// "Jamborees" typed by a person is covered by the approved "Jamboree".
					foreach ( $this->typed_like( $run_id, $phrase ) as $spelling ) {
						$phrases[ $spelling ] ??= (string) $entry['entry_key'];
					}
				}
			}
			$this->terms->mark_as_vocabulary( $run_id, $phrases );
			$offset += count( $entries );
			if ( count( $entries ) < self::PAGE ) {
				return new StageResult( true );
			}
		} while ( ! $budget->half_time_is_up() );

		return new StageResult( false, array( 'stage_cursor' => $offset ) );
	}

	/** Notes the names in the index and the everyday words. Reads only; writes to sma_terms. */
	private function mark_known( int $run_id, Normalizer $normalizer ): void {
		$years      = array_values( Config::year_taxonomies() );
		$taxonomies = array_values( array_diff( array_keys( Config::taxonomy_labels() ), $years ) );
		$index      = array();
		// A term's own name ("camp_russell_385" reads "camp russell"), and the name of the
		// record it stands for in the lodge, camp and council index.
		$names = array_map( static fn( array $term ): string => ScoutingFormsIndex::readable( $term['name'] ), $this->existing->names( $taxonomies ) );
		$names = array_merge( $names, array_column( $this->index->all(), 'name' ), Config::category_names() );
		foreach ( $names as $name ) {
			$phrase = $normalizer->phrase( (string) $name );
			// A name longer than a phrase can be is not looked for; a state's two letters are no phrase.
			if ( strlen( $phrase ) >= 3 ) {
				$index[] = $phrase;
			}
		}
		$this->terms->mark_known( $run_id, $this->with_spellings( $run_id, $index ), 'index' );

		$general = array_merge( array_map( 'strval', array_keys( Config::general_words() ) ), $this->everyday->phrases() );
		$this->terms->mark_known( $run_id, $this->with_spellings( $run_id, $general ), 'general' );
	}

	/**
	 * The phrases, and every typed phrase that differs from one of them only by a plural.
	 *
	 * @param string[] $phrases
	 * @return string[]
	 */
	private function with_spellings( int $run_id, array $phrases ): array {
		$all = array();
		foreach ( $phrases as $phrase ) {
			$all[ $phrase ] = true;
			foreach ( $this->typed_like( $run_id, $phrase ) as $spelling ) {
				$all[ $spelling ] = true;
			}
		}
		return array_map( 'strval', array_keys( $all ) );
	}

	/** @return string[] The typed phrases with the same plural key as the phrase. */
	private function typed_like( int $run_id, string $phrase ): array {
		if ( null === $this->typed_by_key ) {
			$this->typed_by_key = array();
			foreach ( array_keys( $this->terms->typed_phrases( $run_id ) ) as $typed ) {
				$this->typed_by_key[ PluralFolder::key( (string) $typed ) ][] = (string) $typed;
			}
		}
		return $this->typed_by_key[ PluralFolder::key( $phrase ) ] ?? array();
	}
}
