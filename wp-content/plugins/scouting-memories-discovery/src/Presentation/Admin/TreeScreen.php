<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Application\Collection\TreeArranger;
use ScoutingMemories\Discovery\Domain\Collection\CollectionType;
use ScoutingMemories\Discovery\Domain\Collection\TreePlan;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionTreeStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scouting Memories > Collection Tree, in the dashboard.
 *
 * One job: show every collection in its place in the tree, let a person who may manage
 * collections move them (up, down, under another, back out), and save the arrangement. The
 * moving is done in the browser by a small Vue 3 screen (admin/, built to assets/admin/);
 * nothing is saved until "Save the tree" is pressed, which sends an ordinary form with a
 * one-time code (nonce). The arrangement is checked again on the server before anything is
 * written, and only each collection's parent and position are ever written.
 */
final class TreeScreen {

	public const PAGE = 'smd-tree';

	private const ACTION = 'smd_save_tree';
	private const FIELD  = 'smd_tree';
	private const HANDLE = 'smd-tree';

	private string $hook = '';

	public function __construct(
		private CollectionTreeStore $store,
		private TreeArranger $arranger
	) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'save' ) );
	}

	public function add_page(): void {
		$this->hook = (string) add_submenu_page(
			CollectionPostType::MENU,
			__( 'Collection Tree', 'scouting-memories-discovery' ),
			__( 'Collection Tree', 'scouting-memories-discovery' ),
			'edit_' . CollectionPostType::CAPABILITY_TYPE[1],
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/** @param string $hook The dashboard page being drawn. */
	public function assets( $hook ): void {
		if ( '' === $this->hook || $hook !== $this->hook ) {
			return;
		}
		$script = SMD_DIR . 'assets/admin/tree.js';
		$style  = SMD_DIR . 'assets/admin/tree.css';
		if ( ! is_file( $script ) ) {
			return;
		}
		wp_enqueue_script( self::HANDLE, plugins_url( 'assets/admin/tree.js', SMD_FILE ), array(), (string) filemtime( $script ), true );
		if ( is_file( $style ) ) {
			wp_enqueue_style( self::HANDLE, plugins_url( 'assets/admin/tree.css', SMD_FILE ), array(), (string) filemtime( $style ) );
		}
		wp_add_inline_script( self::HANDLE, 'window.smdTree = ' . wp_json_encode( $this->data() ) . ';', 'before' );
	}

	public function render(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Collection Tree', 'scouting-memories-discovery' ); ?></h1>
			<?php $this->notice(); ?>
			<p><?php esc_html_e( 'Every collection, in its place. A collection placed under another shows as a card on that collection\'s page. The top level is the Explore page. The order here is the order of the cards.', 'scouting-memories-discovery' ); ?></p>
			<p><?php esc_html_e( 'Move a collection with its buttons, or drag it by its name. Nothing is saved until you press Save the tree.', 'scouting-memories-discovery' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<div id="smd-tree-app" class="smd-tree">
					<noscript><p><?php esc_html_e( 'This page needs JavaScript switched on in your browser. Without it, change a collection\'s place on its own screen: the boxes "Parent" and "Order" under Page Attributes.', 'scouting-memories-discovery' ); ?></p></noscript>
				</div>
			</form>
		</div>
		<?php
	}

	public function save(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You may not manage discovery collections.', 'scouting-memories-discovery' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON; every value in it is checked as a whole number by TreePlan before anything is written.
		$sent = isset( $_POST[ self::FIELD ] ) && is_string( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : '';
		$plan = $this->arranger->save( json_decode( $sent, true ) );

		$answer = $plan->is_ok()
			? array( 'smd_tree_saved' => count( $plan->changes ) )
			: array(
				'smd_tree_error'  => $plan->error,
				'smd_tree_detail' => $plan->detail,
			);
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $answer ) ), SharedMenu::url( self::PAGE ) ) );
		exit;
	}

	/** What happened to the last save, in a sentence, right above the tree. */
	private function notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a result shown back after saving; nothing is changed here.
		$saved  = isset( $_GET['smd_tree_saved'] ) ? absint( $_GET['smd_tree_saved'] ) : null;
		$error  = isset( $_GET['smd_tree_error'] ) && is_string( $_GET['smd_tree_error'] ) ? sanitize_key( $_GET['smd_tree_error'] ) : '';
		$detail = isset( $_GET['smd_tree_detail'] ) && is_string( $_GET['smd_tree_detail'] ) ? sanitize_title( wp_unslash( $_GET['smd_tree_detail'] ) ) : '';
		// phpcs:enable

		if ( '' !== $error ) {
			$messages = array(
				TreePlan::STALE        => __( 'Nothing was saved. A collection was added, deleted or put in the Trash while you were arranging. The tree below is as it is now: arrange it again.', 'scouting-memories-discovery' ),
				TreePlan::LOOP         => __( 'Nothing was saved. A collection cannot sit under itself or under one of the collections inside it.', 'scouting-memories-discovery' ),
				/* translators: %d: a number of levels. */
				TreePlan::TOO_DEEP     => sprintf( __( 'Nothing was saved. Collections can sit at most %d levels deep.', 'scouting-memories-discovery' ), CollectionRepository::MAX_DEPTH ),
				/* translators: %s: an address name. */
				TreePlan::SAME_ADDRESS => sprintf( __( 'Nothing was saved. Two collections in the same place would have the same address name (%s). Change the address name of one of them first.', 'scouting-memories-discovery' ), $detail ),
			);
			$message  = $messages[ $error ] ?? __( 'Nothing was saved. The arrangement could not be read. Please try again.', 'scouting-memories-discovery' );
			ResultMessage::show( $message, false );
			return;
		}
		if ( null !== $saved ) {
			$message = $saved > 0
				/* translators: %s: a number. */
				? sprintf( _n( 'The tree is saved. %s collection changed place.', 'The tree is saved. %s collections changed place.', $saved, 'scouting-memories-discovery' ), number_format_i18n( $saved ) )
				: __( 'Nothing had changed, so nothing was saved.', 'scouting-memories-discovery' );
			ResultMessage::show( $message );
		}
	}

	/**
	 * What the Vue screen is given: the collections and every word it shows.
	 *
	 * @return array<string,mixed>
	 */
	private function data(): array {
		$kinds = array(
			CollectionType::NAVIGATION       => __( 'Group of cards', 'scouting-memories-discovery' ),
			CollectionType::ENTITY_DIRECTORY => __( 'List of lodges, camps or councils', 'scouting-memories-discovery' ),
			CollectionType::TAXONOMY         => __( 'Memories by category or subject', 'scouting-memories-discovery' ),
			CollectionType::TERM_DIRECTORY   => __( 'List of subjects', 'scouting-memories-discovery' ),
			CollectionType::CURATED          => __( 'Memories picked by hand', 'scouting-memories-discovery' ),
		);

		$stored = $this->store->nodes();
		$nodes  = array();
		foreach ( $stored as $id => $node ) {
			$status = get_post_status_object( $node['status'] );
			$kind   = (string) get_post_meta( $id, CollectionMeta::TYPE, true );
			$nodes[] = array(
				'id'      => $id,
				// A parent that is gone (in the Trash) shows the collection at the top level.
				'parent'  => isset( $stored[ $node['parent'] ] ) ? $node['parent'] : 0,
				'title'   => '' !== $node['title'] ? $node['title'] : __( '(no title)', 'scouting-memories-discovery' ),
				'live'    => 'publish' === $node['status'],
				'status'  => $status ? (string) $status->label : $node['status'],
				'kind'    => $kinds[ $kind ] ?? $kinds[ CollectionType::NAVIGATION ],
				'editUrl' => (string) get_edit_post_link( $id, 'raw' ),
			);
		}

		return array(
			'field'    => self::FIELD,
			'maxDepth' => CollectionRepository::MAX_DEPTH,
			'nodes'    => $nodes,
			'text'     => array(
				'empty'      => __( 'There are no collections yet. Add one under Scouting Memories > Discovery Collections.', 'scouting-memories-discovery' ),
				'up'         => __( 'Up', 'scouting-memories-discovery' ),
				'down'       => __( 'Down', 'scouting-memories-discovery' ),
				'in'         => __( 'Move under the one above', 'scouting-memories-discovery' ),
				'out'        => __( 'Move out one level', 'scouting-memories-discovery' ),
				'edit'       => __( 'Edit', 'scouting-memories-discovery' ),
				'save'       => __( 'Save the tree', 'scouting-memories-discovery' ),
				'unsaved'    => __( 'You have moved collections. Press Save the tree to keep the new arrangement.', 'scouting-memories-discovery' ),
				'saved'      => __( 'No changes to save.', 'scouting-memories-discovery' ),
				'undo'       => __( 'Put everything back', 'scouting-memories-discovery' ),
				'dropBefore' => __( 'Drop here to place it before this one', 'scouting-memories-discovery' ),
				'dropInside' => __( 'Drop here to place it under this one', 'scouting-memories-discovery' ),
				'tooDeep'    => __( 'That would be more levels than allowed.', 'scouting-memories-discovery' ),
				'topLevel'   => __( 'Top level (the Explore page)', 'scouting-memories-discovery' ),
				'dropEnd'    => __( 'Drop here to place it last on the top level', 'scouting-memories-discovery' ),
			),
		);
	}
}
