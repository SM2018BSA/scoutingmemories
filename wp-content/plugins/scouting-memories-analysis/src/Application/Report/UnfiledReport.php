<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DocumentStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unfiled memories: memories filed under nothing.
 *
 * One job: list the memories that have no place and no subject, so a visitor can only
 * reach them by searching. What they are filed under is as it was when the scan read them.
 */
final class UnfiledReport implements Report {

	public function __construct(
		private DocumentStore $documents,
		private MemoryTitles $titles
	) {}

	public function key(): string {
		return 'unfiled';
	}

	public function title(): string {
		return 'Unfiled memories';
	}

	public function intro(): string {
		return 'Memories that are filed under nothing: no state, council, camp or lodge, and no approved subject. A visitor can reach them only by searching. The list is as the scan found it; scan again after filing to see what is left.';
	}

	public function columns(): array {
		return array(
			'memory'        => 'Memory',
			'number'        => 'Number',
			'state'         => 'State of the memory',
			'public'        => 'The public may see it',
			'filed_under'   => 'It does have',
			'subject_field' => 'Subject field filled in',
			'pdf_text'      => 'Has PDF text',
		);
	}

	public function choices(): array {
		return array(
			''        => 'No place and no approved subject',
			'nothing' => '... and nothing typed in the Subject field either',
			'place'   => 'No place (state, council, camp or lodge)',
			'year'    => 'No year',
		);
	}

	public function has_search(): bool {
		return false;
	}

	public function page( array $run, array $args ): array {
		$places  = self::bits( Config::place_kinds() );
		$subject = self::bits( array( 'sm_subject' ) );
		switch ( (string) ( $args['show'] ?? '' ) ) {
			case 'nothing':
				$condition = DocumentStore::unfiled_condition( $places | $subject, true );
				break;
			case 'place':
				$condition = DocumentStore::unfiled_condition( $places, false );
				break;
			case 'year':
				$condition = DocumentStore::unfiled_condition( self::bits( array_values( Config::year_taxonomies() ) ), false );
				break;
			default:
				$condition = DocumentStore::unfiled_condition( $places | $subject, false );
		}

		$page   = $this->documents->matching( (int) $run['id'], $condition, (int) ( $args['limit'] ?? 50 ), (int) ( $args['offset'] ?? 0 ) );
		$titles = $this->titles->of( array_column( $page['rows'], 'post_id' ) );
		$labels = Config::taxonomy_labels();
		$rows   = array();
		foreach ( $page['rows'] as $row ) {
			$has = array();
			foreach ( $labels as $taxonomy => $label ) {
				if ( $row['coverage'] & Config::taxonomy_bit( $taxonomy ) ) {
					$has[] = $label;
				}
			}
			$title  = $titles[ $row['post_id'] ] ?? array(
				'title'  => 'Memory ' . $row['post_id'],
				'url'    => '',
				'status' => '',
			);
			$rows[] = array(
				'memory'        => array(
					'text' => $title['title'],
					'url'  => $title['url'],
				),
				'number'        => $row['post_id'],
				'state'         => $title['status'],
				'public'        => $row['is_public'] ? 'Yes' : 'No',
				'filed_under'   => implode( ', ', $has ),
				'subject_field' => $row['has_subject'] ? 'Yes' : 'No',
				'pdf_text'      => $row['has_ocr'] ? 'Yes' : 'No',
			);
		}
		return array(
			'total' => $page['total'],
			'rows'  => $rows,
		);
	}

	/** @param string[] $taxonomies */
	private static function bits( array $taxonomies ): int {
		$bits = 0;
		foreach ( $taxonomies as $taxonomy ) {
			$bits |= Config::taxonomy_bit( $taxonomy );
		}
		return $bits;
	}
}
