<?php
namespace ScoutingMemories\Discovery\Infrastructure\ACF;

use ScoutingMemories\Discovery\Application\Directory\GroupingCatalogue;
use ScoutingMemories\Discovery\Application\Directory\MemberCounts;
use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Domain\Collection\Presentation;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Domain\Subject\SubjectTermProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rules of the collection screen's settings.
 *
 * One job, three parts of it:
 *   - what a setting shows for a collection saved before the setting existed (the way it
 *     behaves today, contract 5.8), so opening and saving such a collection changes nothing;
 *   - what may not be saved, said in plain words beside the field: an A to Z list for a
 *     collection with no parent, names in groups with nothing to group by;
 *   - after a save, the older "kind of collection" value is set to match, for anything
 *     that still reads it.
 *
 * The same checks are used for a draft made from a recommendation (DraftCollectionCreator).
 */
final class CollectionFieldRules {

	public function __construct(
		private CollectionRepository $collections,
		private EntityProvider $entities,
		private SubjectTermProvider $subjects,
		private MemberCounts $members,
		private GroupingCatalogue $catalogue
	) {}

	public function register(): void {
		add_filter( 'acf/load_value/key=' . CollectionFieldGroups::KEY_PRESENTATION, array( $this, 'load_presentation' ), 10, 2 );
		add_filter( 'acf/load_value/key=' . CollectionFieldGroups::KEY_SOURCE, array( $this, 'load_source' ), 10, 2 );
		add_filter( 'acf/load_value/key=' . CollectionFieldGroups::KEY_GROUP_BY, array( $this, 'load_group_by' ), 10, 2 );
		add_filter( 'acf/load_value/key=' . CollectionFieldGroups::KEY_WHEN_EMPTY, array( $this, 'load_when_empty' ), 10, 2 );
		add_filter( 'acf/load_value/key=' . CollectionFieldGroups::KEY_SEARCH_BOX, array( $this, 'load_search_box' ), 10, 2 );
		add_filter( 'acf/prepare_field/key=' . CollectionFieldGroups::KEY_PRESENTATION, array( $this, 'offer_presentations' ) );
		add_filter( 'acf/prepare_field/key=' . CollectionFieldGroups::KEY_SOURCE, array( $this, 'offer_sources' ) );
		add_filter( 'acf/prepare_field/key=' . CollectionFieldGroups::KEY_GROUP_BY, array( $this, 'offer_groupings' ) );
		add_filter( 'acf/validate_value/key=' . CollectionFieldGroups::KEY_PRESENTATION, array( $this, 'check_presentation' ), 10, 2 );
		add_filter( 'acf/validate_value/key=' . CollectionFieldGroups::KEY_GROUP_BY, array( $this, 'check_group_by' ), 10, 2 );
		add_action( 'acf/save_post', array( $this, 'after_save' ), 20 );
	}

	/**
	 * The kinds of names this site holds: councils, camps, lodges, states, and the approved subjects.
	 *
	 * @return array<string,array{one:string,many:string}>
	 */
	public function sources(): array {
		$sources = array();
		foreach ( Config::entity_types() as $type => $words ) {
			if ( $this->entities->supports( (string) $type ) ) {
				$sources[ (string) $type ] = $words;
			}
		}
		if ( $this->subjects->supports( Config::subject_taxonomy() ) ) {
			$sources[ CollectionDefinition::SOURCE_SUBJECT ] = $this->subjects->words( Config::subject_taxonomy() );
		}
		return $sources;
	}

	/**
	 * The ways of grouping this site has something to show for, for one kind of name.
	 *
	 * @return array<string,string> Stored value => the words a person reads.
	 */
	public function group_methods( string $source ): array {
		$methods = array();
		if ( isset( Config::entity_types()[ $source ] ) && $this->entities->supports( $source ) ) {
			foreach ( $this->catalogue->offered( $source, $this->members->of_kind( $source ) ) as $method => $way ) {
				$methods[ $method ] = $way->label();
			}
		}
		return $methods;
	}

	/**
	 * "Kind of names", as the box is drawn: the kinds this site holds.
	 *
	 * @param array<string,mixed>|false $field
	 * @return array<string,mixed>|false
	 */
	public function offer_sources( $field ) {
		if ( is_array( $field ) ) {
			$field['choices'] = array();
			foreach ( $this->sources() as $source => $words ) {
				$field['choices'][ $source ] = ucfirst( $words['many'] );
			}
		}
		return $field;
	}

	/**
	 * "Group the names by", as the box is drawn: only the ways the site holds the facts for,
	 * and under it which ways each kind of name has.
	 *
	 * @param array<string,mixed>|false $field
	 * @return array<string,mixed>|false
	 */
	public function offer_groupings( $field ) {
		if ( is_array( $field ) ) {
			$field['choices']      = $this->group_by_choices();
			$field['instructions'] = $this->group_by_help();
		}
		return $field;
	}

	/** @return array<string,string> Every way offered for at least one kind of name. */
	public function group_by_choices(): array {
		$choices = array();
		foreach ( array_keys( $this->sources() ) as $source ) {
			$choices += $this->group_methods( $source );
		}
		return $choices;
	}

	/** The line under "Group the names by": which ways each kind of name has. */
	public function group_by_help(): string {
		$lines = array();
		foreach ( $this->sources() as $source => $words ) {
			$methods = $this->group_methods( $source );
			if ( $methods ) {
				$lines[] = ucfirst( $words['many'] ) . ': ' . implode( ', ', $methods );
			}
		}
		return $lines
			/* translators: %s: for example "Councils: State, Period. Camps: State." */
			? sprintf( __( 'Only ways this site holds the facts for are offered. %s.', 'scouting-memories-discovery' ), implode( '. ', $lines ) )
			: __( 'This site holds nothing to group names by yet.', 'scouting-memories-discovery' );
	}

	/**
	 * Why a way of showing cannot be saved; '' when it can.
	 *
	 * @param int $parent_id The collection it sits under; 0 = none (a card on the Explore page).
	 */
	public function presentation_problem( string $presentation, int $parent_id, string $source ): string {
		if ( ! Presentation::is_valid( $presentation ) ) {
			return __( 'Choose how this collection is shown.', 'scouting-memories-discovery' );
		}
		if ( Presentation::ALPHABETICAL_DIRECTORY === $presentation && $parent_id < 1 ) {
			return __( 'A collection with no parent (a card on the Explore page) cannot be an A to Z list. Choose "Names in groups", or first put this collection under another one (Parent, in the box "Page Attributes") and save.', 'scouting-memories-discovery' );
		}
		if ( Presentation::lists_names( $presentation ) && ! isset( $this->sources()[ $source ] ) ) {
			return __( 'Choose the "Kind of names" this page lists.', 'scouting-memories-discovery' );
		}
		if ( Presentation::GROUPED_DIRECTORY === $presentation && CollectionDefinition::SOURCE_SUBJECT !== $source && ! $this->group_methods( $source ) ) {
			/* translators: %s: states, lodges ... */
			return sprintf( __( 'This site holds nothing to put %s in groups by. Choose "A to Z list" (for a collection that sits under another one).', 'scouting-memories-discovery' ), $this->sources()[ $source ]['many'] );
		}
		return '';
	}

	/** Why a way of grouping cannot be saved for a kind of name; '' when it can (or none is chosen). */
	public function group_by_problem( string $group_by, string $source ): string {
		if ( '' === $group_by || CollectionDefinition::SOURCE_SUBJECT === $source ) {
			return '';
		}
		$methods = $this->group_methods( $source );
		if ( isset( $methods[ $group_by ] ) ) {
			return '';
		}
		$many = $this->sources()[ $source ]['many'] ?? __( 'these names', 'scouting-memories-discovery' );
		return $methods
			/* translators: 1: councils, camps ..., 2: the ways offered. */
			? sprintf( __( 'This site cannot group %1$s that way yet (fewer than two groups would have memories). Choose one of: %2$s.', 'scouting-memories-discovery' ), $many, implode( ', ', $methods ) )
			/* translators: %s: councils, camps ... */
			: sprintf( __( 'This site holds nothing to group %s by yet.', 'scouting-memories-discovery' ), $many );
	}

	/**
	 * @param mixed      $value
	 * @param int|string $post_id
	 * @return mixed
	 */
	public function load_presentation( $value, $post_id ) {
		$definition = $this->definition( $post_id );
		return ( ! Presentation::is_valid( (string) $value ) && $definition ) ? $definition->presentation : $value;
	}

	/**
	 * @param mixed      $value
	 * @param int|string $post_id
	 * @return mixed
	 */
	public function load_source( $value, $post_id ) {
		$definition = $this->definition( $post_id );
		return ( '' === (string) $value && $definition ) ? $definition->source : $value;
	}

	/**
	 * @param mixed      $value
	 * @param int|string $post_id
	 * @return mixed
	 */
	public function load_group_by( $value, $post_id ) {
		$definition = $this->definition( $post_id );
		// Before the setting existed a list opened by state.
		return ( '' === (string) $value && $definition && $definition->is( Presentation::GROUPED_DIRECTORY ) ) ? CollectionDefinition::GROUP_STATE : $value;
	}

	/**
	 * @param mixed      $value
	 * @param int|string $post_id
	 * @return mixed
	 */
	public function load_when_empty( $value, $post_id ) {
		$definition = $this->definition( $post_id );
		if ( 'show' === $value || 'hide' === $value || ! $definition || '' !== (string) get_post_meta( $definition->id, CollectionMeta::WHEN_EMPTY, true ) ) {
			return $value;
		}
		return $definition->show_when_empty ? 'show' : 'hide';
	}

	/**
	 * @param mixed      $value
	 * @param int|string $post_id
	 * @return mixed
	 */
	public function load_search_box( $value, $post_id ) {
		$definition = $this->definition( $post_id );
		if ( ! $definition || '' !== (string) get_post_meta( $definition->id, CollectionMeta::SEARCH_BOX, true ) ) {
			return $value;
		}
		return $definition->search_box ? 1 : 0;
	}

	/**
	 * "A to Z list" is not offered to a collection with no parent.
	 *
	 * @param array<string,mixed>|false $field
	 * @return array<string,mixed>|false
	 */
	public function offer_presentations( $field ) {
		$post = get_post();
		if ( is_array( $field ) && $post instanceof \WP_Post && CollectionPostType::NAME === $post->post_type && 0 === (int) $post->post_parent && Presentation::ALPHABETICAL_DIRECTORY !== ( $field['value'] ?? '' ) ) {
			unset( $field['choices'][ Presentation::ALPHABETICAL_DIRECTORY ] );
		}
		return $field;
	}

	/**
	 * @param bool|string $valid
	 * @param mixed       $value
	 * @return bool|string
	 */
	public function check_presentation( $valid, $value ) {
		if ( true !== $valid ) {
			return $valid;
		}
		$problem = $this->presentation_problem( (string) $value, $this->posted_parent(), $this->posted( CollectionFieldGroups::KEY_SOURCE ) );
		return '' !== $problem ? $problem : $valid;
	}

	/**
	 * @param bool|string $valid
	 * @param mixed       $value
	 * @return bool|string
	 */
	public function check_group_by( $valid, $value ) {
		if ( true !== $valid || Presentation::GROUPED_DIRECTORY !== $this->posted( CollectionFieldGroups::KEY_PRESENTATION ) ) {
			return $valid;
		}
		$problem = $this->group_by_problem( (string) $value, $this->posted( CollectionFieldGroups::KEY_SOURCE ) );
		return '' !== $problem ? $problem : $valid;
	}

	/**
	 * After the settings are saved: the older "kind" and "List of" values follow the new ones.
	 *
	 * @param int|string $post_id
	 */
	public function after_save( $post_id ): void {
		$definition = $this->definition( $post_id );
		if ( ! $definition || '' === (string) get_post_meta( $definition->id, CollectionMeta::PRESENTATION, true ) ) {
			return;
		}
		update_post_meta( $definition->id, CollectionMeta::TYPE, $definition->type );
		update_post_meta( $definition->id, CollectionMeta::ENTITY_TYPE, $definition->entity_type );
	}

	/** @param int|string $post_id */
	private function definition( $post_id ): ?CollectionDefinition {
		$post = is_numeric( $post_id ) ? get_post( (int) $post_id ) : null;
		return $post instanceof \WP_Post && CollectionPostType::NAME === $post->post_type ? $this->collections->from_post( $post ) : null;
	}

	/** A value as it was sent with the form being checked. */
	private function posted( string $field_key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ACF has checked the form's one-time code before it asks for this check.
		$value = isset( $_POST['acf'][ $field_key ] ) && is_scalar( $_POST['acf'][ $field_key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST['acf'][ $field_key ] ) ) : '';
		return $value;
	}

	/** The parent chosen on the form being checked; the stored one when the form does not say. */
	private function posted_parent(): int {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- as above.
		if ( isset( $_POST['parent_id'] ) && is_scalar( $_POST['parent_id'] ) ) {
			return absint( wp_unslash( $_POST['parent_id'] ) );
		}
		$post_id = isset( $_POST['post_ID'] ) && is_scalar( $_POST['post_ID'] ) ? absint( wp_unslash( $_POST['post_ID'] ) ) : 0;
		// phpcs:enable
		return $post_id > 0 ? (int) wp_get_post_parent_id( $post_id ) : 0;
	}
}
