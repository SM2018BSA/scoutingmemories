<?php
namespace ScoutingMemories\Discovery\Infrastructure\ACF;

use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\TaxonomyRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings boxes on the collection screen, drawn by Advanced Custom Fields (free).
 *
 * One job: describe the fields to ACF in code, so they travel with the plugin through git
 * and nothing is saved in ACF's own field-group list. Only field types of the free edition
 * are used. The site's existing field groups are not read, changed or reused. Each field's
 * name is its post meta key (see CollectionMeta), which is where the value is cleaned.
 *
 * The two term pickers ask the site for names as the person types (ACF's own "load choices
 * as you type" switch), so a taxonomy with thousands of terms is never printed whole.
 */
final class CollectionFieldGroups {

	public const KEY_PRESENTATION = 'field_smd_presentation';
	public const KEY_SOURCE       = 'field_smd_source';
	public const KEY_GROUP_BY     = 'field_smd_group_by';
	public const KEY_GROUP_ORDER  = 'field_smd_group_order';
	public const KEY_WHEN_EMPTY   = 'field_smd_when_empty';
	public const KEY_CONDITION    = 'field_smd_condition_';
	public const KEY_SEARCH_BOX   = 'field_smd_search_box';

	private const KEY_SOURCE_TERMS = 'field_smd_source_terms';
	private const KEY_PARENT_TERM  = 'field_smd_parent_term';

	public function __construct(
		private TaxonomyRepository $taxonomies,
		private CollectionFieldRules $rules,
		private ConditionPicker $conditions
	) {}

	public function register(): void {
		add_action( 'acf/init', array( $this, 'add_groups' ) );
		add_filter( 'acf/prepare_field/key=' . self::KEY_SOURCE_TERMS, array( $this, 'show_chosen' ) );
		add_filter( 'acf/prepare_field/key=' . self::KEY_PARENT_TERM, array( $this, 'show_chosen' ) );
		add_filter( 'acf/fields/select/query/key=' . self::KEY_SOURCE_TERMS, array( $this, 'search_terms' ), 10, 2 );
		add_filter( 'acf/fields/select/query/key=' . self::KEY_PARENT_TERM, array( $this, 'search_parents' ), 10, 2 );
		for ( $row = 1; $row <= CollectionDefinition::CONDITIONS_MAX; $row++ ) {
			add_filter( 'acf/prepare_field/key=' . self::KEY_CONDITION . $row, array( $this, 'show_condition' ) );
			add_filter( 'acf/fields/select/query/key=' . self::KEY_CONDITION . $row, array( $this, 'search_conditions' ), 10, 2 );
		}
		$this->rules->register();
	}

	/**
	 * When the screen opens, a condition's picker holds only what is chosen, with its name.
	 *
	 * @param array<string,mixed>|false $field
	 * @return array<string,mixed>|false
	 */
	public function show_condition( $field ) {
		if ( is_array( $field ) ) {
			$field['choices'] = $this->conditions->labels( array_filter( (array) ( $field['value'] ?? array() ), 'is_string' ) );
		}
		return $field;
	}

	/**
	 * The names offered in a condition's picker for the letters typed so far.
	 *
	 * @param array<string,mixed> $answer
	 * @param array<string,mixed> $options
	 * @return array<string,mixed>
	 */
	public function search_conditions( $answer, $options ) {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return $answer;
		}
		return array( 'results' => $this->conditions->search( self::typed( $options ) ) );
	}

	/**
	 * When the screen opens, a picker holds only what is already chosen, with its name.
	 *
	 * @param array<string,mixed>|false $field
	 * @return array<string,mixed>|false
	 */
	public function show_chosen( $field ) {
		if ( is_array( $field ) ) {
			$chosen           = array_filter( (array) ( $field['value'] ?? array() ), 'is_string' );
			$field['choices'] = array_merge( $this->taxonomies->labels( $chosen ), $this->conditions->name_labels( $chosen ) );
		}
		return $field;
	}

	/**
	 * The names offered in "Categories and subjects to show" for the letters typed so far.
	 *
	 * @param array<string,mixed> $answer  Empty: ACF then looks in the field's own list.
	 * @param array<string,mixed> $options What was asked: s = the letters typed.
	 * @return array<string,mixed>
	 */
	public function search_terms( $answer, $options ) {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return $answer;
		}
		// Categories and subjects, and by name one council, camp, lodge or state.
		return array( 'results' => $this->conditions->search( self::typed( $options ), false ) );
	}

	/**
	 * The names offered in "List the subjects under".
	 *
	 * @param array<string,mixed> $answer
	 * @param array<string,mixed> $options
	 * @return array<string,mixed>
	 */
	public function search_parents( $answer, $options ) {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return $answer;
		}
		return array( 'results' => $this->taxonomies->search_parents( self::typed( $options ) ) );
	}

	public function add_groups(): void {
		if ( ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}
		$location = array(
			array(
				array(
					'param'    => 'post_type',
					'operator' => '==',
					'value'    => CollectionPostType::NAME,
				),
			),
		);

		$names   = array( Presentation::GROUPED_DIRECTORY, Presentation::ALPHABETICAL_DIRECTORY );
		$content = array( Presentation::HISTORICAL_ENTITY, Presentation::CONTENT_LISTING, Presentation::MIXED_COLLECTION );

		// The way of showing and every setting that shows only for some ways sit in ONE box:
		// ACF hides and shows a field by another field only when both are in the same box.
		acf_add_local_field_group(
			array(
				'key'        => 'group_smd_collection_data_source',
				'title'      => __( 'How it is shown and what is inside', 'scouting-memories-discovery' ),
				'location'   => $location,
				'menu_order' => 0,
				'fields'     => array(
					array(
						'key'           => self::KEY_PRESENTATION,
						'name'          => CollectionMeta::PRESENTATION,
						'label'         => __( 'How this collection is shown', 'scouting-memories-discovery' ),
						'instructions'  => __( 'A collection that sits under no other (a card on the Explore page) cannot be an A to Z list. The complete A to Z lists are in the General Index.', 'scouting-memories-discovery' ),
						'type'          => 'select',
						'required'      => 1,
						'default_value' => Presentation::NAVIGATION_GRID,
						'choices'       => self::presentation_choices(),
					),
					array(
						'key'          => self::KEY_SOURCE,
						'name'         => CollectionMeta::SOURCE,
						'label'        => __( 'Kind of names', 'scouting-memories-discovery' ),
						'instructions' => __( 'Needed for "Names in groups" and "A to Z list": the names the page lists. For the other ways it says which names the search box and the link to the complete list are about. Read from the index kept in Scouting Forms and from the approved subjects. Nothing is copied.', 'scouting-memories-discovery' ),
						'type'         => 'select',
						'allow_null'   => 1,
						// Filled in when the box is drawn (CollectionFieldRules): the index is not read on every page view.
						'choices'      => array(),
					),
					array(
						'key'               => self::KEY_GROUP_BY,
						'name'              => CollectionMeta::GROUP_BY,
						'label'             => __( 'Group the names by', 'scouting-memories-discovery' ),
						'type'              => 'select',
						// Filled in when the box is drawn (CollectionFieldRules), with the line that says which ways each kind of name has.
						'choices'           => array(),
						'conditional_logic' => self::when( array( Presentation::GROUPED_DIRECTORY ) ),
					),
					array(
						'key'               => self::KEY_GROUP_ORDER,
						'name'              => CollectionMeta::GROUP_ORDER,
						'label'             => __( 'Order of the groups', 'scouting-memories-discovery' ),
						'type'              => 'select',
						'default_value'     => CollectionDefinition::GROUPS_BY_NAME,
						'choices'           => array(
							CollectionDefinition::GROUPS_BY_NAME   => __( 'A to Z (decades: earliest first)', 'scouting-memories-discovery' ),
							CollectionDefinition::GROUPS_BY_COUNT  => __( 'Most memories first', 'scouting-memories-discovery' ),
							CollectionDefinition::GROUPS_BY_OLDEST => __( 'Oldest first', 'scouting-memories-discovery' ),
							CollectionDefinition::GROUPS_BY_HAND   => __( 'By hand', 'scouting-memories-discovery' ),
						),
						'conditional_logic' => self::when( array( Presentation::GROUPED_DIRECTORY ) ),
					),
					array(
						'key'               => 'field_smd_group_manual',
						'name'              => CollectionMeta::GROUP_MANUAL,
						'label'             => __( 'The groups, in the order wanted', 'scouting-memories-discovery' ),
						'instructions'      => __( 'One group on each line, spelled as on the page (for example Texas). Groups not written here come after these.', 'scouting-memories-discovery' ),
						'type'              => 'textarea',
						'rows'              => 6,
						'new_lines'         => '',
						'conditional_logic' => array(
							array(
								array(
									'field'    => self::KEY_PRESENTATION,
									'operator' => '==',
									'value'    => Presentation::GROUPED_DIRECTORY,
								),
								array(
									'field'    => self::KEY_GROUP_ORDER,
									'operator' => '==',
									'value'    => CollectionDefinition::GROUPS_BY_HAND,
								),
							),
						),
					),
					array(
						'key'               => self::KEY_PARENT_TERM,
						'name'              => CollectionMeta::PARENT_TERM,
						'label'             => __( 'List the subjects under', 'scouting-memories-discovery' ),
						'instructions'      => __( 'Pick one subject: the page lists the subjects placed under it, each as a card. Click in the box and type a few letters to find it. "All … (the top level)" lists the ones that sit under no other.', 'scouting-memories-discovery' ),
						'type'              => 'select',
						'multiple'          => 0,
						'ui'                => 1,
						'ajax'              => 1,
						'allow_null'        => 1,
						'choices'           => array(),
						'conditional_logic' => array_merge(
							self::when( array( Presentation::EVENT_SERIES ) ),
							array(
								array(
									array(
										'field'    => self::KEY_SOURCE,
										'operator' => '==',
										'value'    => CollectionDefinition::SOURCE_SUBJECT,
									),
								),
							)
						),
					),
					array(
						'key'               => self::KEY_SOURCE_TERMS,
						'name'              => CollectionMeta::SOURCE_TERMS,
						'label'             => __( 'Categories to show', 'scouting-memories-discovery' ),
						'instructions'      => __( 'Pick one or more categories or historical subjects, or one council, camp, lodge or state by its name. Click in the box and type a few letters to find a name. A subject also brings the subjects under it. Leave empty while the collection is being prepared.', 'scouting-memories-discovery' ),
						'type'              => 'select',
						'multiple'          => 1,
						'ui'                => 1,
						'ajax'              => 1,
						'allow_null'        => 1,
						'choices'           => array(),
						'conditional_logic' => self::when( $content ),
					),
					array(
						'key'               => 'field_smd_match_mode',
						'name'              => CollectionMeta::MATCH_MODE,
						'label'             => __( 'A memory is shown when it is filed under', 'scouting-memories-discovery' ),
						'type'              => 'select',
						'default_value'     => CollectionDefinition::MATCH_ANY,
						'choices'           => array(
							CollectionDefinition::MATCH_ANY => __( 'any one of the chosen categories', 'scouting-memories-discovery' ),
							CollectionDefinition::MATCH_ALL => __( 'every one of the chosen categories', 'scouting-memories-discovery' ),
						),
						'conditional_logic' => self::when( $content ),
					),
					array(
						'key'               => 'field_smd_curated_posts',
						'name'              => CollectionMeta::CURATED_POSTS,
						'label'             => __( 'Or: memories picked by hand', 'scouting-memories-discovery' ),
						'instructions'      => __( 'Used only when "Categories to show" is empty. Pick published memories. They stay where they are; nothing is copied.', 'scouting-memories-discovery' ),
						'type'              => 'relationship',
						'post_type'         => array( 'post' ),
						'post_status'       => array( 'publish' ),
						'filters'           => array( 'search', 'taxonomy' ),
						'return_format'     => 'id',
						'max'               => CollectionDefinition::CURATED_MAX,
						'conditional_logic' => self::when( array( Presentation::CONTENT_LISTING, Presentation::MIXED_COLLECTION ) ),
					),
					array(
						'key'               => 'field_smd_show_categories',
						'name'              => CollectionMeta::SHOW_CATEGORIES,
						'label'             => __( 'Show the six category cards (History, Photographs, Video, Oral History, Memorabilia, Scout Museums)', 'scouting-memories-discovery' ),
						'type'              => 'true_false',
						'ui'                => 1,
						'default_value'     => 1,
						'conditional_logic' => array(
							array(
								array(
									'field'    => self::KEY_PRESENTATION,
									'operator' => '!=',
									'value'    => Presentation::NAVIGATION_GRID,
								),
							),
						),
					),
					array(
						'key'           => self::KEY_WHEN_EMPTY,
						'name'          => CollectionMeta::WHEN_EMPTY,
						'label'         => __( 'When it has no memories', 'scouting-memories-discovery' ),
						'instructions'  => __( 'Counts for this collection\'s own card, and for the groups, names and subjects its page lists. A hidden collection keeps its address.', 'scouting-memories-discovery' ),
						'type'          => 'select',
						'default_value' => 'hide',
						'choices'       => array(
							'hide' => __( 'Hide it', 'scouting-memories-discovery' ),
							'show' => __( 'Show this even while it is empty', 'scouting-memories-discovery' ),
						),
					),
				),
			)
		);

		$conditions = array(
			array(
				'key'           => 'field_smd_inherit_parent',
				'name'          => CollectionMeta::INHERIT_PARENT,
				'label'         => __( 'Also keep to the categories and conditions of the collections it sits under', 'scouting-memories-discovery' ),
				'type'          => 'true_false',
				'ui'            => 1,
				'default_value' => 1,
			),
		);
		for ( $row = 1; $row <= CollectionDefinition::CONDITIONS_MAX; $row++ ) {
			$conditions[] = array(
				'key'           => self::KEY_CONDITION . $row . '_has',
				'name'          => CollectionMeta::CONDITION . $row . CollectionMeta::CONDITION_HAS,
				/* translators: %d: 1, 2 or 3. */
				'label'         => sprintf( __( 'Condition %d: the memory', 'scouting-memories-discovery' ), $row ),
				'type'          => 'select',
				'default_value' => '1',
				'choices'       => array(
					'1' => __( 'has', 'scouting-memories-discovery' ),
					'0' => __( 'has not', 'scouting-memories-discovery' ),
				),
				'wrapper'       => array( 'width' => 30 ),
			);
			$conditions[] = array(
				'key'          => self::KEY_CONDITION . $row,
				'name'         => CollectionMeta::CONDITION . $row,
				/* translators: %d: 1, 2 or 3. */
				'label'        => sprintf( __( 'Condition %d: this', 'scouting-memories-discovery' ), $row ),
				'instructions' => 1 === $row ? __( 'Click in the box and type a few letters: a category, a subject, a council, a camp, a lodge or a state. "Any …" means any one of that kind. Leave empty for no condition.', 'scouting-memories-discovery' ) : '',
				'type'         => 'select',
				'ui'           => 1,
				'ajax'         => 1,
				'allow_null'   => 1,
				'choices'      => array(),
				'wrapper'      => array( 'width' => 70 ),
			);
		}
		acf_add_local_field_group(
			array(
				'key'         => 'group_smd_collection_conditions',
				'title'       => __( 'Only memories that have', 'scouting-memories-discovery' ),
				'description' => __( 'Up to three conditions. Every collection placed under this one keeps to them too.', 'scouting-memories-discovery' ),
				'location'    => $location,
				'menu_order'  => 1,
				'fields'      => $conditions,
			)
		);

		acf_add_local_field_group(
			array(
				'key'        => 'group_smd_collection_page',
				'title'      => __( 'On its page and in its grid', 'scouting-memories-discovery' ),
				'location'   => $location,
				'menu_order' => 1,
				'fields'     => array(
					array(
						'key'           => 'field_smd_featured',
						'name'          => CollectionMeta::FEATURED,
						'label'         => __( 'Featured: first in its grid of cards', 'scouting-memories-discovery' ),
						'type'          => 'true_false',
						'ui'            => 1,
						'default_value' => 0,
					),
					array(
						'key'           => 'field_smd_search_box',
						'name'          => CollectionMeta::SEARCH_BOX,
						'label'         => __( 'Show a search box for a name ("Search for a council")', 'scouting-memories-discovery' ),
						'instructions'  => __( 'Needs "Kind of names". On a page of names the box searches that page\'s names; on other pages the answer is the complete list in the General Index.', 'scouting-memories-discovery' ),
						'type'          => 'true_false',
						'ui'            => 1,
						'default_value' => 0,
					),
					array(
						'key'           => 'field_smd_directory_link',
						'name'          => CollectionMeta::DIRECTORY_LINK,
						'label'         => __( 'Show the link "Browse the complete A to Z list of …"', 'scouting-memories-discovery' ),
						'instructions'  => __( 'Needs "Kind of names". The link opens the complete list in the General Index.', 'scouting-memories-discovery' ),
						'type'          => 'true_false',
						'ui'            => 1,
						'default_value' => 0,
					),
				),
			)
		);

		acf_add_local_field_group(
			array(
				'key'        => 'group_smd_collection_configuration',
				'title'      => __( 'The card', 'scouting-memories-discovery' ),
				'location'   => $location,
				'menu_order' => 2,
				'fields'     => array(
					array(
						'key'          => 'field_smd_card_subtitle',
						'name'         => CollectionMeta::SUBTITLE,
						'label'        => __( 'Small line under the card title', 'scouting-memories-discovery' ),
						'instructions' => __( 'Optional.', 'scouting-memories-discovery' ),
						'type'         => 'text',
						'maxlength'    => 120,
					),
					array(
						'key'           => 'field_smd_card_button_label',
						'name'          => CollectionMeta::BUTTON_LABEL,
						'label'         => __( 'Words on the card button', 'scouting-memories-discovery' ),
						'type'          => 'text',
						'default_value' => __( 'Explore', 'scouting-memories-discovery' ),
						'maxlength'     => 40,
					),
					array(
						'key'           => 'field_smd_show_count',
						'name'          => CollectionMeta::SHOW_COUNT,
						'label'         => __( 'Show how many are inside on the card', 'scouting-memories-discovery' ),
						'type'          => 'true_false',
						'ui'            => 1,
						'default_value' => 1,
					),
					array(
						'key'           => 'field_smd_home_group',
						'name'          => CollectionMeta::HOME_GROUP,
						'label'         => __( 'Card group', 'scouting-memories-discovery' ),
						'instructions'  => __( 'A group of cards can be put on any page, for example the home page, with the shortcode [sm_discovery group="primary"] or [sm_discovery group="secondary"]. The cards follow the order set on the Collection Tree page.', 'scouting-memories-discovery' ),
						'type'          => 'select',
						'default_value' => '',
						'choices'       => array(
							''                                    => __( 'In no group', 'scouting-memories-discovery' ),
							CollectionDefinition::HOME_PRIMARY   => __( 'Main cards (primary)', 'scouting-memories-discovery' ),
							CollectionDefinition::HOME_SECONDARY => __( 'More cards (secondary)', 'scouting-memories-discovery' ),
						),
					),
				),
			)
		);

		acf_add_local_field_group(
			array(
				'key'        => 'group_smd_collection_listing',
				'title'      => __( 'List of memories', 'scouting-memories-discovery' ),
				'location'   => $location,
				'menu_order' => 3,
				'fields'     => array(
					array(
						'key'           => 'field_smd_posts_per_page',
						'name'          => CollectionMeta::PER_PAGE,
						'label'         => __( 'Memories on one page', 'scouting-memories-discovery' ),
						'type'          => 'number',
						'default_value' => CollectionDefinition::PER_PAGE_DEFAULT,
						'min'           => CollectionDefinition::PER_PAGE_MIN,
						'max'           => CollectionDefinition::PER_PAGE_MAX,
						'step'          => 1,
					),
					array(
						'key'           => 'field_smd_listing_order',
						'name'          => CollectionMeta::ORDER,
						'label'         => __( 'Order', 'scouting-memories-discovery' ),
						'type'          => 'select',
						'default_value' => CollectionDefinition::ORDER_NEWEST,
						'choices'       => array(
							CollectionDefinition::ORDER_NEWEST => __( 'Newest first', 'scouting-memories-discovery' ),
							CollectionDefinition::ORDER_OLDEST => __( 'Oldest first', 'scouting-memories-discovery' ),
							CollectionDefinition::ORDER_ALPHABETICAL => __( 'By title, A to Z', 'scouting-memories-discovery' ),
						),
					),
				),
			)
		);
	}

	/**
	 * The letters typed into a picker, cleaned.
	 *
	 * @param mixed $options
	 */
	private static function typed( $options ): string {
		$typed = is_array( $options ) && is_scalar( $options['s'] ?? null ) ? (string) $options['s'] : '';
		return mb_substr( trim( sanitize_text_field( wp_unslash( $typed ) ) ), 0, 60 );
	}

	/**
	 * The seven ways a collection can be shown, in the words a person reads (contract 5.8).
	 *
	 * @return array<string,string>
	 */
	public static function presentation_choices(): array {
		return array(
			Presentation::NAVIGATION_GRID        => __( 'Cards for the collections under it', 'scouting-memories-discovery' ),
			Presentation::GROUPED_DIRECTORY      => __( 'Names in groups', 'scouting-memories-discovery' ),
			Presentation::HISTORICAL_ENTITY      => __( 'One subject\'s own page', 'scouting-memories-discovery' ),
			Presentation::EVENT_SERIES           => __( 'Editions of an event', 'scouting-memories-discovery' ),
			Presentation::CONTENT_LISTING        => __( 'A list of memories', 'scouting-memories-discovery' ),
			Presentation::ALPHABETICAL_DIRECTORY => __( 'A to Z list', 'scouting-memories-discovery' ),
			Presentation::MIXED_COLLECTION       => __( 'Cards and memories together', 'scouting-memories-discovery' ),
		);
	}

	/**
	 * Show the field only for some ways of showing.
	 *
	 * @param string[] $modes
	 * @return array<int,array<int,array<string,string>>>
	 */
	private static function when( array $modes ): array {
		$any = array();
		foreach ( $modes as $mode ) {
			$any[] = array(
				array(
					'field'    => self::KEY_PRESENTATION,
					'operator' => '==',
					'value'    => $mode,
				),
			);
		}
		return $any;
	}
}
