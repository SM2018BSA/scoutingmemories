<?php
namespace ScoutingMemories\Discovery\Presentation\Frontend;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Domain\Collection\CollectionDefinition;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The shortcodes that put discovery cards on any page.
 *
 *   [sm_discovery]                      the cards of the Explore page
 *   [sm_discovery group="primary"]      the cards an administrator put in the main group
 *   [sm_discovery group="secondary"]    the cards put in the second group
 *                                       (either can go on any page, for example the home page;
 *                                       which cards and in what order is the administrator's
 *                                       choice, made on each collection and on the Collection Tree)
 *   [sm_discovery_collection id="123"]  the cards placed under one collection
 *                                       (that collection's own card when nothing is under it)
 *
 * One job: turn each shortcode into a grid of cards. Only published collections are shown.
 */
final class ShortcodeRegistration {

	public function __construct(
		private CardFactory $cards,
		private TemplateLoader $templates
	) {}

	public function register(): void {
		add_shortcode( 'sm_discovery', array( $this, 'explore' ) );
		add_shortcode( 'sm_discovery_collection', array( $this, 'collection' ) );
	}

	/**
	 * @param array<string,string>|string $attributes
	 */
	public function explore( $attributes = array() ): string {
		$attributes = shortcode_atts( array( 'group' => '' ), is_array( $attributes ) ? $attributes : array(), 'sm_discovery' );
		$group      = sanitize_key( (string) $attributes['group'] );

		if ( in_array( $group, array( CollectionDefinition::HOME_PRIMARY, CollectionDefinition::HOME_SECONDARY ), true ) ) {
			return $this->grid( $this->cards->for_group( $group ) );
		}
		// A group name that does not exist shows nothing, rather than every card.
		return '' === $group ? $this->grid( $this->cards->for_children( 0 ) ) : '';
	}

	/**
	 * @param array<string,string>|string $attributes
	 */
	public function collection( $attributes ): string {
		$attributes = shortcode_atts( array( 'id' => 0 ), is_array( $attributes ) ? $attributes : array(), 'sm_discovery_collection' );
		$post       = get_post( absint( $attributes['id'] ) );
		if ( ! $post instanceof \WP_Post || CollectionPostType::NAME !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}
		$cards = $this->cards->for_children( $post->ID );
		if ( ! $cards ) {
			$own   = $this->cards->for_collection( $post );
			$cards = $own ? array( $own ) : array();
		}
		return $this->grid( $cards );
	}

	/**
	 * @param \ScoutingMemories\Discovery\Application\Navigation\Card[] $cards
	 */
	private function grid( array $cards ): string {
		return $cards ? $this->templates->part_html( 'discovery-grid', array( 'cards' => $cards ) ) : '';
	}
}
