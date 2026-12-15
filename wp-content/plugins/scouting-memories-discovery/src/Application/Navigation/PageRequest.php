<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the visitor asked for, cleaned.
 *
 * One job: hold the parts of the address (the collection, a state, a lodge/camp/council, a
 * term, a category, the page number) and the choices made on a list (the words typed into
 * its search box, a letter, "show the ones with nothing saved too"). Cleaned here means safe
 * to compare and print; whether each part names something real is decided later.
 */
final class PageRequest {

	public readonly string $entity_type;
	public readonly int $entity_id;
	public readonly string $category_slug;
	public readonly int $page;
	public readonly string $search;
	public readonly string $letter;
	public readonly string $term_slug;
	public readonly string $state_slug;
	public readonly string $group_slug;

	/**
	 * @param bool $with_empty The visitor asked a list to also show the ones with no memories.
	 */
	public function __construct(
		public readonly \WP_Post $collection,
		string $entity_type = '',
		int $entity_id = 0,
		string $category_slug = '',
		int $page = 1,
		string $search = '',
		string $letter = '',
		public readonly bool $with_empty = false,
		string $term_slug = '',
		string $state_slug = '',
		string $group_slug = ''
	) {
		$this->group_slug    = sanitize_title( $group_slug );
		$this->term_slug     = sanitize_title( $term_slug );
		$this->state_slug    = sanitize_title( $state_slug );
		$this->entity_type   = sanitize_key( $entity_type );
		$this->entity_id     = max( 0, $entity_id );
		$this->category_slug = sanitize_title( $category_slug );
		$this->page          = max( 1, $page );
		$this->search        = mb_substr( trim( sanitize_text_field( $search ) ), 0, 60 );
		$letter              = strtoupper( trim( $letter ) );
		$this->letter        = ( 1 === strlen( $letter ) && ( '#' === $letter || ( $letter >= 'A' && $letter <= 'Z' ) ) ) ? $letter : '';
	}

	public function asks_for_entity(): bool {
		return $this->entity_id > 0 || '' !== $this->entity_type;
	}

	public function asks_for_state(): bool {
		return '' !== $this->state_slug;
	}

	/** True when the address names a group of names: a state, a decade, "active". */
	public function asks_for_group(): bool {
		return '' !== $this->state_slug || '' !== $this->group_slug;
	}

	public function asks_for_term(): bool {
		return '' !== $this->term_slug;
	}
}
