<?php
namespace ScoutingMemories\Discovery\Application\Api;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Infrastructure\ACF\CollectionFieldRules;
use ScoutingMemories\Discovery\Domain\Collection\TreePlan;
use ScoutingMemories\Discovery\Domain\Text\PlainText;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes a draft collection from a collection recommendation (shared contract, 5.6 and 6.2).
 *
 * One job: check the recommendation, then make ONE collection, always as a draft. It can
 * never publish: the status is written here as the word "draft" and nothing in the
 * recommendation can change it. A person publishes it by hand, after looking at it.
 *
 * The title and the card text are stored as plain text, exactly the characters a visitor
 * will read: no HTML tag and no HTML entity (a quotation mark is stored as a quotation mark,
 * never as &quot;). They are escaped only where they are printed.
 *
 * It writes a collection and that collection's own settings. It never creates a term, files
 * a memory or changes another collection. Every answer is the plain array of section 5.7;
 * nothing is thrown.
 */
final class DraftCollectionCreator {

	public const SCHEMA = 'sm-hds/collection-recommendation/1';

	private const PLACEMENTS = array( 'primary', 'secondary', 'nested', 'grouping', 'index_entry', 'filter', 'related', 'future', 'duplicate_candidate' );

	public function __construct(
		private CollectionRepository $collections,
		private SourceReader $sources,
		private CollectionFieldRules $rules
	) {}

	/**
	 * @param mixed $recommendation A collection recommendation (5.6).
	 * @return array{ok:bool,errors:array<int,array{code:string,message:string}>,collection_id:int,edit_url:string,skipped_terms:array<int,array{taxonomy:string,slug:string}>}
	 */
	public function create( $recommendation ): array {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return $this->refuse( 'not_allowed', __( 'You may not make discovery collections.', 'scouting-memories-discovery' ) );
		}
		if ( ! is_array( $recommendation ) ) {
			return $this->refuse( 'invalid', __( 'The recommendation is not a list of values.', 'scouting-memories-discovery' ) );
		}

		$schema = is_string( $recommendation['schema'] ?? null ) ? $recommendation['schema'] : '';
		if ( ! preg_match( '#^sm-hds/collection-recommendation/(\d+)$#', $schema, $version ) ) {
			return $this->refuse( 'invalid', __( 'This is not a collection recommendation (its "schema" is missing or wrong).', 'scouting-memories-discovery' ) );
		}
		if ( self::SCHEMA !== $schema ) {
			/* translators: %s: a version number. */
			return $this->refuse( 'version_mismatch', sprintf( __( 'This collection recommendation is version %s. Scouting Memories Discovery reads version 1.', 'scouting-memories-discovery' ), $version[1] ) );
		}

		$title = PlainText::line( $recommendation['title'] ?? '' );
		if ( '' === $title ) {
			return $this->refuse( 'invalid', __( 'The recommendation has no title.', 'scouting-memories-discovery' ) );
		}

		$type = is_string( $recommendation['collection_type'] ?? null ) ? $recommendation['collection_type'] : '';
		if ( ! CollectionType::is_valid( $type ) ) {
			return $this->refuse( 'invalid', __( 'The recommendation does not say which kind of collection to make.', 'scouting-memories-discovery' ) );
		}

		$placement = is_string( $recommendation['placement'] ?? null ) ? $recommendation['placement'] : '';
		if ( '' !== $placement && ! in_array( $placement, self::PLACEMENTS, true ) ) {
			return $this->refuse( 'invalid', __( 'The recommendation names a placement that does not exist.', 'scouting-memories-discovery' ) );
		}

		$source = $this->sources->read( $recommendation['source'] ?? array() );
		if ( CollectionType::ENTITY_DIRECTORY === $type && '' === $source['entity_type'] ) {
			return $this->refuse( 'invalid', __( 'A list of lodges, camps or councils must say which of the three it lists.', 'scouting-memories-discovery' ) );
		}

		$parent_id = max( 0, (int) ( is_scalar( $recommendation['parent_collection_id'] ?? 0 ) ? $recommendation['parent_collection_id'] : 0 ) );
		if ( $parent_id > 0 ) {
			$parent = get_post( $parent_id );
			if ( ! $parent instanceof \WP_Post || CollectionPostType::NAME !== $parent->post_type || 'trash' === $parent->post_status ) {
				return $this->refuse( 'not_found', __( 'The collection this one should sit under does not exist.', 'scouting-memories-discovery' ) );
			}
		}

		// Contract 1.3.0: how the page is shown, and how its names are grouped. A way the site
		// cannot show is refused before anything is made, in the same words as the edit screen.
		$given        = is_array( $recommendation['source'] ?? null ) ? $recommendation['source'] : array();
		$names        = '' !== $source['entity_type'] ? $source['entity_type'] : ( CollectionType::TERM_DIRECTORY === $type ? CollectionDefinition::SOURCE_SUBJECT : '' );
		$group_by     = is_string( $given['group_by'] ?? null ) ? $given['group_by'] : '';
		$group_order  = is_string( $given['group_order'] ?? null ) ? $given['group_order'] : CollectionDefinition::GROUPS_BY_NAME;
		$presentation = is_string( $recommendation['presentation'] ?? null ) ? $recommendation['presentation'] : '';
		$named        = '' !== $presentation;
		// Subjects are grouped by the subject they sit under: these two words say only that.
		if ( CollectionDefinition::SOURCE_SUBJECT === $names && in_array( $group_by, array( 'subject', CollectionDefinition::GROUP_SERIES ), true ) ) {
			$group_by = '';
		}
		if ( ! $named ) {
			// Left out: the mode of the kind (5.8). A list of names with no way of grouping
			// named opens in groups where it may not be an A to Z list.
			$presentation = Presentation::of_type( $type, '' !== $group_by || $parent_id < 1 || 'primary' === $placement );
		}
		if ( $named && Presentation::ALPHABETICAL_DIRECTORY === $presentation && 'primary' === $placement ) {
			return $this->refuse( 'invalid', __( 'A primary card cannot be an A to Z list. The complete A to Z lists are in the General Index.', 'scouting-memories-discovery' ) );
		}
		if ( ! in_array( $group_order, CollectionDefinition::group_orders(), true ) ) {
			return $this->refuse( 'invalid', __( 'The recommendation names an order of groups that does not exist.', 'scouting-memories-discovery' ) );
		}
		if ( Presentation::GROUPED_DIRECTORY === $presentation && '' === $group_by && CollectionDefinition::SOURCE_SUBJECT !== $names ) {
			$offered  = array_keys( $this->rules->group_methods( $names ) );
			$group_by = $offered ? (string) $offered[0] : '';
		}
		$problem = $this->rules->presentation_problem( $presentation, $parent_id, $names );
		if ( '' === $problem && Presentation::GROUPED_DIRECTORY === $presentation ) {
			$problem = $this->rules->group_by_problem( $group_by, $names );
		} elseif ( '' === $problem && '' !== $group_by ) {
			$problem = __( 'A way of grouping names goes only with "Names in groups".', 'scouting-memories-discovery' );
		}
		if ( '' !== $problem ) {
			return $this->refuse( 'invalid', $problem );
		}
		$conditions = $this->sources->conditions( $given );
		$type       = Presentation::type_for( $presentation, $names, CollectionType::CURATED === $type );

		$twin = $this->same_title_under( $title, $parent_id );
		if ( $twin ) {
			$answer                  = $this->refuse( 'conflict', __( 'A collection with this title already sits in the same place. Nothing was made.', 'scouting-memories-discovery' ) );
			$answer['collection_id'] = $twin;
			$answer['edit_url']      = (string) get_edit_post_link( $twin, 'raw' );
			return $answer;
		}

		$description = PlainText::lines( $recommendation['description'] ?? '' );

		$id = wp_insert_post(
			array(
				'post_type'    => CollectionPostType::NAME,
				// Always a draft. Nothing a caller passes can change this line.
				'post_status'  => 'draft',
				// WordPress takes these two with a backslash before each quotation mark, and takes
				// the backslashes out again itself.
				'post_title'   => wp_slash( $title ),
				'post_excerpt' => wp_slash( $description ),
				'post_parent'  => $parent_id,
				// Last in its place: a new draft never pushes ahead of the cards already arranged.
				'menu_order'   => $this->after_last_under( $parent_id ),
			),
			true
		);
		if ( ! $id || is_wp_error( $id ) ) {
			return $this->refuse( 'busy', __( 'The collection could not be saved just now. Nothing was made. Please try again.', 'scouting-memories-discovery' ) );
		}
		$id = (int) $id;

		// So that the edit screen can ask the person to read the card before publishing it.
		update_post_meta( $id, CollectionMeta::FROM_RECOMMENDATION, '1' );

		// Each value passes through the cleaner registered for its key (CollectionMeta).
		update_post_meta( $id, CollectionMeta::TYPE, $type );
		update_post_meta( $id, CollectionMeta::SHOW_CATEGORIES, empty( $recommendation['show_categories'] ) && array_key_exists( 'show_categories', $recommendation ) ? '0' : '1' );
		update_post_meta( $id, CollectionMeta::MATCH_MODE, $source['all'] ? CollectionDefinition::MATCH_ALL : CollectionDefinition::MATCH_ANY );

		update_post_meta( $id, CollectionMeta::PRESENTATION, $presentation );
		update_post_meta( $id, CollectionMeta::SOURCE, $names );
		update_post_meta( $id, CollectionMeta::GROUP_BY, $group_by );
		update_post_meta( $id, CollectionMeta::GROUP_ORDER, $group_order );
		update_post_meta( $id, CollectionMeta::INHERIT_PARENT, array_key_exists( 'inherit_parent_source', $recommendation ) && empty( $recommendation['inherit_parent_source'] ) ? '0' : '1' );
		update_post_meta( $id, CollectionMeta::WHEN_EMPTY, 'show' === ( $recommendation['when_empty'] ?? '' ) ? 'show' : 'hide' );
		update_post_meta( $id, CollectionMeta::FEATURED, empty( $recommendation['featured'] ) ? '0' : '1' );
		update_post_meta( $id, CollectionMeta::DIRECTORY_LINK, empty( $recommendation['directory_link'] ) ? '0' : '1' );
		update_post_meta( $id, CollectionMeta::SEARCH_BOX, empty( $recommendation['search_box'] ) ? '0' : '1' );
		foreach ( $conditions['rows'] as $index => $condition ) {
			update_post_meta( $id, CollectionMeta::CONDITION . ( $index + 1 ), $condition['taxonomy'] . ':' . $condition['term_id'] );
			update_post_meta( $id, CollectionMeta::CONDITION . ( $index + 1 ) . CollectionMeta::CONDITION_HAS, $condition['has'] ? '1' : '0' );
		}

		if ( CollectionType::ENTITY_DIRECTORY === $type ) {
			update_post_meta( $id, CollectionMeta::ENTITY_TYPE, $source['entity_type'] );
		}
		if ( CollectionType::TAXONOMY === $type ) {
			$choices = array();
			foreach ( $source['terms'] as $taxonomy => $term_ids ) {
				foreach ( $term_ids as $term_id ) {
					$choices[] = $taxonomy . ':' . $term_id;
				}
			}
			update_post_meta( $id, CollectionMeta::SOURCE_TERMS, $choices );
		}
		if ( CollectionType::TERM_DIRECTORY === $type ) {
			update_post_meta( $id, CollectionMeta::PARENT_TERM, $this->parent_choice( $source ) );
			// A recommendation has no word for this setting, so it is written here, plainly:
			// a subject with no public memory yet is left out of the list. The dictionary may
			// hold more subjects than the archive has memories for (every Jamboree year, say),
			// and a card that leads to an empty page helps no visitor. The person who looks
			// at the draft can switch it off on the edit screen.
			update_post_meta( $id, CollectionMeta::HIDE_EMPTY_TERMS, '1' );
		}
		if ( in_array( $placement, array( CollectionDefinition::HOME_PRIMARY, CollectionDefinition::HOME_SECONDARY ), true ) ) {
			update_post_meta( $id, CollectionMeta::HOME_GROUP, $placement );
		}

		return array(
			'ok'            => true,
			'errors'        => array(),
			'collection_id' => $id,
			'edit_url'      => (string) get_edit_post_link( $id, 'raw' ),
			'skipped_terms' => array_merge( $source['skipped'], $conditions['skipped'] ),
		);
	}

	/**
	 * The term a list of terms sits under: the first term named, or a taxonomy's top level.
	 * From contract 1.2.0 a card for a subject that has subjects under it (the Jamboree
	 * years) arrives this way, with that one subject as the only term. A subject that does
	 * not exist leaves the draft with no place, and is reported in skipped_terms.
	 *
	 * @param array{terms:array<string,int[]>,whole:string[]} $source
	 */
	private function parent_choice( array $source ): string {
		foreach ( $source['terms'] as $taxonomy => $term_ids ) {
			if ( $term_ids ) {
				return $taxonomy . ':' . (int) $term_ids[0];
			}
		}
		return $source['whole'] ? $source['whole'][0] . ':0' : '';
	}

	/** The position number that puts a new collection after every collection already in that place. */
	private function after_last_under( int $parent_id ): int {
		$last = 0;
		foreach ( $this->collections->children( $parent_id ) as $sibling ) {
			$last = max( $last, (int) $sibling->menu_order );
		}
		return $last + TreePlan::STEP;
	}

	/** The number of a collection (not in the Trash) with the same title in the same place; 0 for none. */
	private function same_title_under( string $title, int $parent_id ): int {
		foreach ( $this->collections->children( $parent_id ) as $sibling ) {
			if ( 0 === strcasecmp( trim( (string) $sibling->post_title ), $title ) ) {
				return (int) $sibling->ID;
			}
		}
		return 0;
	}

	/** @return array{ok:bool,errors:array<int,array{code:string,message:string}>,collection_id:int,edit_url:string,skipped_terms:array<int,array{taxonomy:string,slug:string}>} */
	private function refuse( string $code, string $message ): array {
		return array(
			'ok'            => false,
			'errors'        => array(
				array(
					'code'    => $code,
					'message' => $message,
				),
			),
			'collection_id' => 0,
			'edit_url'      => '',
			'skipped_terms' => array(),
		);
	}
}
