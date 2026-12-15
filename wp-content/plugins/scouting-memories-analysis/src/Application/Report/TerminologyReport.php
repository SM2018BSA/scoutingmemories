<?php
namespace ScoutingMemories\Analysis\Application\Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Historical terminology: the words that set memories apart.
 *
 * One job: list every phrase the scan kept, the heaviest first. The weight (TF-IDF) is
 * high for a phrase that one memory repeats often while few other memories use it at all:
 * the special words of a time, a place or an event.
 */
final class TerminologyReport extends PhraseListReport {

	public function key(): string {
		return 'terminology';
	}

	public function title(): string {
		return 'Historical terminology';
	}

	public function intro(): string {
		return 'Every phrase the scan kept, the heaviest first. The weight is high when one memory repeats a phrase often while few other memories use it at all, so the special words of a time, a place or an event come first. Phrases found in only one memory are not kept.';
	}

	public function choices(): array {
		return array(
			''         => 'All phrases, heaviest first',
			'more'     => 'Two words or more, heaviest first',
			'pdf'      => 'Found in PDF text only',
			'memories' => 'All phrases, most memories first',
			'unknown'  => 'Not an approved subject',
			'az'       => 'All phrases, A to Z',
		);
	}

	protected function query( array $args ): array {
		$query = array( 'order' => 'weight' );
		switch ( (string) ( $args['show'] ?? '' ) ) {
			case 'more':
				$query['min_words'] = 2;
				break;
			case 'pdf':
				$query['seen'] = 'pdf';
				break;
			case 'memories':
				$query['order'] = 'memories';
				break;
			case 'unknown':
				$query['seen'] = 'unknown';
				break;
			case 'az':
				$query['order'] = 'phrase';
				break;
		}
		return $query;
	}
}
