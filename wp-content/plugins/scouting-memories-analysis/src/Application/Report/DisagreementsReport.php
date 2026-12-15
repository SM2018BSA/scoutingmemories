<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Document\FilingComparison;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryReader;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Terms and settings that disagree.
 *
 * One job: the site keeps a memory's state, council, camp, lodge and years twice: as terms
 * (which the public pages and counts follow) and as settings of the memory (which the form
 * fills in). This report lists the memories where the two do not say the same. Which
 * memories disagree is as the scan found it; what each one says is read now. Nothing is
 * repaired here.
 */
final class DisagreementsReport implements Report {

	public function __construct(
		private DocumentStore $documents,
		private MemoryReader $reader,
		private MemoryTitles $titles
	) {}

	public function key(): string {
		return 'disagreements';
	}

	public function title(): string {
		return 'Terms and settings that disagree';
	}

	public function intro(): string {
		return 'The site keeps a memory\'s state, council, camp, lodge and years twice: as terms (the public pages and their counts follow these) and as settings of the memory (the form fills these in). In these memories the two say different things, so a memory can be missing from a camp\'s or a lodge\'s page. A state stored as the number of its record is read as its two letters, and the word "none" counts as nothing chosen. This report repairs nothing.';
	}

	public function columns(): array {
		$columns = array(
			'memory' => 'Memory',
			'number' => 'Number',
			'public' => 'The public may see it',
		);
		$labels  = Config::taxonomy_labels();
		foreach ( $this->reader->compared_taxonomies() as $taxonomy ) {
			$columns[ $taxonomy ] = $labels[ $taxonomy ] ?? $taxonomy;
		}
		return $columns;
	}

	public function choices(): array {
		$choices = array( '' => 'Any disagreement' );
		$labels  = Config::taxonomy_labels();
		foreach ( $this->reader->compared_taxonomies() as $taxonomy ) {
			$choices[ $taxonomy ] = ( $labels[ $taxonomy ] ?? $taxonomy ) . ' disagrees';
		}
		return $choices;
	}

	public function has_search(): bool {
		return false;
	}

	public function page( array $run, array $args ): array {
		$compared = $this->reader->compared_taxonomies();
		$labels   = Config::taxonomy_labels();
		$position = array_search( (string) ( $args['show'] ?? '' ), $compared, true );
		$mask     = false === $position ? 0 : FilingComparison::place( 3, (int) $position );

		$page    = $this->documents->matching( (int) $run['id'], DocumentStore::disagreement_condition( $mask ), (int) ( $args['limit'] ?? 50 ), (int) ( $args['offset'] ?? 0 ) );
		$ids     = array_column( $page['rows'], 'post_id' );
		$titles  = $this->titles->of( $ids );
		$records = $this->reader->read( $ids );

		$rows = array();
		foreach ( $page['rows'] as $row ) {
			$title  = $titles[ $row['post_id'] ] ?? array(
				'title' => 'Memory ' . $row['post_id'],
				'url'   => '',
			);
			$line   = array(
				'memory' => array(
					'text' => $title['title'],
					'url'  => $title['url'],
				),
				'number' => $row['post_id'],
				'public' => $row['is_public'] ? 'Yes' : 'No',
			);
			$record = $records[ $row['post_id'] ] ?? null;
			foreach ( $compared as $at => $taxonomy ) {
				if ( FilingComparison::SAME === FilingComparison::at( $row['disagreements'], $at ) ) {
					$line[ $taxonomy ] = '';
					continue;
				}
				$setting           = $record ? implode( ', ', array_filter( array_map( 'strval', $record->settings[ $taxonomy ] ?? array() ), 'strlen' ) ) : '';
				$term              = $record ? implode( ', ', array_filter( array_map( 'strval', $record->term_names[ $taxonomy ] ?? array() ), 'strlen' ) ) : '';
				$line[ $taxonomy ] = sprintf( 'Setting: %s. Term: %s.', '' === $setting ? 'none' : $setting, '' === $term ? 'none' : $term );
			}
			$rows[] = $line;
		}

		$summary = array();
		$kinds   = FilingComparison::labels();
		foreach ( $this->documents->disagreement_counts( (int) $run['id'], count( $compared ) ) as $at => $counts ) {
			$parts = array();
			foreach ( $counts as $kind => $memories ) {
				if ( $memories > 0 ) {
					$parts[] = sprintf( '%s in %s memories', $kinds[ $kind ] ?? (string) $kind, number_format( $memories ) );
				}
			}
			if ( $parts ) {
				$summary[] = sprintf( '%s. %s.', $labels[ $compared[ $at ] ] ?? $compared[ $at ], implode( '; ', $parts ) );
			}
		}

		return array(
			'total'   => $page['total'],
			'rows'    => $rows,
			'summary' => $summary,
		);
	}
}
