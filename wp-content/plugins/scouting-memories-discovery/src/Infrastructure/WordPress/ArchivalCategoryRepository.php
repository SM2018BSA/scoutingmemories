<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Archive\ArchivalCategory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The six archival categories as they exist on this copy of the site.
 *
 * One job: find each configured category by its slug and pair it with the name visitors
 * read. A category that does not exist here is simply left out; none is ever created or
 * renamed ("Movies" stays "Movies" in the database and reads "Video" on the page).
 */
final class ArchivalCategoryRepository {

	/** @var ArchivalCategory[]|null */
	private ?array $found = null;

	/**
	 * @return ArchivalCategory[] In the configured order.
	 */
	public function all(): array {
		if ( null === $this->found ) {
			$this->found = array();
			foreach ( Config::archival_categories() as $slug => $label ) {
				$term = get_term_by( 'slug', (string) $slug, 'category' );
				if ( $term instanceof \WP_Term ) {
					$this->found[] = new ArchivalCategory( (int) $term->term_id, (string) $term->slug, (string) $label );
				}
			}
		}
		return $this->found;
	}

	public function by_slug( string $slug ): ?ArchivalCategory {
		foreach ( $this->all() as $category ) {
			if ( $category->slug === $slug ) {
				return $category;
			}
		}
		return null;
	}

	/** @return string[] The configured slugs that have no category on this site. */
	public function missing(): array {
		$found = array_map( static fn( ArchivalCategory $category ): string => $category->slug, $this->all() );
		return array_values( array_diff( array_map( 'strval', array_keys( Config::archival_categories() ) ), $found ) );
	}
}
