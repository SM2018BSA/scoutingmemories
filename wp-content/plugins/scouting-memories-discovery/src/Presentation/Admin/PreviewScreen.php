<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionTreeStore;
use ScoutingMemories\Discovery\Presentation\Frontend\CardPreviewController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The card preview in the dashboard, in two places:
 *
 *   Scouting Memories > Collection Preview ... choose any collection and see its card
 *   the "Card preview" box on a collection ... that collection's card, as last saved
 *
 * One job: show the frame that holds the card (the card itself is drawn by the site's own
 * theme, see CardPreviewController), so a draft can be looked at before it is published.
 * It only reads.
 */
final class PreviewScreen {

	public const PAGE = 'smd-preview';

	private const CHOICE = 'smd_collection';

	public function __construct(
		private CollectionTreeStore $store,
		private CardPreviewController $preview
	) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'add_meta_boxes_' . CollectionPostType::NAME, array( $this, 'add_box' ) );
	}

	public function add_page(): void {
		add_submenu_page(
			CollectionPostType::MENU,
			__( 'Collection Preview', 'scouting-memories-discovery' ),
			__( 'Collection Preview', 'scouting-memories-discovery' ),
			'edit_' . CollectionPostType::CAPABILITY_TYPE[1],
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function add_box(): void {
		add_meta_box( 'smd-card-preview', __( 'Card preview', 'scouting-memories-discovery' ), array( $this, 'box' ), CollectionPostType::NAME, 'normal', 'low' );
	}

	/** @param \WP_Post $post */
	public function box( $post ): void {
		if ( ! $post instanceof \WP_Post || 'auto-draft' === $post->post_status ) {
			echo '<p>' . esc_html__( 'Save the draft first. The card then shows here.', 'scouting-memories-discovery' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'The card as it was last saved. After a change, save and then reload this page to see the new card.', 'scouting-memories-discovery' ) . '</p>';
		$this->frame( (int) $post->ID, (string) $post->post_title );
	}

	public function render(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return;
		}
		$nodes = $this->store->nodes();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- choosing which collection to look at; nothing is changed.
		$chosen = isset( $_GET[ self::CHOICE ] ) && is_scalar( $_GET[ self::CHOICE ] ) ? absint( $_GET[ self::CHOICE ] ) : 0;
		if ( ! isset( $nodes[ $chosen ] ) ) {
			$chosen = 0;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Collection Preview', 'scouting-memories-discovery' ); ?></h1>
			<p><?php esc_html_e( 'See the card of any collection as visitors will see it, drafts included. Nothing is changed here.', 'scouting-memories-discovery' ); ?></p>

			<?php if ( ! $nodes ) : ?>
				<p><?php esc_html_e( 'There are no collections yet.', 'scouting-memories-discovery' ); ?></p>
			<?php else : ?>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<label for="smd-preview-choice"><?php esc_html_e( 'Collection', 'scouting-memories-discovery' ); ?></label>
					<select id="smd-preview-choice" name="<?php echo esc_attr( self::CHOICE ); ?>">
						<option value="0"><?php esc_html_e( 'Choose a collection', 'scouting-memories-discovery' ); ?></option>
						<?php foreach ( $this->in_tree_order( $nodes ) as $id => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $chosen, $id ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Show the card', 'scouting-memories-discovery' ), 'primary', '', false ); ?>
				</form>
			<?php endif; ?>

			<?php if ( $chosen ) : ?>
				<h2><?php echo esc_html( $nodes[ $chosen ]['title'] ); ?></h2>
				<p>
					<a class="button" href="<?php echo esc_url( (string) get_edit_post_link( $chosen, 'raw' ) ); ?>"><?php esc_html_e( 'Edit this collection', 'scouting-memories-discovery' ); ?></a>
					<?php if ( 'publish' === $nodes[ $chosen ]['status'] ) : ?>
						<a class="button" href="<?php echo esc_url( (string) get_permalink( $chosen ) ); ?>"><?php esc_html_e( 'Open its page', 'scouting-memories-discovery' ); ?></a>
					<?php else : ?>
						<a class="button" href="<?php echo esc_url( (string) get_preview_post_link( $chosen ) ); ?>"><?php esc_html_e( 'Preview its page', 'scouting-memories-discovery' ); ?></a>
						<?php esc_html_e( 'Not published: visitors do not see it yet.', 'scouting-memories-discovery' ); ?>
					<?php endif; ?>
				</p>
				<?php $this->frame( $chosen, $nodes[ $chosen ]['title'] ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function frame( int $collection_id, string $title ): void {
		printf(
			'<iframe src="%1$s" title="%2$s" loading="lazy" style="width:100%%;max-width:440px;height:560px;border:1px solid #c3c4c7;background:#fff;"></iframe>',
			esc_url( $this->preview->url( $collection_id ) ),
			/* translators: %s: a collection's title. */
			esc_attr( sprintf( __( 'Card preview: %s', 'scouting-memories-discovery' ), $title ) )
		);
	}

	/**
	 * The collections as the tree shows them, each name moved in by its depth.
	 *
	 * @param array<int,array{parent:int,order:int,slug:string,title:string,status:string}> $nodes
	 * @return array<int,string>
	 */
	private function in_tree_order( array $nodes, int $parent = 0, int $depth = 0 ): array {
		$labels = array();
		if ( $depth > count( $nodes ) ) {
			return $labels;
		}
		foreach ( $nodes as $id => $node ) {
			$sits_under = isset( $nodes[ $node['parent'] ] ) ? $node['parent'] : 0;
			if ( $sits_under !== $parent ) {
				continue;
			}
			$status        = get_post_status_object( $node['status'] );
			$labels[ $id ] = str_repeat( '— ', $depth ) . ( '' !== $node['title'] ? $node['title'] : __( '(no title)', 'scouting-memories-discovery' ) )
				. ( 'publish' === $node['status'] ? '' : ' (' . ( $status ? $status->label : $node['status'] ) . ')' );
			$labels       += $this->in_tree_order( $nodes, $id, $depth + 1 );
		}
		return $labels;
	}
}
