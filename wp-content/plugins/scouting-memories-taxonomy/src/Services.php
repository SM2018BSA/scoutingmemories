<?php
namespace ScoutingMemories\Taxonomy;

use ScoutingMemories\Taxonomy\Application\Api\TaxonomyApi;
use ScoutingMemories\Taxonomy\Application\Classification\ClassificationService;
use ScoutingMemories\Taxonomy\Application\Dictionary\DictionaryService;
use ScoutingMemories\Taxonomy\Application\Dictionary\ExampleEntries;
use ScoutingMemories\Taxonomy\Application\Filing\FilingService;
use ScoutingMemories\Taxonomy\Application\Filing\RollbackService;
use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;
use ScoutingMemories\Taxonomy\Application\Pdf\CompletedPdfText;
use ScoutingMemories\Taxonomy\Application\Queue\JobRunner;
use ScoutingMemories\Taxonomy\Application\Queue\JobService;
use ScoutingMemories\Taxonomy\Application\Queue\JobStates;
use ScoutingMemories\Taxonomy\Application\Review\ReviewService;
use ScoutingMemories\Taxonomy\Application\Rules\RuleService;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\MemoryFormAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PdfTextAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PlaceIndexAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\Integration\PlaceMatcherAdapter;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\AssignmentLog;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentBuilder;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\DocumentStates;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\EntryRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\JobRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Locks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\MemoryScope;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\PdfTextJobs;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Queue\JobScheduler;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\ResultRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\RuleRepository;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\Settings;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectLinks;
use ScoutingMemories\Taxonomy\Infrastructure\WordPress\SubjectTaxonomy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's parts, each made once and handed to whoever needs it.
 *
 * One job: build each part with the parts it depends on. Nothing is made before it is
 * asked for, so a page that needs none of this costs nothing.
 */
final class Services {

	/** @var array<string,object> */
	private array $made = array();

	public function entries(): EntryRepository {
		return $this->once( __FUNCTION__, static fn() => new EntryRepository() );
	}

	public function rules(): RuleRepository {
		return $this->once( __FUNCTION__, static fn() => new RuleRepository() );
	}

	public function jobs(): JobRepository {
		return $this->once( __FUNCTION__, static fn() => new JobRepository() );
	}

	public function document_states(): DocumentStates {
		return $this->once( __FUNCTION__, static fn() => new DocumentStates() );
	}

	public function results(): ResultRepository {
		return $this->once( __FUNCTION__, static fn() => new ResultRepository() );
	}

	public function log(): AssignmentLog {
		return $this->once( __FUNCTION__, static fn() => new AssignmentLog() );
	}

	public function locks(): Locks {
		return $this->once( __FUNCTION__, static fn() => new Locks() );
	}

	public function settings(): Settings {
		return $this->once( __FUNCTION__, static fn() => new Settings() );
	}

	public function taxonomy(): SubjectTaxonomy {
		return $this->once( __FUNCTION__, static fn() => new SubjectTaxonomy() );
	}

	public function scheduler(): JobScheduler {
		return $this->once( __FUNCTION__, static fn() => new JobScheduler() );
	}

	public function pdf_text(): PdfTextAdapter {
		return $this->once( __FUNCTION__, static fn() => new PdfTextAdapter() );
	}

	public function place_index(): PlaceIndexAdapter {
		return $this->once( __FUNCTION__, static fn() => new PlaceIndexAdapter() );
	}

	public function place_matcher(): PlaceMatcherAdapter {
		return $this->once( __FUNCTION__, fn() => new PlaceMatcherAdapter( $this->place_index() ) );
	}

	public function documents(): DocumentBuilder {
		return $this->once( __FUNCTION__, fn() => new DocumentBuilder( $this->pdf_text(), $this->place_index(), $this->place_matcher() ) );
	}

	public function classification(): ClassificationService {
		return $this->once( __FUNCTION__, fn() => new ClassificationService( $this->entries(), $this->rules(), $this->documents() ) );
	}

	public function dictionary(): DictionaryService {
		return $this->once( __FUNCTION__, fn() => new DictionaryService( $this->entries(), $this->taxonomy(), $this->rules(), $this->results() ) );
	}

	public function rule_service(): RuleService {
		return $this->once( __FUNCTION__, fn() => new RuleService( $this->rules(), $this->entries(), $this->classification(), $this->documents() ) );
	}

	public function job_states(): JobStates {
		return $this->once( __FUNCTION__, fn() => new JobStates( $this->jobs() ) );
	}

	public function queue(): JobService {
		return $this->once(
			__FUNCTION__,
			fn() => new JobService( $this->jobs(), $this->job_states(), $this->scheduler(), new MemoryScope(), $this->results(), $this->classification(), $this->settings(), $this->runner() )
		);
	}

	public function filing(): FilingService {
		return $this->once( __FUNCTION__, fn() => new FilingService( $this->results(), $this->taxonomy(), new SubjectLinks(), $this->log(), $this->locks() ) );
	}

	public function rollback(): RollbackService {
		return $this->once( __FUNCTION__, fn() => new RollbackService( $this->results(), $this->taxonomy(), new SubjectLinks(), $this->log(), $this->locks() ) );
	}

	public function memory_form(): MemoryFormAdapter {
		return $this->once( __FUNCTION__, static fn() => new MemoryFormAdapter() );
	}

	public function form_suggestions(): FormSuggestions {
		return $this->once( __FUNCTION__, fn() => new FormSuggestions( $this->classification(), $this->documents(), $this->results(), $this->filing() ) );
	}

	public function completed_pdf_text(): CompletedPdfText {
		return $this->once( __FUNCTION__, fn() => new CompletedPdfText( $this->pdf_text(), new PdfTextJobs(), $this->queue() ) );
	}

	public function runner(): JobRunner {
		return $this->once(
			__FUNCTION__,
			fn() => new JobRunner(
				$this->jobs(),
				$this->job_states(),
				$this->scheduler(),
				new MemoryScope(),
				$this->classification(),
				$this->documents(),
				$this->document_states(),
				$this->results(),
				$this->filing(),
				$this->locks(),
				$this->settings()
			)
		);
	}

	public function review(): ReviewService {
		return $this->once( __FUNCTION__, fn() => new ReviewService( $this->results(), $this->entries(), $this->jobs(), $this->job_states() ) );
	}

	public function examples(): ExampleEntries {
		return $this->once( __FUNCTION__, fn() => new ExampleEntries( $this->dictionary(), $this->rule_service() ) );
	}

	public function api(): TaxonomyApi {
		return $this->once(
			__FUNCTION__,
			fn() => new TaxonomyApi( $this->entries(), $this->documents(), $this->classification(), $this->dictionary(), $this->rule_service(), $this->queue() )
		);
	}

	/**
	 * @template T of object
	 * @param callable():T $make
	 * @return T
	 */
	private function once( string $name, callable $make ): object {
		return $this->made[ $name ] ??= $make();
	}
}
