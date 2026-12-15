<?php
namespace ScoutingMemories\Analysis\Application\Report;

use ScoutingMemories\Analysis\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unknown terminology: what people typed that nothing in the archive covers yet.
 *
 * One job: list the phrases named in titles or the Subject field that are not an approved
 * subject, not a name in the index (a category, council, camp, lodge or approved
 * term) and not an everyday word. These are the words a historian has not placed yet.
 */
final class UnknownTerminologyReport extends PhraseListReport {

	public function key(): string {
		return 'unknown-terminology';
	}

	public function title(): string {
		return 'Unknown terminology';
	}

	public function intro(): string {
		return sprintf(
			'Phrases that people typed in the title or the Subject field of at least %d memories, and that nothing covers yet: not an approved subject, not a name in the index (a category, council, camp, lodge or approved term) and not an everyday word. A phrase leaves this list when its subject is approved in the historical dictionary, or when it is set aside as an everyday word in the Card Discovery Laboratory; either shows after the next scan.',
			$this->min_typed()
		);
	}

	public function choices(): array {
		return array(
			''         => 'All, most named first',
			'more'     => 'Two words or more',
			'subject'  => 'Named in the Subject field',
			'memories' => 'All, most memories first',
			'az'       => 'All, A to Z',
		);
	}

	public function columns(): array {
		$columns = parent::columns();
		unset( $columns['approved_as'] );
		return $columns;
	}

	protected function query( array $args ): array {
		$query = array(
			'seen'      => 'new',
			'min_typed' => $this->min_typed(),
			'order'     => 'evidence',
		);
		switch ( (string) ( $args['show'] ?? '' ) ) {
			case 'more':
				$query['min_words'] = 2;
				break;
			case 'subject':
				$query['in_subject'] = true;
				break;
			case 'memories':
				$query['order'] = 'memories';
				break;
			case 'az':
				$query['order'] = 'phrase';
				break;
		}
		return $query;
	}

	private function min_typed(): int {
		return max( 1, (int) ( Config::analysis()['unknown_min_typed'] ?? 2 ) );
	}
}
