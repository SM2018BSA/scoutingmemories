<?php
namespace ScoutingMemories\Analysis;

use ScoutingMemories\Analysis\Application\Api\AnalysisApi;
use ScoutingMemories\Analysis\Application\Coverage\CollectionMembers;
use ScoutingMemories\Analysis\Application\Coverage\SetResolver;
use ScoutingMemories\Analysis\Application\Hierarchy\CandidateExaminer;
use ScoutingMemories\Analysis\Application\Hierarchy\DraftTree;
use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyBuilder;
use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyDecisions;
use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyView;
use ScoutingMemories\Analysis\Application\Hierarchy\ManualRecommendations;
use ScoutingMemories\Analysis\Application\Laboratory\LaboratoryView;
use ScoutingMemories\Analysis\Application\Recommendation\DecisionService;
use ScoutingMemories\Analysis\Application\Recommendation\TickedDecisions;
use ScoutingMemories\Analysis\Application\Recommendation\DictionaryLookup;
use ScoutingMemories\Analysis\Application\Recommendation\RecommendationSender;
use ScoutingMemories\Analysis\Application\Recommendation\RecommendationBuilder;
use ScoutingMemories\Analysis\Application\Report\ReportCatalog;
use ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory;
use ScoutingMemories\Analysis\Application\Scan\ScanService;
use ScoutingMemories\Analysis\Application\Scan\Stage;
use ScoutingMemories\Analysis\Domain\Recommendation\ProposalFactory;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;
use ScoutingMemories\Analysis\Infrastructure\Integration\ContractApi;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryCollections;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryDrafts;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryRegistry;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyProposals;
use ScoutingMemories\Analysis\Infrastructure\Integration\TaxonomyVocabulary;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CandidateQueries;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CooccurrenceStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\EverydayWordStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ManualStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RecommendationRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;
use ScoutingMemories\Analysis\Infrastructure\WordPress\Settings;
use ScoutingMemories\Analysis\Infrastructure\WordPress\SubjectValueStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the plugin's parts and hands each one out once.
 *
 * One job: say which part is made from which other parts. Nothing is built until it is
 * asked for, so a page that needs no scan builds no scanner.
 */
final class Services {

	/** @var array<string,object> */
	private array $made = array();

	public function runs(): RunRepository {
		return $this->once( __FUNCTION__, static fn() => new RunRepository() );
	}

	public function settings(): Settings {
		return $this->once( __FUNCTION__, static fn() => new Settings() );
	}

	public function index(): ScoutingFormsIndex {
		return $this->once( __FUNCTION__, static fn() => new ScoutingFormsIndex() );
	}

	/** The Taxonomy plugin's API, reached by its hook only (shared contract 6.1). */
	public function taxonomy_api(): ContractApi {
		return $this->once( __FUNCTION__, static fn() => new ContractApi( 'sm_taxonomy_api', '1.0.0', 'Scouting Memories Taxonomy' ) );
	}

	/** The Discovery plugin's API, reached by its hook only (shared contract 6.2). */
	public function discovery_api(): ContractApi {
		return $this->once( __FUNCTION__, static fn() => new ContractApi( 'sm_discovery_api', '1.0.0', 'Scouting Memories Discovery' ) );
	}

	public function vocabulary(): TaxonomyVocabulary {
		return $this->once( __FUNCTION__, fn() => new TaxonomyVocabulary( $this->taxonomy_api() ) );
	}

	public function collections(): DiscoveryCollections {
		return $this->once( __FUNCTION__, fn() => new DiscoveryCollections( $this->discovery_api() ) );
	}

	public function decision_store(): DecisionStore {
		return $this->once( __FUNCTION__, static fn() => new DecisionStore() );
	}

	public function everyday_words(): EverydayWordStore {
		return $this->once( __FUNCTION__, static fn() => new EverydayWordStore() );
	}

	public function candidate_queries(): CandidateQueries {
		return $this->once( __FUNCTION__, static fn() => new CandidateQueries() );
	}

	public function sender(): RecommendationSender {
		return $this->once(
			__FUNCTION__,
			fn() => new RecommendationSender(
				$this->recommendations(),
				$this->decision_store(),
				$this->vocabulary(),
				new TaxonomyProposals( $this->taxonomy_api() ),
				new DiscoveryDrafts( $this->discovery_api() ),
				new DictionaryLookup( $this->vocabulary() ),
				$this->proposals()
			)
		);
	}

	public function proposals(): ProposalFactory {
		return $this->once( __FUNCTION__, fn() => new ProposalFactory( Config::domain_hints(), Config::general_domain() ) );
	}

	public function decisions(): DecisionService {
		return $this->once(
			__FUNCTION__,
			fn() => new DecisionService( $this->runs(), $this->recommendations(), $this->decision_store(), $this->everyday_words(), $this->sender() )
		);
	}

	public function ticked(): TickedDecisions {
		return $this->once(
			__FUNCTION__,
			fn() => new TickedDecisions( $this->runs(), $this->recommendations(), $this->decisions() )
		);
	}

	public function laboratory(): LaboratoryView {
		return $this->once(
			__FUNCTION__,
			fn() => new LaboratoryView(
				$this->runs(),
				$this->recommendations(),
				$this->candidate_queries(),
				$this->reports()->candidate_detail(),
				$this->term_queries(),
				$this->titles(),
				$this->existing_terms(),
				$this->everyday_words(),
				$this->collections(),
				$this->sender(),
				$this->taxonomy_api(),
				$this->discovery_api(),
				$this->vocabulary(),
				$this->proposals()
			)
		);
	}

	public function reader(): MemoryReader {
		return $this->once( __FUNCTION__, fn() => new MemoryReader( $this->index() ) );
	}

	public function titles(): MemoryTitles {
		return $this->once( __FUNCTION__, static fn() => new MemoryTitles() );
	}

	public function terms(): TermStore {
		return $this->once( __FUNCTION__, static fn() => new TermStore() );
	}

	public function term_queries(): TermQueries {
		return $this->once( __FUNCTION__, static fn() => new TermQueries() );
	}

	public function documents(): DocumentStore {
		return $this->once( __FUNCTION__, static fn() => new DocumentStore() );
	}

	public function filings(): FilingStore {
		return $this->once( __FUNCTION__, static fn() => new FilingStore() );
	}

	public function coverage(): CoverageStore {
		return $this->once( __FUNCTION__, static fn() => new CoverageStore() );
	}

	public function set_resolver(): SetResolver {
		return $this->once( __FUNCTION__, fn() => new SetResolver( $this->filings(), $this->documents(), $this->term_queries(), $this->reader(), AnalyzerFactory::normalizer() ) );
	}

	public function collection_members(): CollectionMembers {
		return $this->once( __FUNCTION__, fn() => new CollectionMembers( $this->collections(), $this->set_resolver(), $this->existing_terms(), $this->index() ) );
	}

	public function registry(): DiscoveryRegistry {
		return $this->once( __FUNCTION__, fn() => new DiscoveryRegistry( $this->discovery_api() ) );
	}

	public function hierarchy_store(): HierarchyStore {
		return $this->once( __FUNCTION__, fn() => new HierarchyStore( $this->recommendations() ) );
	}

	public function manual(): ManualStore {
		return $this->once( __FUNCTION__, static fn() => new ManualStore() );
	}

	public function examiner(): CandidateExaminer {
		return $this->once(
			__FUNCTION__,
			fn() => new CandidateExaminer( $this->set_resolver(), $this->registry(), $this->vocabulary(), $this->index(), AnalyzerFactory::normalizer() )
		);
	}

	public function hierarchy_view(): HierarchyView {
		return $this->once(
			__FUNCTION__,
			fn() => new HierarchyView( $this->runs(), $this->hierarchy_store(), $this->set_resolver(), $this->titles(), $this->vocabulary(), $this->taxonomy_api(), $this->discovery_api(), $this->index(), $this->settings(), $this->decision_store(), $this->collections() )
		);
	}

	public function hierarchy_decisions(): HierarchyDecisions {
		return $this->once(
			__FUNCTION__,
			fn() => new HierarchyDecisions( $this->runs(), $this->hierarchy_store(), $this->recommendations(), $this->decision_store(), $this->sender(), $this->collections() )
		);
	}

	public function manual_recommendations(): ManualRecommendations {
		return $this->once(
			__FUNCTION__,
			fn() => new ManualRecommendations( $this->runs(), $this->manual(), $this->hierarchy_store(), $this->hierarchy_builder(), $this->decision_store() )
		);
	}

	public function draft_tree(): DraftTree {
		return $this->once(
			__FUNCTION__,
			fn() => new DraftTree( $this->runs(), $this->hierarchy_store(), $this->sender(), $this->discovery_api(), $this->collections() )
		);
	}

	public function hierarchy_builder(): HierarchyBuilder {
		return $this->once(
			__FUNCTION__,
			fn() => new HierarchyBuilder(
				$this->examiner(),
				$this->set_resolver(),
				$this->coverage(),
				$this->hierarchy_store(),
				$this->recommendations(),
				$this->manual(),
				$this->collection_members(),
				$this->term_queries(),
				$this->proposals(),
				$this->settings()
			)
		);
	}

	public function subject_values(): SubjectValueStore {
		return $this->once( __FUNCTION__, static fn() => new SubjectValueStore() );
	}

	public function together(): CooccurrenceStore {
		return $this->once( __FUNCTION__, static fn() => new CooccurrenceStore() );
	}

	public function recommendations(): RecommendationRepository {
		return $this->once( __FUNCTION__, static fn() => new RecommendationRepository() );
	}

	public function existing_terms(): ExistingTerms {
		return $this->once( __FUNCTION__, static fn() => new ExistingTerms() );
	}

	public function analyzers(): AnalyzerFactory {
		return $this->once(
			__FUNCTION__,
			/** Shared contract, section 7: other code may add or take away stop words. */
			static fn() => new AnalyzerFactory( array_map( 'strval', (array) apply_filters( 'sm_analysis_stop_words', Config::stop_words() ) ) )
		);
	}

	public function builder(): RecommendationBuilder {
		return $this->once(
			__FUNCTION__,
			fn() => new RecommendationBuilder(
				$this->term_queries(),
				$this->recommendations(),
				$this->subject_values(),
				$this->together(),
				$this->existing_terms(),
				$this->index(),
				$this->collection_members(),
				$this->reader(),
				AnalyzerFactory::normalizer(),
				$this->proposals(),
				$this->everyday_words(),
				$this->vocabulary()
			)
		);
	}

	public function scans(): ScanService {
		return $this->once(
			__FUNCTION__,
			fn() => new ScanService(
				$this->runs(),
				$this->settings(),
				$this->reader(),
				array(
					ScanStage::TYPED_FIELDS => new Stage\TypedFieldsStage( $this->reader(), $this->analyzers(), $this->terms(), $this->documents(), $this->subject_values(), $this->filings() ),
					ScanStage::VOCABULARY   => new Stage\VocabularyStage( $this->vocabulary(), $this->terms(), $this->existing_terms(), $this->index(), $this->everyday_words() ),
					ScanStage::PDF_TEXT     => new Stage\PdfTextStage( $this->reader(), $this->analyzers(), $this->terms(), $this->documents() ),
					ScanStage::COUNT        => new Stage\CountStage( $this->terms() ),
					ScanStage::PRUNE        => new Stage\PruneStage( $this->terms() ),
					ScanStage::TOGETHER     => new Stage\TogetherStage( $this->term_queries(), $this->together() ),
					ScanStage::COVERAGE     => new Stage\CoverageStage( $this->filings(), $this->coverage(), $this->term_queries(), $this->index() ),
					ScanStage::RECOMMEND    => new Stage\RecommendStage( $this->builder(), $this->recommendations() ),
					ScanStage::HIERARCHY    => new Stage\HierarchyStage( $this->hierarchy_builder() ),
					ScanStage::CLEANUP      => new Stage\CleanupStage( $this->runs(), $this->terms(), $this->documents(), $this->subject_values(), $this->together(), $this->recommendations(), $this->filings(), $this->coverage() ),
				)
			)
		);
	}

	public function api(): AnalysisApi {
		return $this->once( __FUNCTION__, fn() => new AnalysisApi( $this->runs(), $this->recommendations() ) );
	}

	public function reports(): ReportCatalog {
		return $this->once( __FUNCTION__, fn() => new ReportCatalog( $this ) );
	}

	/**
	 * @template T of object
	 * @param callable():T $make
	 * @return T
	 */
	private function once( string $name, callable $make ): object {
		if ( ! isset( $this->made[ $name ] ) ) {
			$this->made[ $name ] = $make();
		}
		return $this->made[ $name ];
	}
}
