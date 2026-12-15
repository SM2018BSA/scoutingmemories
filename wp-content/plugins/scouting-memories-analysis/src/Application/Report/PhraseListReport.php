<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The reports that list phrases: subject frequency, historical terminology and unknown
 * terminology.
 *
 * One job: turn one page of a scan's phrases into rows. The two reports differ only in
 * which phrases they list and in what order, which the classes below it say.
 */
abstract class PhraseListReport implements Report {

	public function __construct( protected TermQueries $terms ) {}

	public function has_search(): bool {
		return true;
	}

	public function columns(): array {
		return array(
			'phrase'      => 'Phrase',
			'memories'    => 'Memories',
			'public'      => 'Public memories',
			'in_title'    => 'In titles',
			'in_subject'  => 'In the Subject field',
			'in_ocr'      => 'In PDF text',
			'times'       => 'Times in all',
			'weight'      => 'Weight',
			'approved_as' => 'Already known as',
		);
	}

	/**
	 * @param array<string,mixed> $args What the person chose.
	 * @return array<string,mixed> The same, in the words of TermQueries::page().
	 */
	abstract protected function query( array $args ): array;

	public function page( array $run, array $args ): array {
		$query = array_merge(
			$this->query( $args ),
			array(
				'search' => (string) ( $args['search'] ?? '' ),
				'limit'  => (int) ( $args['limit'] ?? 50 ),
				'offset' => (int) ( $args['offset'] ?? 0 ),
			)
		);
		$page  = $this->terms->page( (int) $run['id'], $query );
		$rows  = array();
		foreach ( $page['rows'] as $term ) {
			$rows[] = array(
				'phrase'      => array(
					'text' => (string) $term['term'],
					'view' => 'phrase',
					'id'   => (int) $term['id'],
				),
				'memories'    => (int) $term['document_frequency'],
				'public'      => (int) $term['public_document_frequency'],
				'in_title'    => (int) $term['in_title'],
				'in_subject'  => (int) $term['in_subject'],
				'in_ocr'      => (int) $term['in_ocr'],
				'times'       => (int) $term['total_frequency'],
				'weight'      => number_format( (float) $term['best_tfidf'], 2 ),
				'approved_as' => self::known_as( $term ),
			);
		}
		return array(
			'total' => $page['total'],
			'rows'  => $rows,
		);
	}

	/**
	 * What the archive already knows a phrase as, in words; empty when nothing covers it.
	 *
	 * @param array<string,mixed> $term
	 */
	public static function known_as( array $term ): string {
		if ( '' !== (string) $term['matched_entry_key'] ) {
			return sprintf( 'Approved subject: %s', (string) $term['matched_entry_key'] );
		}
		switch ( (string) ( $term['known_as'] ?? '' ) ) {
			case 'index':
				return 'A name in the index';
			case 'general':
				return 'An everyday word';
		}
		return '';
	}
}
