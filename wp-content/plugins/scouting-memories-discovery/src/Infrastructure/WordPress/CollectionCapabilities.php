<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Who may make and change collections.
 *
 * One job: answer WordPress's permission question for collections from the person's ROLE.
 * Nothing is written to the roles in the database (the site's three access plugins keep
 * managing those untouched), and the check is by role because on this site a second role
 * can switch a capability off for an administrator.
 */
final class CollectionCapabilities {

	public function register(): void {
		add_filter( 'user_has_cap', array( $this, 'grant' ), 20, 4 );
	}

	/** True when the person signed in may manage collections. */
	public static function current_user_can_manage(): bool {
		return current_user_can( 'edit_' . CollectionPostType::CAPABILITY_TYPE[1] );
	}

	/**
	 * @param array<string,bool> $allcaps What the person may do.
	 * @param string[]           $caps    What is being asked.
	 * @param array<int,mixed>   $args    The question's details.
	 * @param \WP_User           $user    The person.
	 * @return array<string,bool>
	 */
	public function grant( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof \WP_User || ! array_intersect( Config::manager_roles(), (array) $user->roles ) ) {
			return $allcaps;
		}
		foreach ( (array) $caps as $cap ) {
			if ( is_string( $cap ) && in_array( $cap, self::capabilities(), true ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/** @return string[] The collection capabilities WordPress derives from the post type. */
	private static function capabilities(): array {
		static $capabilities = array();
		if ( ! $capabilities ) {
			// Asked before the post type exists (early in a request): nothing to grant yet, and
			// nothing is remembered, so the next question looks again.
			$type = get_post_type_object( CollectionPostType::NAME );
			if ( $type ) {
				$capabilities = array_values( array_filter( (array) $type->cap, static fn( $cap ) => is_string( $cap ) && false !== strpos( $cap, CollectionPostType::CAPABILITY_TYPE[0] ) ) );
			}
		}
		return $capabilities;
	}
}
