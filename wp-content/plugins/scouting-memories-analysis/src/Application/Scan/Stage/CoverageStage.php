<?php
namespace ScoutingMemories\Analysis\Application\Scan\Stage;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Aboutness;
use ScoutingMemories\Analysis\Domain\Coverage\Breakdown;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Domain\Coverage\MemorySets;
use ScoutingMemories\Analysis\Domain\Scan\StepBudget;
use ScoutingMemories\Analysis\Infrastructure\Integration\ScoutingFormsIndex;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\TermQueries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stage 7: coverage.
 *
 * One job: for the next names (councils, camps, lodges, states and approved subjects that
 * a public memory carries), count the distinct public memories that are about each, split
 * that number by category, decade and state, and count the passing mentions apart. Fifty
 * names a step; the place is kept in the scan's row.
 */
final class CoverageStage implements Stage {

	private const SLICE = 50;

	public function __construct(
		private FilingStore $filings,
		private CoverageStore $coverage,
		private TermQueries $phrases,
		private ScoutingFormsIndex $index
	) {}

	public function run( array $run, StepBudget $budget ): StageResult {
		$run_id  = (int) $run['id'];
		$offset  = (int) $run['stage_cursor'];
		$kinds   = Config::coverage()['kinds'];
		$places  = Config::place_kinds();
		$sets    = $this->filings->sets( $run_id, $kinds );
		$by      = array(
			'category' => $this->filings->by_memory( $run_id, 'category' ),
			'decade'   => $this->filings->by_memory( $run_id, FilingRows::DECADE ),
			'state'    => $this->filings->by_memory( $run_id, 'state' ),
		);
		$of_kind = array();
		foreach ( $sets as $kind => $names ) {
			$of_kind[ $kind ] = MemorySets::distinct( $names );
		}

		do {
			$names = $this->filings->names( $run_id, $kinds, self::SLICE, $offset );
			$rows  = array();
			foreach ( $names as $name ) {
				$kind     = $name['kind'];
				$carriers = $sets[ $kind ][ $name['name_key'] ] ?? array();
				$found    = in_array( $kind, $places, true ) ? array() : $this->named_in( $run_id, $name['name_key'] );
				$split    = Aboutness::split( $carriers, $found['fields'] ?? array() );
				$about    = $split['about'];
				$notes    = array(
					'carried'    => count( $carriers ),
					'pdf_once'   => (int) ( $found['pdf_once'] ?? 0 ),
					'term_names' => $name['term_names'],
				);
				if ( in_array( $kind, $places, true ) && $this->index->is_available() ) {
					$notes['not_in_index'] = array_values( array_filter( $name['term_names'], fn( string $term ): bool => null === $this->index->find( $kind, $term ) ) );
				}
				$rows[] = array(
					'kind'              => $kind,
					'name_key'          => $name['name_key'],
					'label'             => $this->label( $kind, $name['term_names'] ),
					'slugs'             => $name['slugs'],
					'public_documents'  => count( $about ),
					'passing_documents' => count( $split['passing'] ),
					'kind_share'        => ( $of_kind[ $kind ] ?? 0 ) > 0 ? count( $carriers ) / $of_kind[ $kind ] : 0,
					'by_category'       => Breakdown::count( $about, $by['category'] ),
					'by_decade'         => Breakdown::count( $about, $by['decade'] ),
					'by_state'          => 'state' === $kind ? array() : Breakdown::count( $about, $by['state'] ),
					'notes'             => $notes,
				);
			}
			$this->coverage->add( $run_id, $rows );
			$offset += count( $names );
			if ( count( $names ) < self::SLICE ) {
				return new StageResult( true );
			}
		} while ( ! $budget->half_time_is_up() );

		return new StageResult( false, array( 'stage_cursor' => $offset ) );
	}

	/**
	 * Where the names of an approved subject were found in public memories.
	 *
	 * @return array{fields:array<int,int>,pdf_once:int} Post number => field flags of all its names together; and the most public memories any one of its names is in once or twice in PDF text only.
	 */
	private function named_in( int $run_id, string $entry_key ): array {
		$rows   = $this->phrases->of_entry( $run_id, $entry_key );
		$fields = array();
		foreach ( $this->phrases->public_memories( $run_id, array_column( $rows, 'id' ) ) as $memories ) {
			foreach ( $memories as $post_id => $pair ) {
				$fields[ $post_id ] = ( $fields[ $post_id ] ?? 0 ) | $pair[1];
			}
		}
		return array(
			'fields'   => $fields,
			'pdf_once' => $rows ? max( array_column( $rows, 'public_passing_documents' ) ) : 0,
		);
	}

	/**
	 * The name a person knows it by: the name of its record in the index when one of its
	 * terms stands for a record, otherwise the first term's own name made readable.
	 *
	 * @param string[] $term_names
	 */
	private function label( string $kind, array $term_names ): string {
		foreach ( $term_names as $term ) {
			if ( in_array( $kind, Config::place_kinds(), true ) && null !== $this->index->find( $kind, $term ) ) {
				return $this->index->term_label( $kind, $term );
			}
		}
		$first = (string) ( $term_names[0] ?? '' );
		return in_array( $kind, Config::place_kinds(), true ) ? $this->index->term_label( $kind, $first ) : $first;
	}
}
