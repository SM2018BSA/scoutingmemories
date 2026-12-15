<?php
namespace ScoutingMemories\Discovery\Domain\Collection;

/**
 * A new arrangement of the collection tree, checked.
 *
 * One job: compare the arrangement a person sent with the collections as they are, refuse it
 * when it cannot be (a collection missing or unknown, a collection under itself, more levels
 * than allowed, two collections in one place with the same address name), and otherwise say
 * exactly which collections change place: their new parent and their new position.
 *
 * Only a place where something really moved is renumbered. A place whose collections are
 * the same, in the same order, as before keeps the position numbers it has, whatever they
 * are: moving one card never rewrites the rest of the tree.
 *
 * Nothing here reads or writes anything; it only works on the two lists it is given.
 */
final class TreePlan {

	public const STALE        = 'stale';
	public const INVALID      = 'invalid';
	public const LOOP         = 'loop';
	public const TOO_DEEP     = 'deep';
	public const SAME_ADDRESS = 'same_address';

	/** Positions are written 10 apart, the way WordPress users number page order. */
	public const STEP = 10;

	/**
	 * @param string                                  $error   '' when the arrangement can be saved; else one of the words above.
	 * @param string                                  $detail  For same_address: the address name that appears twice.
	 * @param array<int,array{parent:int,order:int}> $changes Collection number => where it goes. Only the ones that move.
	 */
	private function __construct(
		public readonly string $error,
		public readonly string $detail,
		public readonly array $changes
	) {}

	/**
	 * @param array<int,array{parent:int,order:int,slug:string}> $current   The collections now, in the order they are shown: number => parent, position, address name.
	 * @param mixed                                              $proposed  What was sent: a list, in order, of { id, parent }.
	 * @param int                                                $max_depth How many levels a tree may have.
	 */
	public static function check( array $current, $proposed, int $max_depth ): self {
		if ( ! is_array( $proposed ) ) {
			return new self( self::INVALID, '', array() );
		}

		$parents = array();
		foreach ( $proposed as $row ) {
			$id     = is_array( $row ) && is_numeric( $row['id'] ?? null ) ? (int) $row['id'] : 0;
			$parent = is_array( $row ) && is_numeric( $row['parent'] ?? null ) ? (int) $row['parent'] : -1;
			if ( $id < 1 || $parent < 0 || isset( $parents[ $id ] ) ) {
				return new self( self::INVALID, '', array() );
			}
			$parents[ $id ] = $parent;
		}

		// The arrangement must be of exactly the collections that exist now.
		if ( array_diff_key( $current, $parents ) || array_diff_key( $parents, $current ) ) {
			return new self( self::STALE, '', array() );
		}

		$places = array();
		$slugs  = array();
		foreach ( $parents as $id => $parent ) {
			if ( $parent === $id ) {
				return new self( self::LOOP, '', array() );
			}
			if ( $parent > 0 && ! isset( $parents[ $parent ] ) ) {
				return new self( self::INVALID, '', array() );
			}

			// Walk up to the top: a walk longer than the tree is tall is a circle.
			$levels = 1;
			$above  = $parent;
			while ( $above > 0 ) {
				++$levels;
				if ( $levels > count( $parents ) ) {
					return new self( self::LOOP, '', array() );
				}
				$above = $parents[ $above ];
			}
			if ( $levels > $max_depth ) {
				return new self( self::TOO_DEEP, '', array() );
			}

			$slug = (string) ( $current[ $id ]['slug'] ?? '' );
			if ( '' !== $slug ) {
				if ( isset( $slugs[ $parent ][ $slug ] ) ) {
					return new self( self::SAME_ADDRESS, $slug, array() );
				}
				$slugs[ $parent ][ $slug ] = true;
			}

			$places[ $parent ][] = $id;
		}

		// Each place as it is now, in the order shown: by position number, ties as they were given.
		$now = array();
		foreach ( $current as $id => $row ) {
			$now[ (int) $row['parent'] ][] = $id;
		}
		foreach ( $now as $parent => $ids ) {
			usort( $ids, static fn ( int $a, int $b ): int => (int) $current[ $a ]['order'] <=> (int) $current[ $b ]['order'] );
			$now[ $parent ] = $ids;
		}

		$changes = array();
		foreach ( $places as $parent => $ids ) {
			if ( ( $now[ $parent ] ?? array() ) === $ids ) {
				continue;
			}
			foreach ( $ids as $seat => $id ) {
				$order = ( $seat + 1 ) * self::STEP;
				if ( $parent !== (int) $current[ $id ]['parent'] || $order !== (int) $current[ $id ]['order'] ) {
					$changes[ $id ] = array(
						'parent' => $parent,
						'order'  => $order,
					);
				}
			}
		}
		return new self( '', '', $changes );
	}

	public function is_ok(): bool {
		return '' === $this->error;
	}
}
