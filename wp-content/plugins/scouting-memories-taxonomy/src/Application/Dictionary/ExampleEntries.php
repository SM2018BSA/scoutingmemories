<?php
namespace ScoutingMemories\Taxonomy\Application\Dictionary;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Rules\RuleService;
use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The worked example: the National Jamborees.
 *
 * One job: enter the example's subjects and rules from the plugin's configuration, each as
 * a candidate entry (unverified) or a draft rule, exactly as if a person had typed them.
 * Anything that is already there is left as it is. Nothing is approved or validated here:
 * a historian checks each fact against its source first.
 */
final class ExampleEntries {

	public function __construct(
		private DictionaryService $dictionary,
		private RuleService $rules
	) {}

	/** @return array<string,mixed> Adds entries_added, rules_added, already_there and problems. */
	public function enter_national_jamborees(): array {
		if ( ! current_user_can( 'smt_manage_vocabulary' ) || ! current_user_can( 'smt_manage_rules' ) ) {
			return Answer::error( Answer::NOT_ALLOWED, 'You need the right to manage the dictionary and the right to manage rules.' );
		}
		$example  = Config::national_jamborees();
		$entries  = 0;
		$rules    = 0;
		$there    = 0;
		$problems = array();

		foreach ( $example['entries'] as $entry ) {
			$answer = $this->dictionary->propose( $entry );
			self::count( $answer, (string) $entry['entry_key'], $entries, $there, $problems );
		}
		foreach ( $example['rules'] as $rule ) {
			$answer = $this->rules->propose( $rule );
			self::count( $answer, (string) $rule['rule_key'], $rules, $there, $problems );
		}
		return Answer::ok(
			array(
				'entries_added' => $entries,
				'rules_added'   => $rules,
				'already_there' => $there,
				'problems'      => $problems,
			)
		);
	}

	/**
	 * @param array<string,mixed>  $answer
	 * @param array<string,string> $problems
	 */
	private static function count( array $answer, string $key, int &$added, int &$there, array &$problems ): void {
		if ( $answer['ok'] ) {
			++$added;
		} elseif ( Answer::CONFLICT === ( $answer['errors'][0]['code'] ?? '' ) ) {
			++$there;
		} else {
			$problems[ $key ] = Answer::first_message( $answer );
		}
	}
}
