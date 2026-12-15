<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Domain\Report\SubjectTidyUp;
use ScoutingMemories\Analysis\Infrastructure\WordPress\SubjectValueStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subject-field tidy-up: how the values people typed in the Subject field could be tidied.
 *
 * One job: list every value exactly as typed, with the other spellings of the same subject
 * and a suggested spelling. It is a report only: no value is changed, here or anywhere.
 */
final class SubjectFieldReport implements Report {

	public function __construct( private SubjectValueStore $values ) {}

	public function key(): string {
		return 'subject-field';
	}

	public function title(): string {
		return 'Subject-field tidy-up';
	}

	public function intro(): string {
		return 'Every value people typed in the Subject field, exactly as typed, the most used first. "Other spellings" are values that look like the same subject; "Suggested spelling" is the one most memories use. This is a report only: nothing is changed.';
	}

	public function columns(): array {
		return array(
			'value'     => 'Value as typed',
			'memories'  => 'Memories',
			'public'    => 'Public memories',
			'others'    => 'Other spellings',
			'suggested' => 'Suggested spelling',
			'notes'     => 'Worth a look',
		);
	}

	public function choices(): array {
		return array(
			''     => 'All values',
			'tidy' => 'Values with another spelling',
			'look' => 'Values worth a look',
			'once' => 'Values used in one memory only',
		);
	}

	public function has_search(): bool {
		return true;
	}

	public function page( array $run, array $args ): array {
		$rows   = SubjectTidyUp::review( $this->values->all( (int) $run['id'] ) );
		$show   = (string) ( $args['show'] ?? '' );
		$search = mb_strtolower( trim( (string) ( $args['search'] ?? '' ) ), 'UTF-8' );

		$rows = array_values(
			array_filter(
				$rows,
				static function ( array $row ) use ( $show, $search ): bool {
					if ( '' !== $search && ! str_contains( mb_strtolower( $row['raw'], 'UTF-8' ), $search ) ) {
						return false;
					}
					switch ( $show ) {
						case 'tidy':
							return (bool) $row['other_spellings'];
						case 'look':
							return (bool) array_diff( $row['notes'], array( SubjectTidyUp::USED_ONCE ) );
						case 'once':
							return 1 === $row['memories'];
					}
					return true;
				}
			)
		);

		$out = array();
		foreach ( array_slice( $rows, max( 0, (int) ( $args['offset'] ?? 0 ) ), max( 1, (int) ( $args['limit'] ?? 50 ) ) ) as $row ) {
			$out[] = array(
				'value'     => $row['raw'],
				'memories'  => $row['memories'],
				'public'    => $row['public'],
				'others'    => implode( ' | ', $row['other_spellings'] ),
				'suggested' => $row['suggested'],
				'notes'     => implode( ' ', $row['notes'] ),
			);
		}
		return array(
			'total' => count( $rows ),
			'rows'  => $out,
		);
	}
}
