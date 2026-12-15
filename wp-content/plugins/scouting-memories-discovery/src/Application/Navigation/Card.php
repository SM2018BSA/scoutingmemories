<?php
namespace ScoutingMemories\Discovery\Application\Navigation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything one card shows, worked out before any HTML is written.
 *
 * One job: carry a card's words, address and picture to the card template. A card with no
 * address is shown but cannot be clicked (a category with nothing in it yet).
 */
final class Card {

	/**
	 * @param string $url          Where the card leads; empty for a card that leads nowhere.
	 * @param int    $image_id     The picture's attachment id; 0 for none.
	 * @param bool   $with_picture True for cards that have a picture area (a letter stands in when there is no picture).
	 */
	public function __construct(
		public readonly string $title,
		public readonly string $url = '',
		public readonly string $subtitle = '',
		public readonly string $text = '',
		public readonly string $count_label = '',
		public readonly string $button_label = '',
		public readonly int $image_id = 0,
		public readonly bool $with_picture = false
	) {}

	public function is_link(): bool {
		return '' !== $this->url;
	}
}
