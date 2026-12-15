<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\CountStore;
use ScoutingMemories\Discovery\Domain\Collection\PendingChanges;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Forgets remembered counts when what they were counted from changes (shared contract,
 * section 12).
 *
 * One job: listen, note what changed, and forget the counts of the collections that use it:
 *
 *   the Taxonomy plugin filed or un-filed a batch ...... the collections that use those subjects
 *   a memory's terms changed ........................... the collections that use those terms
 *   a memory was published, unpublished or deleted,
 *     given or freed of a password or a role limit ..... every collection
 *   a collection was saved, moved or deleted ........... that collection and the ones under it
 *
 * Then it tells the rest of the site once, with the action sm_discovery_counts_invalidated.
 * It only listens and forgets this plugin's own remembered numbers. It never changes a
 * memory, a term or a link, and it rebuilds nothing: a forgotten count is worked out again
 * the next time a page shows it.
 */
final class CountInvalidation implements PendingChanges {

	/** The Members plugin's "only these roles may read this" mark on a post. */
	private const MEMBERS_RESTRICTION_KEY = '_members_access_role';

	/** @var array<string,array<int,int>> Changed terms noted so far: taxonomy => term ids. */
	private array $terms = array();

	/** @var array<int,int> Collections saved, moved or deleted. */
	private array $collections = array();

	private bool $everything = false;

	/** @var array<string,string> Term slugs to pass on with the action. */
	private array $slugs = array();

	private bool $settling = false;

	public function __construct(
		private CountStore $store,
		private CollectionRepository $repository
	) {}

	public function register(): void {
		add_action( 'sm_taxonomy_assignments_changed', array( $this, 'on_assignments_changed' ), 10, 4 );
		add_action( 'set_object_terms', array( $this, 'on_terms_set' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( $this, 'on_terms_removed' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'on_status_change' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'on_post_updated' ), 10, 3 );
		add_action( 'deleted_post', array( $this, 'on_post_deleted' ), 10, 2 );
		add_action( 'save_post_' . CollectionPostType::NAME, array( $this, 'on_collection_saved' ) );
		add_action( 'added_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'on_meta_change' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'settle' ), 5 );
	}

	/**
	 * The Taxonomy plugin filed or un-filed a batch (once per batch).
	 *
	 * @param mixed $post_ids   int[] The memories touched.
	 * @param mixed $term_slugs string[] The subjects touched.
	 * @param mixed $batch_id   string.
	 * @param mixed $reason     'applied' or 'rolled_back'.
	 */
	public function on_assignments_changed( $post_ids = array(), $term_slugs = array(), $batch_id = '', $reason = '' ): void {
		$taxonomy = Config::subject_taxonomy();
		foreach ( (array) $term_slugs as $slug ) {
			$term = is_string( $slug ) && taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			if ( $term instanceof \WP_Term ) {
				$this->note_term( $term );
			} elseif ( is_string( $slug ) && '' !== $slug ) {
				// A subject that is no longer there: nothing can be matched to it, so be safe.
				$this->slugs[ $slug ] = $slug;
				$this->everything     = true;
			}
		}
		// A batch is the end of a piece of work: act now, not at the end of a long run.
		$this->settle();
	}

	/**
	 * A memory's terms in one taxonomy were set.
	 *
	 * @param int    $object_id
	 * @param mixed  $terms
	 * @param mixed  $tt_ids     The term-taxonomy ids now.
	 * @param string $taxonomy
	 * @param bool   $append
	 * @param mixed  $old_tt_ids The term-taxonomy ids before.
	 */
	public function on_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append = false, $old_tt_ids = array() ): void {
		if ( 'post' !== get_post_type( (int) $object_id ) ) {
			return;
		}
		$now     = array_map( 'intval', (array) $tt_ids );
		$before  = array_map( 'intval', (array) $old_tt_ids );
		$changed = array_merge( array_diff( $now, $before ), $append ? array() : array_diff( $before, $now ) );
		$this->note_tt_ids( $changed, (string) $taxonomy );
	}

	/**
	 * Terms were taken off a memory.
	 *
	 * @param int    $object_id
	 * @param mixed  $tt_ids
	 * @param string $taxonomy
	 */
	public function on_terms_removed( $object_id, $tt_ids, $taxonomy = '' ): void {
		if ( 'post' === get_post_type( (int) $object_id ) ) {
			$this->note_tt_ids( array_map( 'intval', (array) $tt_ids ), (string) $taxonomy );
		}
	}

	/**
	 * @param string   $new_status
	 * @param string   $old_status
	 * @param \WP_Post $post
	 */
	public function on_status_change( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post || $new_status === $old_status ) {
			return;
		}
		if ( 'post' === $post->post_type && ( 'publish' === $new_status || 'publish' === $old_status ) ) {
			$this->note_memory( $post );
		}
	}

	/**
	 * A published memory was given, or freed of, a password.
	 *
	 * @param int      $post_id
	 * @param \WP_Post $after
	 * @param \WP_Post $before
	 */
	public function on_post_updated( $post_id, $after, $before ): void {
		if ( $after instanceof \WP_Post && $before instanceof \WP_Post && 'post' === $after->post_type && 'publish' === $after->post_status && $after->post_password !== $before->post_password ) {
			$this->note_memory( $after );
		}
	}

	/**
	 * @param int           $post_id
	 * @param \WP_Post|null $post
	 */
	public function on_post_deleted( $post_id, $post = null ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}
		if ( 'post' === $post->post_type && 'publish' === $post->post_status ) {
			$this->everything = true;
		} elseif ( CollectionPostType::NAME === $post->post_type ) {
			$this->collections[ $post->ID ] = $post->ID;
		}
	}

	/** @param int $post_id */
	public function on_collection_saved( $post_id ): void {
		$this->collections[ (int) $post_id ] = (int) $post_id;
	}

	/** The collection tree was saved: where a collection sits decides what it inherits. */
	public function on_tree_saved(): void {
		$this->everything = true;
		$this->settle();
	}

	/**
	 * A memory was given, or freed of, a role limit.
	 *
	 * @param mixed  $meta_id
	 * @param int    $post_id
	 * @param string $meta_key
	 */
	public function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( self::MEMBERS_RESTRICTION_KEY === $meta_key && 'post' === get_post_type( (int) $post_id ) ) {
			$this->everything = true;
		}
	}

	/** Acts on everything noted so far: forgets the counts, then tells the site once. */
	public function settle(): void {
		if ( $this->settling || ( ! $this->everything && ! $this->terms && ! $this->collections ) ) {
			return;
		}
		$this->settling = true;

		foreach ( $this->affected() as $collection_id ) {
			$this->store->forget( $collection_id );
		}
		$slugs = array_values( $this->slugs );

		$this->terms       = array();
		$this->collections = array();
		$this->slugs       = array();
		$this->everything  = false;
		$this->settling    = false;

		/**
		 * Remembered counts were forgotten (shared contract, section 7).
		 *
		 * @param string[] $slugs The slugs of the terms whose counts changed. Empty when the
		 *                        change was not about particular terms.
		 */
		do_action( 'sm_discovery_counts_invalidated', $slugs );
	}

	/** A memory came into or went out of public view: every term it carries is touched. */
	private function note_memory( \WP_Post $post ): void {
		$this->everything = true;
		$taxonomies       = get_object_taxonomies( 'post' );
		$terms            = $taxonomies ? wp_get_object_terms( $post->ID, $taxonomies ) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$this->slugs[ (string) $term->slug ] = (string) $term->slug;
		}
	}

	/**
	 * @param int[] $tt_ids
	 */
	private function note_tt_ids( array $tt_ids, string $taxonomy ): void {
		foreach ( array_unique( $tt_ids ) as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', $tt_id, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$this->note_term( $term );
			}
		}
	}

	/** A term and every term above it: a memory under a year is also under "National Jamborees". */
	private function note_term( \WP_Term $term ): void {
		$this->slugs[ (string) $term->slug ]                  = (string) $term->slug;
		$this->terms[ $term->taxonomy ][ (int) $term->term_id ] = (int) $term->term_id;
		foreach ( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) as $ancestor_id ) {
			$this->terms[ $term->taxonomy ][ (int) $ancestor_id ] = (int) $ancestor_id;
		}
	}

	/**
	 * The collections whose remembered counts depend on what was noted.
	 *
	 * @return int[]
	 */
	private function affected(): array {
		$posts = $this->repository->all( array_merge( CollectionRepository::LIVE_STATUSES, array( 'trash' ) ) );
		if ( $this->everything ) {
			return array_merge( array_map( static fn( \WP_Post $post ): int => (int) $post->ID, $posts ), array_values( $this->collections ) );
		}

		$parents = array();
		$touched = $this->collections;
		foreach ( $posts as $post ) {
			$parents[ $post->ID ] = (int) $post->post_parent;
			$definition           = $this->repository->from_post( $post );
			if ( $definition && $this->uses( $definition ) ) {
				$touched[ $post->ID ] = (int) $post->ID;
			}
		}

		// A collection may keep to the terms of the ones above it, so everything under a
		// touched collection is touched as well. And a collection's own number is the
		// memories of everything under it, so everything above a touched one is touched too.
		$affected = $touched;
		foreach ( array_keys( $touched ) as $id ) {
			$above = $parents[ $id ] ?? (int) wp_get_post_parent_id( $id );
			for ( $depth = 0; $above > 0 && $depth < CollectionRepository::MAX_DEPTH; $depth++ ) {
				$affected[ $above ] = (int) $above;
				$above              = $parents[ $above ] ?? 0;
			}
		}
		foreach ( array_keys( $parents ) as $id ) {
			$above = $parents[ $id ];
			for ( $depth = 0; $above > 0 && $depth < CollectionRepository::MAX_DEPTH; $depth++ ) {
				if ( isset( $touched[ $above ] ) ) {
					$affected[ $id ] = (int) $id;
					break;
				}
				$above = $parents[ $above ] ?? 0;
			}
		}
		return array_values( $affected );
	}

	/** Whether a collection's counts depend on any of the changed terms. */
	private function uses( CollectionDefinition $collection ): bool {
		foreach ( $this->terms as $taxonomy => $term_ids ) {
			// Every page that shows the six category cards counts by category.
			if ( 'category' === $taxonomy ) {
				return true;
			}
			if ( CollectionType::TAXONOMY === $collection->type && array_intersect( $collection->terms[ $taxonomy ] ?? array(), $term_ids ) ) {
				return true;
			}
			// "Only memories that have": a row about this taxonomy, whatever its term.
			foreach ( $collection->conditions as $condition ) {
				if ( $condition['taxonomy'] === $taxonomy ) {
					return true;
				}
			}
			if ( $collection->is_term_directory() && $collection->parent_taxonomy === $taxonomy && ( 0 === $collection->parent_term_id || isset( $term_ids[ $collection->parent_term_id ] ) ) ) {
				return true;
			}
			if ( $collection->is_entity_directory() && $collection->entity_type === $taxonomy ) {
				return true;
			}
		}
		return false;
	}
}
