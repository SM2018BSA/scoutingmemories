<?php
namespace ScoutingMemories\Discovery\Infrastructure\ACF;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TaxonomyRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the picker of an "Only memories that have" row offers: a category, a subject, or a
 * council, camp, lodge or state by its readable name, and "Any …" of each kind.
 *
 * One job: the rows for the letters typed, and the words for a stored choice. A council,
 * camp, lodge or state is offered by the name in the index, never by the spelling of its tag.
 */
final class ConditionPicker {

	private const LIMIT = 30;

	public function __construct(
		private TaxonomyRepository $taxonomies,
		private EntityProvider $entities
	) {}

	/**
	 * @return array<int,array{text:string,children:array<int,array<string,mixed>>}>
	 */
	public function search( string $words, bool $with_any = true ): array {
		$groups = array();
		// Categories and subjects, each with "Any …" first.
		foreach ( $this->taxonomies->search( $words ) as $group ) {
			$groups[] = $group;
		}
		foreach ( $this->taxonomies->condition_taxonomies() as $name => $taxonomy ) {
			$any      = $this->any_label( $name, (string) $taxonomy->labels->name );
			$children = array();
			if ( $with_any && ( '' === $words || false !== stripos( $any, $words ) ) ) {
				$children[] = array(
					'id'   => $name . ':0',
					'text' => $any,
				);
			}
			if ( $this->is_entity( $name ) && '' !== $words ) {
				foreach ( $this->entities->all( $name ) as $entity ) {
					if ( count( $children ) > self::LIMIT ) {
						break;
					}
					$terms = $entity->terms();
					if ( $terms && false !== stripos( $entity->display_name, $words ) ) {
						$children[] = array(
							'id'   => $name . ':' . $terms[0],
							'text' => $entity->display_name,
						);
					}
				}
			}
			if ( $children ) {
				$groups[] = array(
					/* translators: %s: Categories, Subjects, Councils ... */
					'text'     => $this->is_entity( $name ) || ! $with_any ? ucfirst( $this->is_entity( $name ) ? Config::entity_types()[ $name ]['many'] : (string) $taxonomy->labels->name ) : sprintf( __( '%s: any', 'scouting-memories-discovery' ), (string) $taxonomy->labels->name ),
					'children' => $children,
				);
			}
		}
		return $groups;
	}

	/**
	 * The words shown for stored choices.
	 *
	 * @param string[] $choices
	 * @return array<string,string>
	 */
	public function labels( array $choices ): array {
		$labels = array();
		foreach ( $choices as $choice ) {
			$condition = $this->taxonomies->condition_of( $choice );
			if ( ! $condition ) {
				continue;
			}
			$name     = $condition['taxonomy'];
			$taxonomy = $this->taxonomies->condition_taxonomies()[ $name ];
			if ( 0 === $condition['term_id'] ) {
				$labels[ $choice ] = $this->any_label( $name, (string) $taxonomy->labels->name );
				continue;
			}
			if ( $this->is_entity( $name ) ) {
				$entity = $this->entities->by_term( $name, $condition['term_id'] );
				if ( $entity ) {
					$labels[ $choice ] = $entity->display_name;
					continue;
				}
			}
			$labels += $this->taxonomies->labels( array( $choice ) );
			if ( ! isset( $labels[ $choice ] ) ) {
				$term              = get_term( $condition['term_id'], $name );
				$labels[ $choice ] = $term instanceof \WP_Term ? $term->name : $choice;
			}
		}
		return $labels;
	}

	/**
	 * The names of the councils, camps, lodges and states among stored choices, as the index
	 * writes them ("Kamargo Lodge (#294)"). Other choices are left to their own labels.
	 *
	 * @param string[] $choices
	 * @return array<string,string>
	 */
	public function name_labels( array $choices ): array {
		$labels = array();
		foreach ( $choices as $choice ) {
			$condition = $this->taxonomies->condition_of( $choice );
			if ( $condition && $condition['term_id'] > 0 && $this->is_entity( $condition['taxonomy'] ) ) {
				$entity = $this->entities->by_term( $condition['taxonomy'], $condition['term_id'] );
				if ( $entity ) {
					$labels[ $choice ] = $entity->display_name;
				}
			}
		}
		return $labels;
	}

	private function is_entity( string $taxonomy ): bool {
		return isset( Config::entity_types()[ $taxonomy ] ) && $this->entities->supports( $taxonomy );
	}

	private function any_label( string $name, string $many ): string {
		$many = $this->is_entity( $name ) ? Config::entity_types()[ $name ]['one'] : mb_strtolower( $many );
		/* translators: %s: council, camp, categories, subjects ... */
		return sprintf( __( 'Any %s', 'scouting-memories-discovery' ), $many );
	}
}
