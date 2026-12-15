<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The lines of the recommended hierarchy, as they are kept.
 *
 * One job: keep the lines of a scan in the recommendations table under the type
 * "hierarchy", and give them back by their key. A line's key is kept with "h:" in front,
 * so it can never be taken for the key of a single candidate.
 */
final class HierarchyStore {

	public const TYPE   = RecommendationRepository::HIERARCHY;
	public const PREFIX = 'h:';

	public function __construct( private RecommendationRepository $recommendations ) {}

	public function clear( int $run_id ): void {
		$this->recommendations->delete_type( $run_id, self::TYPE );
	}

	/**
	 * @param array{title:string,score:int,signals:array<string,mixed>,evidence:array<string,mixed>,proposal:array<string,mixed>,details:array<string,mixed>} $row
	 * @return int The line's number.
	 */
	public function add( int $run_id, string $key, array $row ): int {
		return $this->recommendations->add( $run_id, self::TYPE, self::PREFIX . $key, $row['title'], $row['score'], $row['signals'], $row['evidence'], $row['proposal'], $row['details'] );
	}

	/**
	 * Every line of a scan, parents before the lines under them.
	 *
	 * @return array<string,array<string,mixed>> Key => the line (a row of RecommendationRepository, with "key").
	 */
	public function lines( int $run_id ): array {
		$lines  = array();
		$offset = 0;
		do {
			$page = $this->recommendations->page(
				$run_id,
				array(
					'type'   => self::TYPE,
					'limit'  => 500,
					'offset' => $offset,
				)
			);
			foreach ( $page['rows'] as $row ) {
				$row['key']           = substr( (string) $row['subject_key'], strlen( self::PREFIX ) );
				$lines[ $row['key'] ] = $row;
			}
			$offset += 500;
		} while ( $offset < $page['total'] );
		return $lines;
	}

	/** @return array<string,mixed>|null */
	public function line( int $run_id, string $key ): ?array {
		$row = $this->recommendations->by_key( $run_id, self::TYPE, self::PREFIX . $key );
		if ( $row ) {
			$row['key'] = $key;
		}
		return $row;
	}

	/** Writes onto the lines of a scan what people decided about the same lines before. */
	public function apply_decisions( int $run_id ): void {
		Sql::run(
			'UPDATE ' . Schema::table( 'recommendations' ) . ' r JOIN ' . Schema::table( 'decisions' ) . " d ON d.type = r.type AND d.subject_key = r.subject_key
			SET r.status = d.status, r.decided_by = d.decided_by, r.decided_at = d.decided_at, r.sent_ref = d.sent_ref, r.sent_note = d.sent_note
			WHERE r.run_id = {$run_id} AND r.type = '" . self::TYPE . "' AND d.status IN ('approved','rejected','sent')"
		); // A whole number and a fixed word only.
	}
}
