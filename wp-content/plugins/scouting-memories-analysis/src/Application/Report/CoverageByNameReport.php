<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Coverage\Decades;
use ScoutingMemories\Analysis\Infrastructure\Integration\DiscoveryRegistry;
use ScoutingMemories\Analysis\Infrastructure\WordPress\CoverageStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report: coverage by name.
 *
 * One job: for each council, camp, lodge, state or approved subject that a public memory
 * carries, the number of distinct public memories that are about it, and that number split
 * by archival category, by decade and by state. Names on record are said in a line of
 * their own, from the Discovery plugin only, and are never mixed with the memories.
 */
final class CoverageByNameReport implements Report {

	private const KINDS = array(
		'council'    => 'Councils',
		'camp'       => 'Camps',
		'lodge'      => 'Lodges',
		'state'      => 'States',
		'sm_subject' => 'Approved subjects',
	);

	public function __construct(
		private CoverageStore $coverage,
		private DiscoveryRegistry $registry
	) {}

	public function key(): string {
		return 'coverage_names';
	}

	public function title(): string {
		return 'Coverage by name';
	}

	public function intro(): string {
		return 'What the archive really holds for each name. "Public memories about it" counts each memory once: it carries the term, or (for an approved subject) names it in the title or the Subject field. A memory with two categories is counted under both, so the parts can add up to more than the whole. "Passing mentions" are memories that only mention it in the description or the PDF text; they are counted apart.';
	}

	public function columns(): array {
		return array(
			'name'       => 'Name',
			'public'     => 'Public memories about it',
			'share'      => 'Share of its kind',
			'categories' => 'By archival category',
			'decades'    => 'By decade',
			'states'     => 'By state',
			'passing'    => 'Passing mentions',
		);
	}

	public function choices(): array {
		return self::KINDS;
	}

	public function has_search(): bool {
		return true;
	}

	public function page( array $run, array $args ): array {
		$kind = isset( self::KINDS[ (string) ( $args['show'] ?? '' ) ] ) ? (string) $args['show'] : 'council';
		$page = $this->coverage->page( (int) $run['id'], $kind, (string) ( $args['search'] ?? '' ), (int) ( $args['limit'] ?? 50 ), (int) ( $args['offset'] ?? 0 ) );
		$rows = array();
		foreach ( $page['rows'] as $row ) {
			$rows[] = array(
				'name'       => (string) $row['label'],
				'public'     => (int) $row['public_documents'],
				'share'      => round( 100 * (float) $row['kind_share'] ) . '%',
				'categories' => self::parts( (array) $row['by_category'], static fn( string $key ): string => ucwords( str_replace( '-', ' ', $key ) ) ),
				'decades'    => self::parts( (array) $row['by_decade'], array( Decades::class, 'label' ) ),
				'states'     => self::parts( (array) $row['by_state'], 'strval' ),
				'passing'    => 'sm_subject' === $kind ? (int) $row['passing_documents'] : '',
			);
		}
		return array(
			'total'   => $page['total'],
			'rows'    => $rows,
			'summary' => $this->summary( (int) $run['id'], $kind ),
		);
	}

	/** @return string[] */
	private function summary( int $run_id, string $kind ): array {
		$label = strtolower( self::KINDS[ $kind ] );
		$with  = (int) ( $this->coverage->names_with_memories( $run_id )[ $kind ] ?? 0 );
		$lines = array( sprintf( '%s %s have at least one public memory that is about them.', number_format( $with ), $label ) );
		if ( in_array( $kind, Config::place_kinds(), true ) ) {
			$source  = $this->registry->source( $kind );
			$lines[] = $source
				? sprintf( '%s %s are on record; %s of them have at least one public memory. The number on record is not content and is never a reason for a collection.', number_format( $source['total'] ), $label, number_format( $source['with_public_documents'] ) )
				: sprintf( 'How many %s are on record is not known yet: Scouting Memories Discovery does not say.', $label );
		}
		$share = Config::coverage()['concentration_share'];
		foreach ( $this->coverage->page( $run_id, $kind, '', 5, 0 )['rows'] as $row ) {
			if ( 'sm_subject' !== $kind && (float) $row['kind_share'] >= $share ) {
				$lines[] = sprintf( '%s holds a large share: %s public memories, %d%% of all that carry one of the %s.', $row['label'], number_format( (int) $row['public_documents'] ), (int) round( 100 * (float) $row['kind_share'] ), $label );
			}
		}
		return $lines;
	}

	/**
	 * "History 165, Photographs 30": the six largest parts, then how many more there are.
	 *
	 * @param array<string,int> $counts
	 */
	private static function parts( array $counts, callable $label ): string {
		$shown = array();
		foreach ( array_slice( $counts, 0, 6, true ) as $key => $memories ) {
			$shown[] = $label( (string) $key ) . ' ' . number_format( (int) $memories );
		}
		$more = count( $counts ) - count( $shown );
		return implode( ', ', $shown ) . ( $more > 0 ? sprintf( ', and %d more', $more ) : '' );
	}
}
