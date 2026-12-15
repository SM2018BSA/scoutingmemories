<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyBuilder;
use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Decades;
use ScoutingMemories\Analysis\Domain\Coverage\FilingRows;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ExistingTerms;
use ScoutingMemories\Analysis\Infrastructure\WordPress\FilingStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report: data to look at.
 *
 * One job: list the oddities the scan met in how memories are filed, each with its number
 * and where to look. It is a report only: nothing is changed, here or anywhere.
 */
final class DataToLookAtReport implements Report {

	public function __construct(
		private CoverageStore $coverage,
		private FilingStore $filings,
		private HierarchyStore $hierarchy,
		private ExistingTerms $existing
	) {}

	public function key(): string {
		return 'data_to_look_at';
	}

	public function title(): string {
		return 'Data to look at';
	}

	public function intro(): string {
		return 'Oddities in how the memories are filed, as the scan found them. This is a report only: nothing is changed. Each line says what was found, how many public memories it touches, and where to look.';
	}

	public function columns(): array {
		return array(
			'finding'  => 'What was found',
			'memories' => 'Public memories',
			'look'     => 'Where to look',
		);
	}

	public function choices(): array {
		return array();
	}

	public function has_search(): bool {
		return false;
	}

	public function page( array $run, array $args ): array {
		$run_id = (int) $run['id'];
		$labels = Config::taxonomy_labels();
		$rows   = array();

		foreach ( Config::place_kinds() as $kind ) {
			$label = $labels[ $kind ] ?? $kind;
			foreach ( $this->coverage->all( $run_id, $kind ) as $row ) {
				$terms = array_map( 'strval', (array) ( $row['notes']['term_names'] ?? array() ) );
				if ( count( $terms ) > 1 ) {
					$rows[] = self::row(
						sprintf( '%s is kept as %d %s terms: %s. They are counted as one name here.', $row['label'], count( $terms ), $label, self::quoted( $terms ) ),
						(int) $row['public_documents'],
						sprintf( 'Posts, %s: the terms %s.', $label, self::quoted( $terms ) )
					);
				}
				foreach ( array_map( 'strval', (array) ( $row['notes']['not_in_index'] ?? array() ) ) as $term ) {
					$rows[] = self::row(
						sprintf( 'The %s term "%s" stands for no record of the index.', $label, $term ),
						(int) $row['public_documents'],
						sprintf( 'Posts, %s: the term "%s", and the memories that carry it.', $label, $term )
					);
				}
			}
		}

		$nothing = Config::no_value_words();
		foreach ( $this->existing->names( array_keys( $labels ) ) as $term ) {
			if ( isset( $nothing[ strtolower( trim( $term['name'] ) ) ] ) ) {
				$label  = $labels[ $term['taxonomy'] ] ?? $term['taxonomy'];
				$rows[] = self::row(
					sprintf( 'The %s taxonomy holds a term named "%s". The forms store it when nothing was chosen. It is not counted as a name.', $label, $term['name'] ),
					'',
					sprintf( 'Posts, %s: the term "%s".', $label, $term['name'] )
				);
			}
		}

		$decades = $this->filings->sets( $run_id, array( FilingRows::DECADE ) )[ FilingRows::DECADE ];
		$several = count( $decades[ Decades::SEVERAL ] ?? array() );
		$no_year = count( $decades[ Decades::NONE ] ?? array() );
		if ( $several > 0 ) {
			$rows[] = self::row(
				sprintf( 'The start year and the end year are more than %d decades apart. Such a memory fits no single period.', Config::coverage()['max_decades'] ),
				$several,
				'The report "Coverage by name" counts them under "Several periods".'
			);
		}
		if ( $no_year > 0 ) {
			$rows[] = self::row( 'No start year and no end year.', $no_year, 'The report "Unfiled memories", choice "No year".' );
		}

		$account = (array) ( $this->hierarchy->line( $run_id, HierarchyBuilder::ACCOUNT )['details']['account'] ?? array() );
		if ( ! empty( $account['unplaced'] ) ) {
			$rows[] = self::row( 'No council, no camp and no lodge.', (int) $account['unplaced'], 'Card Discovery Laboratory, tab "Recommended hierarchy", "Memories with no council, camp or lodge".' );
			foreach ( (array) ( $account['phrases'] ?? array() ) as $phrase ) {
				if ( 'index' === ( $phrase['known_as'] ?? '' ) && (int) $phrase['memories'] >= 5 ) {
					$rows[] = self::row(
						sprintf( 'No council, camp or lodge is chosen, yet the title or the Subject field names "%s", a name of the index.', $phrase['phrase'] ),
						(int) $phrase['memories'],
						sprintf( 'The report "Subject frequency": search for "%s".', $phrase['phrase'] )
					);
				}
			}
		}

		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$limit  = max( 1, (int) ( $args['limit'] ?? 50 ) );
		return array(
			'total'   => count( $rows ),
			'rows'    => array_slice( $rows, $offset, $limit ),
			'summary' => array( sprintf( '%s things to look at.', number_format( count( $rows ) ) ) ),
		);
	}

	/**
	 * @param int|string $memories
	 * @return array{finding:string,memories:int|string,look:string}
	 */
	private static function row( string $finding, $memories, string $look ): array {
		return array(
			'finding'  => $finding,
			'memories' => $memories,
			'look'     => $look,
		);
	}

	/** @param string[] $terms */
	private static function quoted( array $terms ): string {
		return implode( ' and ', array_map( static fn( string $term ): string => '"' . $term . '"', $terms ) );
	}
}
