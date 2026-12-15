<?php
/**
 * "You are here": Explore › Order of the Arrow › Mikanakawa Lodge (#101) › History.
 * Every step but the last is a link; the last is the page itself.
 *
 * $args: breadcrumbs (Breadcrumb[]).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Domain\Navigation\Breadcrumb;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_breadcrumbs = array_filter( (array) ( $args['breadcrumbs'] ?? array() ), static fn( $crumb ): bool => $crumb instanceof Breadcrumb );
if ( ! $smd_breadcrumbs ) {
	return;
}
?>

<nav aria-label="<?php esc_attr_e( 'You are here', 'scouting-memories-discovery' ); ?>">
	<ol class="<?php echo esc_attr( Ui::BREADCRUMBS ); ?>">
		<?php foreach ( $smd_breadcrumbs as $smd_breadcrumb ) : ?>
			<?php if ( $smd_breadcrumb->is_current() ) : ?>
				<li aria-current="page"><?php echo esc_html( $smd_breadcrumb->label ); ?></li>
			<?php else : ?>
				<li><a class="<?php echo esc_attr( Ui::theme( 'LINK' ) ); ?>" href="<?php echo esc_url( $smd_breadcrumb->url ); ?>"><?php echo esc_html( $smd_breadcrumb->label ); ?></a></li>
				<li class="<?php echo esc_attr( Ui::BREADCRUMB_DIVIDE ); ?>" aria-hidden="true">&rsaquo;</li>
			<?php endif; ?>
		<?php endforeach; ?>
	</ol>
</nav>
