<?php
namespace ScoutingMemories\Analysis\Domain\Document;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "A memory the public may see" (shared contract, section 4).
 *
 * One job: the rule, word for word: published, no password, and not limited to a role.
 * Only such memories are counted in a recommendation.
 */
final class PublicVisibility {

	public static function is_public( string $status, string $password, bool $limited_to_a_role ): bool {
		return 'publish' === $status && '' === $password && ! $limited_to_a_role;
	}
}
