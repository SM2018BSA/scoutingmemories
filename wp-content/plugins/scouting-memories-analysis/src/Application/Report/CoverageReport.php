<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Taxonomy coverage: how much of the archive each taxonomy reaches.
 *
 * One job: for each taxonomy, the Subject field and the PDF text, say how many memories
 * have it, and how many of those the public may see.
 */
final class CoverageReport implements Report {

	public function __construct(
		private DocumentStore $documents,
		private ExistingTerms $existing,
		private MemoryReader $reader
	) {}

	public function key(): string {
		return 'coverage';
	}

	public function title(): string {
		return 'Taxonomy coverage';
	}

	public function intro(): string {
		return 'How much of the archive each way of filing reaches. A memory counts for a taxonomy when it has at least one of its terms. "Terms" and "Terms in use" are counted now; the other numbers are from the scan.';
	}

	public function columns(): array {
		return array(
			'filed_by'     => 'Filed by',
			'memories'     => 'Memories that have it',
			'share'        => 'Share of all memories',
			'public'       => 'Public memories that have it',
			'public_share' => 'Share of public memories',
			'without'      => 'Memories without it',
			'terms'        => 'Terms',
			'terms_in_use' => 'Terms in use',
		);
	}

	public function choices(): array {
		return array();
	}

	public function has_search(): bool {
		return false;
	}

	public function page( array $run, array $args ): array {
		$all      = max( 0, (int) $run['documents'] );
		$public   = max( 0, (int) $run['public_documents'] );
		$coverage = $this->documents->coverage( (int) $run['id'] );
		$exists   = $this->reader->taxonomies();
		$counts   = $this->existing->term_counts( $exists );

		$lines = array();
		foreach ( Config::taxonomy_labels() as $taxonomy => $label ) {
			if ( ! in_array( $taxonomy, $exists, true ) ) {
				$lines[] = array(
					'filed_by'     => $label . ' (not on this site yet)',
					'memories'     => 0,
					'share'        => '',
					'public'       => 0,
					'public_share' => '',
					'without'      => $all,
					'terms'        => '',
					'terms_in_use' => '',
				);
				continue;
			}
			$lines[] = self::line( $label, $coverage[ $taxonomy ] ?? array(), $all, $public, (string) ( $counts[ $taxonomy ]['terms'] ?? 0 ), (string) ( $counts[ $taxonomy ]['used'] ?? 0 ) );
		}
		$lines[] = self::line( 'The Subject field (typed values)', $coverage['subject_field'] ?? array(), $all, $public, '', '' );
		$lines[] = self::line( 'PDF text', $coverage['pdf_text'] ?? array(), $all, $public, '', '' );

		return array(
			'total'   => count( $lines ),
			'rows'    => $lines,
			'summary' => array(
				sprintf( 'The scan read %s memories; the public may see %s of them.', number_format( $all ), number_format( $public ) ),
				sprintf( 'It counted %s words (%s in public memories).', number_format( (int) ( $coverage['words']['all'] ?? 0 ) ), number_format( (int) ( $coverage['words']['public'] ?? 0 ) ) ),
			),
		);
	}

	/**
	 * @param array{all?:int,public?:int} $numbers
	 * @return array<string,mixed>
	 */
	private static function line( string $label, array $numbers, int $all, int $public, string $terms, string $used ): array {
		$have        = (int) ( $numbers['all'] ?? 0 );
		$have_public = (int) ( $numbers['public'] ?? 0 );
		return array(
			'filed_by'     => $label,
			'memories'     => $have,
			'share'        => $all > 0 ? round( 100 * $have / $all ) . '%' : '',
			'public'       => $have_public,
			'public_share' => $public > 0 ? round( 100 * $have_public / $public ) . '%' : '',
			'without'      => max( 0, $all - $have ),
			'terms'        => $terms,
			'terms_in_use' => $used,
		);
	}
}
