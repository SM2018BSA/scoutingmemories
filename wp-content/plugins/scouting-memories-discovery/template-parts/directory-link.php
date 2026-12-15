<?php
/**
 * The link from a collection's page to the complete A to Z list in the General Index.
 *
 * $args: page (LandingPage with directory_url and directory_words).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_page = $args['page'] ?? null;
if ( ! $smd_page instanceof LandingPage || '' === $smd_page->directory_url ) {
	return;
}
?>

<p class="<?php echo esc_attr( Ui::SECTION ); ?>" data-smd="directory-link">
	<a class="<?php echo esc_attr( Ui::theme( 'LINK' ) ); ?>" href="<?php echo esc_url( $smd_page->directory_url ); ?>"><?php echo esc_html( $smd_page->directory_words ); ?></a>
</p>
