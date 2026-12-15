<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The line that answers a button a person has just pressed.
 *
 * One job: print that line so it stays where the person is looking. A plugin that gathers
 * dashboard messages into a panel of its own (PublishPress Capabilities does on this site)
 * sweeps up every <div> whose class holds "notice", "updated" or "error", and the answer
 * would then be out of sight. A <section> has WordPress's look and is left alone by them.
 * The role says it aloud to a screen reader.
 */
final class ResultMessage {

	/**
	 * @param string $link_url   Where a link after the message leads; empty for no link.
	 * @param string $link_words The words of that link.
	 */
	public static function show( string $message, bool $went_well = true, string $link_url = '', string $link_words = '' ): void {
		printf(
			'<section class="notice %1$s inline smd-result" role="%2$s"><p>%3$s%4$s</p></section>',
			$went_well ? 'notice-success' : 'notice-error',
			$went_well ? 'status' : 'alert',
			esc_html( $message ),
			'' !== $link_url && '' !== $link_words ? ' <a href="' . esc_url( $link_url ) . '">' . esc_html( $link_words ) . '</a>' : ''
		);
	}
}
