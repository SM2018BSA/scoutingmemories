<?php
/**
 * One card. The whole card is a single ordinary link (it can be opened in a new tab, reached
 * with the Tab key, and nothing clickable sits inside it); the "button" is only a look. A
 * card that leads nowhere (a category with nothing in it yet) is plain text, not a link.
 *
 * $args: card (Card).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\Card;
use ScoutingMemories\Discovery\Presentation\Frontend\CardPicture;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_card = $args['card'] ?? null;
if ( ! $smd_card instanceof Card ) {
	return;
}

$smd_tag   = $smd_card->is_link() ? 'a' : 'div';
$smd_class = Ui::classes( Ui::theme( 'CARD' ), 'w-full', $smd_card->is_link() ? Ui::CARD_LINK : Ui::CARD_STILL );
?>

<<?php echo esc_html( $smd_tag ); ?> class="<?php echo esc_attr( $smd_class ); ?>"<?php echo $smd_card->is_link() ? ' href="' . esc_url( $smd_card->url ) . '"' : ''; ?>>
	<?php
	if ( $smd_card->with_picture ) {
		// A file of the picture that is really on the disk; '' when there is none.
		$smd_picture = $smd_card->image_id ? ( new CardPicture() )->markup( $smd_card->image_id, Ui::CARD_PICTURE ) : '';
		if ( '' !== $smd_picture ) {
			echo $smd_picture; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Image markup, escaped where it is made.
		} else {
			// No picture chosen, or no file of it here: the title's first letter on the site's green, so the cards line up.
			echo '<span class="' . esc_attr( Ui::CARD_PLACEHOLDER ) . '" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $smd_card->title, 0, 1 ) ) ) . '</span>';
		}
	}
	?>
	<span class="<?php echo esc_attr( Ui::CARD_INNER ); ?>">
		<span class="<?php echo esc_attr( Ui::CARD_TITLE ); ?>"><?php echo esc_html( $smd_card->title ); ?></span>
		<?php if ( '' !== $smd_card->subtitle ) : ?>
			<span class="<?php echo esc_attr( Ui::CARD_SUBTITLE ); ?>"><?php echo esc_html( $smd_card->subtitle ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $smd_card->text ) : ?>
			<span class="<?php echo esc_attr( Ui::CARD_TEXT ); ?>"><?php echo esc_html( $smd_card->text ); ?></span>
		<?php endif; ?>
		<?php if ( '' !== $smd_card->count_label ) : ?>
			<span class="<?php echo esc_attr( Ui::classes( Ui::CARD_COUNT, '' !== $smd_card->button_label ? 'mb-4' : '' ) ); ?>"><?php echo esc_html( $smd_card->count_label ); ?></span>
		<?php endif; ?>
		<?php if ( $smd_card->is_link() && '' !== $smd_card->button_label ) : ?>
			<span class="<?php echo esc_attr( Ui::classes( Ui::theme( 'BTN' ), Ui::theme( 'BTN_PRIMARY' ), Ui::CARD_BUTTON ) ); ?>"><?php echo esc_html( $smd_card->button_label ); ?></span>
		<?php endif; ?>
	</span>
</<?php echo esc_html( $smd_tag ); ?>>
