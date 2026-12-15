<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list of reports.
 *
 * One job: hand out the reports in the order the screen shows them, and the two detail
 * views (one phrase, one candidate).
 */
final class ReportCatalog {

	/** @var array<string,Report>|null */
	private ?array $reports = null;

	public function __construct( private Services $services ) {}

	/** @return array<string,Report> Short name => report, in screen order. */
	public function all(): array {
		if ( null === $this->reports ) {
			$services      = $this->services;
			$this->reports = array();
			foreach (
				array(
					new SubjectFrequencyReport( $services->term_queries() ),
					new TerminologyReport( $services->term_queries() ),
					new UnknownTerminologyReport( $services->term_queries() ),
					new SubjectFieldReport( $services->subject_values() ),
					new CoverageReport( $services->documents(), $services->existing_terms(), $services->reader() ),
					new CoverageByNameReport( $services->coverage(), $services->registry() ),
					new DataToLookAtReport( $services->coverage(), $services->filings(), $services->hierarchy_store(), $services->existing_terms() ),
					new CandidatesReport( $services->recommendations() ),
					new UnfiledReport( $services->documents(), $services->titles() ),
					new DisagreementsReport( $services->documents(), $services->reader(), $services->titles() ),
				) as $report
			) {
				$this->reports[ $report->key() ] = $report;
			}
		}
		return $this->reports;
	}

	public function get( string $key ): ?Report {
		return $this->all()[ $key ] ?? null;
	}

	public function phrase_detail(): PhraseDetail {
		return new PhraseDetail( $this->services->term_queries(), $this->services->together(), $this->services->titles() );
	}

	public function candidate_detail(): CandidateDetail {
		return new CandidateDetail( $this->services->recommendations(), $this->services->titles(), $this->services->index() );
	}
}
