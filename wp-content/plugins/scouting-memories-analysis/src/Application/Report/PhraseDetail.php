<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Application\Scan\AnalyzerFactory;
use ScoutingMemories\Analysis\Domain\Text\FieldFlags;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CooccurrenceStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\MemoryTitles;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything a scan knows about one phrase.
 *
 * One job: the phrase's numbers, the memories it is listed against (and where in each),
 * and the phrases most often found in the same memories.
 */
final class PhraseDetail {

	public function __construct(
		private TermQueries $terms,
		private CooccurrenceStore $together,
		private MemoryTitles $titles
	) {}

	/**
	 * @param array<string,mixed> $run
	 * @return array<string,mixed>|null Null when the scan did not keep the phrase.
	 */
	public function by_phrase( array $run, string $phrase, int $limit = 50, int $offset = 0 ): ?array {
		$term = $this->terms->find( (int) $run['id'], AnalyzerFactory::normalizer( (array) $run['settings'] )->phrase( $phrase ) );
		return $term ? $this->detail( $run, $term, $limit, $offset ) : null;
	}

	/**
	 * @param array<string,mixed> $run
	 * @return array<string,mixed>|null
	 */
	public function by_id( array $run, int $term_id, int $limit = 50, int $offset = 0 ): ?array {
		$term = $this->terms->get( (int) $run['id'], $term_id );
		return $term ? $this->detail( $run, $term, $limit, $offset ) : null;
	}

	/**
	 * @param array<string,mixed> $run
	 * @param array<string,mixed> $term
	 * @return array<string,mixed>
	 */
	private function detail( array $run, array $term, int $limit, int $offset ): array {
		$page   = $this->terms->memories_of( (int) $run['id'], (int) $term['id'], $limit, $offset );
		$public = $this->terms->memories_of( (int) $run['id'], (int) $term['id'], 1, 0, true );
		$titles = $this->titles->of( array_column( $page['rows'], 'post_id' ) );
		$rows   = array();
		foreach ( $page['rows'] as $row ) {
			$title  = $titles[ $row['post_id'] ] ?? array(
				'title' => 'Memory ' . $row['post_id'],
				'url'   => '',
			);
			$rows[] = array(
				'post_id'   => $row['post_id'],
				'title'     => $title['title'],
				'url'       => $title['url'],
				'times'     => $row['frequency'],
				'where'     => FieldFlags::describe( $row['fields'] ),
				'is_public' => $row['is_public'],
			);
		}
		return array(
			'term_id'                 => (int) $term['id'],
			'phrase'                  => (string) $term['term'],
			'memories'                => (int) $term['document_frequency'],
			'public_memories'         => (int) $term['public_document_frequency'],
			'listed_memories'         => $page['total'],
			'listed_public_memories'  => $public['total'],
			'passing_mentions'        => (int) $term['passing_documents'],
			'public_passing_mentions' => (int) $term['public_passing_documents'],
			'in_titles'               => (int) $term['in_title'],
			'in_subject_field'        => (int) $term['in_subject'],
			'in_pdf_text'             => (int) $term['in_ocr'],
			'times_in_all'            => (int) $term['total_frequency'],
			'weight'                  => (float) $term['best_tfidf'],
			'approved_subject'        => (string) $term['matched_entry_key'],
			'known_as'                => PhraseListReport::known_as( $term ),
			'found_with'              => $this->together->partners( (int) $run['id'], (int) $term['id'], 20 ),
			'memory_rows'             => $rows,
		);
	}
}
