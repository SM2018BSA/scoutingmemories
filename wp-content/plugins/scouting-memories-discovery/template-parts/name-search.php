<?php
/**
 * The search box for a name on a collection's page ("Search for a council"). It is an
 * ordinary form: the answer is the complete directory in the General Index, so nothing
 * needs JavaScript and the answer has its own address.
 *
 * $args: page (LandingPage with search_url and search_kind).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_page = $args['page'] ?? null;
if ( ! $smd_page instanceof LandingPage || '' === $smd_page->search_url ) {
	return;
}
?>

<section aria-labelledby="smd-name-search-title" data-smd="name-search">
	<h2 id="smd-name-search-title" class="<?php echo esc_attr( Ui::theme( 'H3' ) ); ?>"><?php echo esc_html( $smd_page->list_heading ); ?></h2>
	<form class="<?php echo esc_attr( Ui::FILTER_FORM ); ?>" method="get" action="<?php echo esc_url( $smd_page->search_url ); ?>" role="search">
		<input type="hidden" name="smd_kind" value="<?php echo esc_attr( $smd_page->search_kind ); ?>">
		<div class="<?php echo esc_attr( Ui::FILTER_GROW ); ?>">
			<label class="<?php echo esc_attr( Ui::theme( 'LABEL' ) ); ?>" for="smd-name-q"><?php esc_html_e( 'Name', 'scouting-memories-discovery' ); ?></label>
			<input class="<?php echo esc_attr( Ui::theme( 'FIELD' ) ); ?>" type="search" id="smd-name-q" name="smd_q" value="" maxlength="60" autocomplete="off">
		</div>
		<div>
			<button class="<?php echo esc_attr( Ui::classes( Ui::theme( 'BTN' ), Ui::theme( 'BTN_PRIMARY' ) ) ); ?>" type="submit"><?php esc_html_e( 'Search', 'scouting-memories-discovery' ); ?></button>
		</div>
	</form>
</section>
