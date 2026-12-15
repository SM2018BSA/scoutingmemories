<?php
namespace ScoutingMemories\Analysis\Application\Report;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Subject frequency: what the memories say they are about, and how often.
 *
 * One job: list the phrases people typed in titles and in the Subject field, the most
 * named first.
 */
final class SubjectFrequencyReport extends PhraseListReport {

	public function key(): string {
		return 'subjects';
	}

	public function title(): string {
		return 'Subject frequency';
	}

	public function intro(): string {
		return 'The words and phrases people typed in titles and in the Subject field, the most named first. "Memories" counts every memory the phrase is in; "In titles" and "In the Subject field" count the memories that name it there. Click a phrase to see its memories.';
	}

	public function choices(): array {
		return array(
			''         => 'All phrases',
			'one'      => 'One word',
			'more'     => 'Two words or more',
			'subject'  => 'Typed in the Subject field',
			'approved' => 'Approved subjects only',
		);
	}

	protected function query( array $args ): array {
		$query = array(
			'seen'  => 'typed',
			'order' => 'evidence',
		);
		switch ( (string) ( $args['show'] ?? '' ) ) {
			case 'one':
				$query['words'] = 1;
				break;
			case 'more':
				$query['min_words'] = 2;
				break;
			case 'subject':
				$query['seen'] = 'subject';
				break;
			case 'approved':
				$query['seen'] = 'approved';
				break;
		}
		return $query;
	}
}
