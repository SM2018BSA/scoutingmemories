<?php
namespace ScoutingMemories\Discovery\Application\Collection;

use ScoutingMemories\Discovery\Domain\Collection\TreePlan;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionTreeStore;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CountInvalidation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Saves a new arrangement of the collection tree.
 *
 * One job: have the arrangement checked (TreePlan), and only when it is sound write the new
 * places and forget the remembered counts (where a collection sits decides which categories
 * it keeps to). An arrangement that is not sound changes nothing at all.
 */
final class TreeArranger {

	public function __construct(
		private CollectionTreeStore $store,
		private CountInvalidation $counts
	) {}

	/**
	 * @param mixed $proposed A list, in order, of { id, parent }.
	 * @return TreePlan The checked plan; when it is sound it has been written.
	 */
	public function save( $proposed ): TreePlan {
		$current = array();
		$nodes   = $this->store->nodes();
		foreach ( $nodes as $id => $node ) {
			// A collection whose parent is gone (in the Trash) is shown, and saved, at the top.
			$current[ $id ] = array(
				'parent' => $node['parent'],
				'order'  => $node['order'],
				'slug'   => $node['slug'],
			);
		}

		$plan = TreePlan::check( $current, $proposed, CollectionRepository::MAX_DEPTH );
		if ( $plan->is_ok() && $plan->changes ) {
			$this->store->apply( $plan->changes );
			$this->counts->on_tree_saved();
		}
		return $plan;
	}
}
