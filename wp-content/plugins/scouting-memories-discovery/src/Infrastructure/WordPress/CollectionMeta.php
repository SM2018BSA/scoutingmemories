<?php
namespace ScoutingMemories\Discovery\Infrastructure\WordPress;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A collection's settings as WordPress post meta.
 *
 * One job: name each setting's meta key, register it with WordPress (so every value is
 * cleaned before it is saved, whoever saves it), and read a collection's settings back.
 * The keys are also the Advanced Custom Fields field names, so ACF writes straight to them;
 * reading never needs ACF, so the pages keep working when ACF is switched off. None of the
 * keys is shown through the REST API.
 */
final class CollectionMeta {

	public const TYPE            = 'smd_collection_type';
	public const ENTITY_TYPE     = 'smd_entity_type';
	public const SOURCE_TERMS    = 'smd_source_terms';
	public const MATCH_MODE      = 'smd_match_mode';
	public const CURATED_POSTS   = 'smd_curated_posts';
	public const INHERIT_PARENT  = 'smd_inherit_parent';
	public const SHOW_CATEGORIES = 'smd_show_categories';
	public const SHOW_COUNT      = 'smd_show_count';
	public const PER_PAGE        = 'smd_posts_per_page';
	public const ORDER           = 'smd_listing_order';
	public const SUBTITLE        = 'smd_card_subtitle';
	public const BUTTON_LABEL    = 'smd_card_button_label';

	/** A list of terms: "taxonomy:term id" of the term the list sits under ("taxonomy:0" = the top level). */
	public const PARENT_TERM = 'smd_parent_term';

	/** A list of terms: leave out the ones with no memories. */
	public const HIDE_EMPTY_TERMS = 'smd_hide_empty_terms';

	/** A list of lodges, camps or councils: the page opens by state (one card for each state). */
	public const LIST_BY_STATE = 'smd_list_by_state';

	/** A list of lodges, camps or councils: leave out the ones with no memories. */
	public const HIDE_WITHOUT_MEMORIES = 'smd_hide_without_memories';

	/** How the collection's page is shown: one of the seven modes (Presentation). */
	public const PRESENTATION = 'smd_presentation';

	/** Where the names come from: council, camp, lodge, state or subject. */
	public const SOURCE = 'smd_source';

	/** How the names are grouped, the order of the groups, and the order written by hand (one group to a line). */
	public const GROUP_BY     = 'smd_group_by';
	public const GROUP_ORDER  = 'smd_group_order';
	public const GROUP_MANUAL = 'smd_group_manual';

	/** "When it has no memories": hide or show. */
	public const WHEN_EMPTY = 'smd_when_empty';

	/** "Only memories that have", three rows: smd_condition_1 … _3 ("taxonomy:term id", 0 = any), each with …_has (1 = has, 0 = has not). */
	public const CONDITION     = 'smd_condition_';
	public const CONDITION_HAS = '_has';

	public const FEATURED       = 'smd_featured';
	public const DIRECTORY_LINK = 'smd_directory_link';
	public const SEARCH_BOX     = 'smd_search_box';

	/** Which group of cards the collection belongs to: primary, secondary or none. */
	public const HOME_GROUP = 'smd_home_group';

	/** The mark on a collection made by the starter button of earlier versions. The button is gone; the mark is only read. */
	public const STARTER_KEY = '_smd_starter_key';

	/** Marks a collection made as a draft from a recommendation (DraftCollectionCreator). */
	public const FROM_RECOMMENDATION = '_smd_from_recommendation';

	private TaxonomyRepository $taxonomies;

	private ?EntityProvider $entities;

	public function __construct( TaxonomyRepository $taxonomies, ?EntityProvider $entities = null ) {
		$this->taxonomies = $taxonomies;
		$this->entities   = $entities;
	}

	public function register(): void {
		$text = static fn( $value ): string => sanitize_text_field( (string) ( is_scalar( $value ) ? $value : '' ) );
		$flag = static fn( $value ): string => in_array( $value, array( true, 1, '1' ), true ) ? '1' : '0';

		$this->add( self::TYPE, 'string', static fn( $value ): string => CollectionType::is_valid( (string) $value ) ? (string) $value : CollectionType::NAVIGATION );
		$this->add( self::ENTITY_TYPE, 'string', static fn( $value ): string => in_array( (string) $value, Config::entity_type_names(), true ) ? (string) $value : '' );
		$this->add( self::SOURCE_TERMS, 'array', array( $this->taxonomies, 'clean_choices' ) );
		$this->add( self::MATCH_MODE, 'string', static fn( $value ): string => CollectionDefinition::MATCH_ALL === $value ? CollectionDefinition::MATCH_ALL : CollectionDefinition::MATCH_ANY );
		$this->add( self::CURATED_POSTS, 'array', array( $this, 'clean_post_ids' ) );
		$this->add( self::INHERIT_PARENT, 'string', $flag );
		$this->add( self::SHOW_CATEGORIES, 'string', $flag );
		$this->add( self::SHOW_COUNT, 'string', $flag );
		$this->add( self::PER_PAGE, 'integer', static fn( $value ): int => min( CollectionDefinition::PER_PAGE_MAX, max( CollectionDefinition::PER_PAGE_MIN, (int) $value ) ) );
		$this->add( self::ORDER, 'string', $text );
		$this->add( self::SUBTITLE, 'string', $text );
		$this->add( self::BUTTON_LABEL, 'string', $text );
		$this->add( self::PARENT_TERM, 'string', array( $this->taxonomies, 'clean_parent' ) );
		$this->add( self::HIDE_EMPTY_TERMS, 'string', $flag );
		$this->add( self::LIST_BY_STATE, 'string', $flag );
		$this->add( self::HIDE_WITHOUT_MEMORIES, 'string', $flag );
		$this->add( self::PRESENTATION, 'string', static fn( $value ): string => Presentation::is_valid( (string) $value ) ? (string) $value : '' );
		$this->add( self::SOURCE, 'string', static fn( $value ): string => ( CollectionDefinition::SOURCE_SUBJECT === $value || in_array( (string) $value, Config::entity_type_names(), true ) ) ? (string) $value : '' );
		$this->add( self::GROUP_BY, 'string', static fn( $value ): string => in_array( (string) $value, CollectionDefinition::group_methods(), true ) ? (string) $value : '' );
		$this->add( self::GROUP_ORDER, 'string', static fn( $value ): string => in_array( (string) $value, CollectionDefinition::group_orders(), true ) ? (string) $value : CollectionDefinition::GROUPS_BY_NAME );
		$this->add( self::GROUP_MANUAL, 'string', static fn( $value ): string => sanitize_textarea_field( (string) ( is_scalar( $value ) ? $value : '' ) ) );
		$this->add( self::WHEN_EMPTY, 'string', static fn( $value ): string => 'show' === $value ? 'show' : 'hide' );
		for ( $row = 1; $row <= CollectionDefinition::CONDITIONS_MAX; $row++ ) {
			$this->add( self::CONDITION . $row, 'string', array( $this->taxonomies, 'clean_condition' ) );
			$this->add( self::CONDITION . $row . self::CONDITION_HAS, 'string', $flag );
		}
		$this->add( self::FEATURED, 'string', $flag );
		$this->add( self::DIRECTORY_LINK, 'string', $flag );
		$this->add( self::SEARCH_BOX, 'string', $flag );
		$this->add( self::HOME_GROUP, 'string', static fn( $value ): string => in_array( $value, array( CollectionDefinition::HOME_PRIMARY, CollectionDefinition::HOME_SECONDARY ), true ) ? (string) $value : '' );
	}

	/**
	 * A collection's stored settings, by the names CollectionDefinition::from_array() reads.
	 *
	 * @return array<string,mixed>
	 */
	public function read( \WP_Post $post ): array {
		$get = static fn( string $key ) => get_post_meta( $post->ID, $key, true );

		$conditions = array();
		for ( $row = 1; $row <= CollectionDefinition::CONDITIONS_MAX; $row++ ) {
			$condition = $this->taxonomies->condition_of( $get( self::CONDITION . $row ) );
			if ( $condition ) {
				// Nothing stored for "has / has not" reads as "has".
				$condition['has'] = '0' !== (string) $get( self::CONDITION . $row . self::CONDITION_HAS );
				// A state is carried under two terms (its code and its entry number): both count.
				$record                = ( $this->entities && $condition['term_id'] > 0 && $this->entities->supports( $condition['taxonomy'] ) )
					? $this->entities->by_term( $condition['taxonomy'], $condition['term_id'] )
					: null;
				$condition['term_ids'] = $record ? $record->terms() : array();
				$conditions[]     = $condition;
			}
		}

		return array(
			'id'               => $post->ID,
			'parent_id'        => $post->post_parent,
			'title'            => $post->post_title,
			'type'             => $get( self::TYPE ),
			'entity_type'      => $get( self::ENTITY_TYPE ),
			'terms'            => $this->taxonomies->terms_of( (array) $get( self::SOURCE_TERMS ) ),
			'match_mode'       => $get( self::MATCH_MODE ),
			'curated_post_ids' => (array) $get( self::CURATED_POSTS ),
			'inherit_parent'   => $get( self::INHERIT_PARENT ),
			'show_categories'  => $get( self::SHOW_CATEGORIES ),
			'show_count'       => $get( self::SHOW_COUNT ),
			'per_page'         => $get( self::PER_PAGE ),
			'order'            => $get( self::ORDER ),
			'subtitle'         => $get( self::SUBTITLE ),
			'button_label'     => $get( self::BUTTON_LABEL ),
			'parent_term'      => $this->taxonomies->parent_of( $get( self::PARENT_TERM ) ),
			'hide_empty_terms' => $get( self::HIDE_EMPTY_TERMS ),
			'home_group'       => $get( self::HOME_GROUP ),
			// Nothing stored yet (a collection made before these two existed) reads as the default: on.
			'by_state'              => $get( self::LIST_BY_STATE ),
			'hide_without_memories' => $get( self::HIDE_WITHOUT_MEMORIES ),
			// Nothing stored in any of these reads as the default of the collection's kind.
			'presentation'          => $get( self::PRESENTATION ),
			'source'                => $get( self::SOURCE ),
			'group_by'              => $get( self::GROUP_BY ),
			'group_order'           => $get( self::GROUP_ORDER ),
			'group_manual'          => preg_split( '/\R/', (string) $get( self::GROUP_MANUAL ) ),
			'when_empty'            => $get( self::WHEN_EMPTY ),
			'conditions'            => $conditions,
			'featured'              => $get( self::FEATURED ),
			'directory_link'        => $get( self::DIRECTORY_LINK ),
			'search_box'            => $get( self::SEARCH_BOX ),
		);
	}

	/**
	 * Only the ids of real memories (posts), each once, no more than a collection may hold.
	 *
	 * @param mixed $value
	 * @return int[]
	 */
	public function clean_post_ids( $value ): array {
		$ids = array();
		foreach ( (array) $value as $id ) {
			$id = is_scalar( $id ) ? (int) $id : 0;
			if ( $id > 0 && 'post' === get_post_type( $id ) ) {
				$ids[ $id ] = $id;
			}
		}
		return array_slice( array_values( $ids ), 0, CollectionDefinition::CURATED_MAX );
	}

	private function add( string $key, string $type, callable $clean ): void {
		register_post_meta(
			CollectionPostType::NAME,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => $clean,
				'auth_callback'     => static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id ),
			)
		);
	}
}
