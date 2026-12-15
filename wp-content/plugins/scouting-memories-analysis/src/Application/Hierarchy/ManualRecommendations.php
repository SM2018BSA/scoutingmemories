<?php
namespace ScoutingMemories\Analysis\Application\Hierarchy;

use ScoutingMemories\Analysis\Config;
use ScoutingMemories\Analysis\Domain\Contract\Answer;
use ScoutingMemories\Analysis\Domain\Hierarchy\Presentation;
use ScoutingMemories\Analysis\Domain\Recommendation\Decision;
use ScoutingMemories\Analysis\Infrastructure\WordPress\DecisionStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\HierarchyStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\ManualStore;
use ScoutingMemories\Analysis\Infrastructure\WordPress\RunRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The recommendations a historian writes by hand.
 *
 * One job: check what was typed, keep it, and work the tree out again so the new line is
 * there with its numbers at once. A line written by hand is examined like every other
 * line: the screen shows how many public memories it would list.
 */
final class ManualRecommendations {

	private const LISTS = array( 'collections', 'terms', 'phrases' );

	/** The taxonomies a condition may name. */
	private const KINDS = array( 'category', 'state', 'council', 'camp', 'lodge', 'sm_subject' );

	public function __construct(
		private RunRepository $runs,
		private ManualStore $manual,
		private HierarchyStore $store,
		private HierarchyBuilder $builder,
		private DecisionStore $decisions
	) {}

	/**
	 * @param array<string,mixed> $input title, parent_key, presentation, lists ("collections", "terms" or "phrases"),
	 *                                   conditions ([{taxonomy, slug, has}]), phrases (words, separated by commas), inherit (bool).
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,key?:string}
	 */
	public function add( array $input, int $user_id ): array {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return Answer::refusal( 'conflict', 'No scan has finished yet. Run a scan first, then add a recommendation.' );
		}
		$lines = $this->store->lines( (int) $run['id'] );
		$title = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) ( $input['title'] ?? '' ) ) ) );
		if ( '' === $title ) {
			return Answer::refusal( 'invalid', 'Type a title for the collection. The box "Title" was empty.' );
		}
		if ( mb_strlen( $title, 'UTF-8' ) > 120 ) {
			return Answer::refusal( 'invalid', sprintf( 'The title can be 120 characters at most. You typed %d.', mb_strlen( $title, 'UTF-8' ) ) );
		}
		foreach ( $lines as $line ) {
			if ( 0 === strcasecmp( (string) $line['title'], $title ) ) {
				return Answer::refusal( 'conflict', sprintf( 'There is a line named "%s" already. Choose another title.', (string) $line['title'] ) );
			}
		}
		$parent = (string) ( $input['parent_key'] ?? '' );
		if ( '' !== $parent && ( ! isset( $lines[ $parent ] ) || HierarchyBuilder::ACCOUNT === $parent ) ) {
			return Answer::refusal( 'invalid', 'Choose where it sits from the list "Where it sits".' );
		}
		$mode = (string) ( $input['presentation'] ?? '' );
		if ( ! Presentation::is_allowed( $mode, '' === $parent ) || Presentation::ALPHABETICAL === $mode ) {
			return Answer::refusal( 'invalid', 'Choose how it is shown from the list "How it is shown". A complete A to Z list cannot be chosen: those lists are in the General Index.' );
		}
		$lists = (string) ( $input['lists'] ?? '' );
		if ( ! in_array( $lists, self::LISTS, true ) ) {
			return Answer::refusal( 'invalid', 'Choose what it lists.' );
		}
		$source = array(
			'lists'   => $lists,
			'inherit' => ! empty( $input['inherit'] ) && '' !== $parent,
		);
		if ( 'terms' === $lists ) {
			$conditions = array();
			foreach ( (array) ( $input['conditions'] ?? array() ) as $condition ) {
				$taxonomy = (string) ( $condition['taxonomy'] ?? '' );
				$slug     = trim( (string) ( $condition['slug'] ?? '' ) );
				if ( '' === $taxonomy && '' === $slug ) {
					continue;
				}
				if ( ! in_array( $taxonomy, self::KINDS, true ) || '' === $slug ) {
					return Answer::refusal( 'invalid', 'Each condition needs a kind of term and a term (or "any").' );
				}
				$conditions[] = array(
					'taxonomy' => $taxonomy,
					'slug'     => $slug,
					'has'      => ! isset( $condition['has'] ) || (bool) $condition['has'],
				);
			}
			if ( ! $conditions ) {
				return Answer::refusal( 'invalid', 'Add at least one condition: the terms a memory must carry to be listed.' );
			}
			if ( count( $conditions ) > 3 ) {
				return Answer::refusal( 'invalid', sprintf( 'A collection can have three conditions at most. You gave %d.', count( $conditions ) ) );
			}
			$source['conditions'] = $conditions;
		}
		if ( 'phrases' === $lists ) {
			$phrases = array_values( array_filter( array_map( 'trim', explode( ',', (string) ( $input['phrases'] ?? '' ) ) ), 'strlen' ) );
			if ( ! $phrases ) {
				return Answer::refusal( 'invalid', 'Type the words that name the subject, separated by commas. The box was empty.' );
			}
			if ( count( $phrases ) > 20 ) {
				return Answer::refusal( 'invalid', sprintf( 'Twenty words or phrases at most. You typed %d.', count( $phrases ) ) );
			}
			$source['phrases'] = $phrases;
		}
		$key = $this->manual->add( $title, $parent, $mode, $source, $user_id );
		$this->builder->build( $run );
		return Answer::ok( array( 'key' => $key ) );
	}

	/**
	 * Removes a line a historian wrote. One that was sent on stays: its draft collection exists.
	 *
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>}
	 */
	public function remove( string $key ): array {
		$run     = $this->runs->latest_with_status( RunRepository::COMPLETED );
		$written = $this->manual->find( $key );
		if ( ! $run || ! $written ) {
			return Answer::refusal( 'not_found', 'There is no such line written by hand. Load the page again.' );
		}
		$line = $this->store->line( (int) $run['id'], $key );
		if ( $line && Decision::SENT === $line['status'] ) {
			return Answer::refusal( 'conflict', 'This line was sent on, so its draft collection exists. Remove the draft collection first, where it was sent.' );
		}
		$this->manual->delete( $key );
		$this->decisions->clear( HierarchyStore::TYPE, HierarchyStore::PREFIX . $key );
		$this->builder->build( $run );
		return Answer::ok( array( 'title' => $written['title'] ) );
	}

	/** Works the tree of the newest finished scan out again (after a setting changed). */
	public function rebuild(): bool {
		$run = $this->runs->latest_with_status( RunRepository::COMPLETED );
		if ( ! $run ) {
			return false;
		}
		$this->builder->build( $run );
		return true;
	}

	/** @return string[] The kinds of term a condition may name, with their labels. */
	public static function kinds(): array {
		return array_intersect_key( Config::taxonomy_labels(), array_flip( self::KINDS ) );
	}
}
