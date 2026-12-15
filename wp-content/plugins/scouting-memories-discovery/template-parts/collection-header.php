<?php
/**
 * The top of a discovery page: the heading, the collection's own text (on its own page
 * only), and for a lodge, camp or council its facts (years, council, state).
 *
 * $args: page (LandingPage).
 *
 * @package ScoutingMemories\Discovery
 */

use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Presentation\Frontend\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smd_page = $args['page'] ?? null;
if ( ! $smd_page instanceof LandingPage ) {
	return;
}

$smd_text = ( $smd_page->show_description && 1 === $smd_page->page_number ) ? trim( (string) $smd_page->post->post_content ) : '';
?>

<header class="<?php echo esc_attr( Ui::LEAD ); ?>">
	<h1 class="<?php echo esc_attr( Ui::theme( 'H1' ) ); ?>"><?php echo esc_html( $smd_page->heading ); ?></h1>

	<?php if ( '' !== $smd_page->lead ) : ?>
		<p class="<?php echo esc_attr( Ui::LEAD ); ?>"><?php echo esc_html( $smd_page->lead ); ?></p>
	<?php endif; ?>

	<?php if ( $smd_page->facts ) : ?>
		<dl class="<?php echo esc_attr( Ui::FACTS ); ?>">
			<?php foreach ( $smd_page->facts as $smd_label => $smd_value ) : ?>
				<div>
					<dt class="<?php echo esc_attr( Ui::FACT_LABEL ); ?>"><?php echo esc_html( $smd_label ); ?></dt>
					<dd class="<?php echo esc_attr( Ui::FACT_VALUE ); ?>"><?php echo esc_html( $smd_value ); ?></dd>
				</div>
			<?php endforeach; ?>
		</dl>
	<?php endif; ?>
</header>

<?php if ( '' !== $smd_text ) : ?>
	<div
		<?php
		if ( function_exists( 'scouting_memories_2026_content_class' ) ) {
			scouting_memories_2026_content_class();
		}
		?>
	>
		<?php echo apply_filters( 'the_content', $smd_text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the collection's own editor content, through WordPress's content filters. ?>
	</div>
<?php endif; ?>
