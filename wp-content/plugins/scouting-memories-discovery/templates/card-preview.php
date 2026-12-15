<?php
/**
 * The card preview: one collection's card alone on a plain page, with the site's own
 * stylesheet, shown inside a frame in the dashboard. Its links open in a new tab, so a click
 * never navigates the frame away.
 *
 * $args: card (Card|null).
 *
 * A theme can replace it with <theme>/scouting-memories-discovery/card-preview.php.
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\Card;
use ScoutingMemories\Discovery\Plugin;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_card = $args['card'] ?? null;
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php esc_html_e( 'Card preview', 'scouting-memories-discovery' ); ?></title>
	<base target="_blank">
	<?php wp_head(); ?>
</head>
<body class="<?php echo esc_attr( Ui::PREVIEW_BODY ); ?>">
	<main>
		<h1 class="sr-only"><?php esc_html_e( 'Card preview', 'scouting-memories-discovery' ); ?></h1>
		<?php
		if ( $smd_card instanceof Card ) {
			Plugin::instance()->templates->part( 'discovery-grid', array( 'cards' => array( $smd_card ) ) );
		} else {
			Plugin::instance()->templates->part( 'empty-state', array( 'message' => __( 'This collection has no card to show yet.', 'scouting-memories-discovery' ) ) );
		}
		?>
	</main>
	<?php wp_footer(); ?>
</body>
</html>
