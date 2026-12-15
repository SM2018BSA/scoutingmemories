<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress;

use ScoutingMemories\Taxonomy\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may review, manage the vocabulary and rules, run the queue and file memories.
 *
 * One job: answer WordPress's permission question for the plugin's five rights from the
 * person's ROLE (contract section 11). Nothing is written to the roles in the database, so
 * switching the plugin off leaves no trace there, and the site's three access plugins keep
 * managing the roles untouched.
 */
final class Capabilities {

	public function register(): void {
		add_filter( 'user_has_cap', array( $this, 'grant' ), 20, 4 );
	}

	/**
	 * @param array<string,bool> $allcaps What the person may do.
	 * @param string[]           $caps    What is being asked.
	 * @param array<int,mixed>   $args    The question's details.
	 * @param \WP_User           $user    The person.
	 * @return array<string,bool>
	 */
	public function grant( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $allcaps;
		}
		$rights = Config::rights();
		foreach ( (array) $caps as $cap ) {
			if ( is_string( $cap ) && isset( $rights[ $cap ] ) && array_intersect( $rights[ $cap ], (array) $user->roles ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}
}
