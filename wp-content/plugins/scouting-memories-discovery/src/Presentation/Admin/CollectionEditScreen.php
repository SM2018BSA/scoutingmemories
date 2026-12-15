<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Domain\Text\PlainText;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionMeta;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words on a collection's own edit screen and on the list of collections.
 *
 * One job: say in plain words what WordPress's own parts mean for a collection. The title is
 * the card title, the short text is the card text, the big box is the text at the top of the
 * collection's page, and every answer after a press of a button speaks of a collection, not
 * of a "post". It saves nothing itself: WordPress saves the title, the texts and the state
 * exactly as it does for any post.
 */
final class CollectionEditScreen {

	public function register(): void {
		add_action( 'add_meta_boxes_' . CollectionPostType::NAME, array( $this, 'boxes' ) );
		add_filter( 'enter_title_here', array( $this, 'title_hint' ), 10, 2 );
		add_action( 'edit_form_after_title', array( $this, 'texts' ) );
		add_filter( 'post_updated_messages', array( $this, 'messages' ) );
		add_filter( 'bulk_post_updated_messages', array( $this, 'list_messages' ), 10, 2 );
		add_action( 'edit_form_top', array( $this, 'answer' ) );
		add_action( 'edit_form_top', array( $this, 'reminder' ), 11 );
		add_action( 'admin_notices', array( $this, 'list_answer' ) );
		add_filter( 'page_attributes_dropdown_pages_args', array( $this, 'parents_offered' ), 10, 2 );
		add_filter( 'quick_edit_dropdown_pages_args', array( $this, 'parents_offered_in_list' ) );
	}

	/**
	 * "Parent" offers every collection that is not in the Trash, drafts too: a card is often
	 * placed under a collection that is still being prepared.
	 *
	 * @param array<string,mixed> $query
	 * @param \WP_Post            $post
	 * @return array<string,mixed>
	 */
	public function parents_offered( $query, $post ) {
		if ( $post instanceof \WP_Post && CollectionPostType::NAME === $post->post_type ) {
			$query['post_status'] = array( 'publish', 'draft', 'pending', 'future', 'private' );
		}
		return $query;
	}

	/**
	 * The same for "Parent" in Quick Edit on the list of collections.
	 *
	 * @param array<string,mixed> $query
	 * @return array<string,mixed>
	 */
	public function parents_offered_in_list( $query ) {
		if ( CollectionPostType::NAME === ( $query['post_type'] ?? '' ) ) {
			$query['post_status'] = array( 'publish', 'draft', 'pending', 'future', 'private' );
		}
		return $query;
	}

	/** WordPress's own "Excerpt" box goes: the card text is asked for right under the title. */
	public function boxes(): void {
		remove_meta_box( 'postexcerpt', CollectionPostType::NAME, 'normal' );
	}

	/**
	 * @param string   $hint
	 * @param \WP_Post $post
	 */
	public function title_hint( $hint, $post ) {
		return $post instanceof \WP_Post && CollectionPostType::NAME === $post->post_type
			? __( 'Card title', 'scouting-memories-discovery' )
			: $hint;
	}

	/**
	 * Under the title: the card text, then the heading of the big box.
	 *
	 * @param \WP_Post $post
	 */
	public function texts( $post ): void {
		if ( ! $post instanceof \WP_Post || CollectionPostType::NAME !== $post->post_type ) {
			return;
		}
		// The field is named "excerpt": WordPress itself saves it as the collection's short text.
		?>
		<h2 style="margin:16px 0 0;padding:0;"><label for="excerpt"><?php esc_html_e( 'Card text', 'scouting-memories-discovery' ); ?></label></h2>
		<p style="margin:4px 0 8px;"><?php esc_html_e( 'Optional. A sentence or two, shown on the card under its title.', 'scouting-memories-discovery' ); ?></p>
		<textarea rows="2" cols="40" name="excerpt" id="excerpt" style="width:100%;"><?php echo esc_textarea( PlainText::lines( $post->post_excerpt ) ); ?></textarea>

		<h2 style="margin:16px 0 0;padding:0;"><?php esc_html_e( 'Text at the top of its page', 'scouting-memories-discovery' ); ?></h2>
		<p style="margin:4px 0 8px;"><?php esc_html_e( 'Optional. Shown above the cards or the list when a visitor opens this collection.', 'scouting-memories-discovery' ); ?></p>
		<?php
	}

	/**
	 * What the edit screen says after a save.
	 *
	 * @param array<string,array<int,string|false>> $messages
	 * @return array<string,array<int,string|false>>
	 */
	public function messages( $messages ) {
		$messages[ CollectionPostType::NAME ] = array(
			0  => '',
			1  => __( 'The collection is saved.', 'scouting-memories-discovery' ),
			2  => __( 'The collection is saved.', 'scouting-memories-discovery' ),
			3  => __( 'The collection is saved.', 'scouting-memories-discovery' ),
			4  => __( 'The collection is saved.', 'scouting-memories-discovery' ),
			5  => __( 'The collection is back as it was at an earlier time.', 'scouting-memories-discovery' ),
			6  => __( 'The collection is published. Visitors can see it now.', 'scouting-memories-discovery' ),
			7  => __( 'The collection is saved.', 'scouting-memories-discovery' ),
			8  => __( 'The collection is waiting for review. Visitors do not see it.', 'scouting-memories-discovery' ),
			9  => __( 'The collection will be published at the time you set. Until then visitors do not see it.', 'scouting-memories-discovery' ),
			10 => __( 'The draft is saved. Visitors do not see it.', 'scouting-memories-discovery' ),
		);
		return $messages;
	}

	/**
	 * What the list of collections says after a press of Trash, Restore or Delete.
	 *
	 * @param array<string,array<string,string>> $messages
	 * @param array<string,int>                  $counts
	 * @return array<string,array<string,string>>
	 */
	public function list_messages( $messages, $counts ) {
		$counts = wp_parse_args( (array) $counts, array_fill_keys( array( 'updated', 'locked', 'deleted', 'trashed', 'untrashed' ), 0 ) );

		$messages[ CollectionPostType::NAME ] = array(
			/* translators: %s: a number. */
			'updated'   => _n( '%s collection is saved.', '%s collections are saved.', (int) $counts['updated'], 'scouting-memories-discovery' ),
			/* translators: %s: a number. */
			'locked'    => _n( '%s collection was not changed: somebody else is working on it.', '%s collections were not changed: somebody else is working on them.', (int) $counts['locked'], 'scouting-memories-discovery' ),
			/* translators: %s: a number. */
			'deleted'   => _n( '%s collection is deleted for good.', '%s collections are deleted for good.', (int) $counts['deleted'], 'scouting-memories-discovery' ),
			/* translators: %s: a number. */
			'trashed'   => _n( '%s collection is in the Trash. Visitors no longer see it.', '%s collections are in the Trash. Visitors no longer see them.', (int) $counts['trashed'], 'scouting-memories-discovery' ),
			/* translators: %s: a number. */
			'untrashed' => _n( '%s collection is back from the Trash, as a draft.', '%s collections are back from the Trash, as drafts.', (int) $counts['untrashed'], 'scouting-memories-discovery' ),
		);
		return $messages;
	}

	/**
	 * The answer to Save draft, Publish and Update, printed so that it stays on the page
	 * (see ResultMessage), with a link to the collection's page.
	 *
	 * @param \WP_Post $post
	 */
	public function answer( $post ): void {
		if ( ! $post instanceof \WP_Post || CollectionPostType::NAME !== $post->post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress's own "which message" number; nothing is changed.
		$number   = isset( $_GET['message'] ) && is_scalar( $_GET['message'] ) ? absint( $_GET['message'] ) : 0;
		$messages = $this->messages( array() )[ CollectionPostType::NAME ];
		if ( $number < 1 || empty( $messages[ $number ] ) ) {
			return;
		}
		$published = 'publish' === $post->post_status;
		ResultMessage::show(
			(string) $messages[ $number ],
			true,
			$published ? (string) get_permalink( $post ) : (string) get_preview_post_link( $post ),
			$published ? __( 'Open its page', 'scouting-memories-discovery' ) : __( 'Preview its page', 'scouting-memories-discovery' )
		);
	}

	/**
	 * On a draft that was made from a recommendation: a line that asks the person to read the
	 * card before publishing it. Its title and its text were written by a program, and
	 * visitors will read them as they stand. The line goes once the draft is published.
	 *
	 * @param \WP_Post $post
	 */
	public function reminder( $post ): void {
		if ( ! $post instanceof \WP_Post || CollectionPostType::NAME !== $post->post_type || 'draft' !== $post->post_status ) {
			return;
		}
		if ( '1' !== (string) get_post_meta( $post->ID, CollectionMeta::FROM_RECOMMENDATION, true ) ) {
			return;
		}
		// A <section>, like ResultMessage: a <div class="notice"> would be swept out of sight.
		printf(
			'<section class="notice notice-warning inline smd-reminder" role="note"><p>%s</p></section>',
			esc_html( self::reminder_words() )
		);
	}

	/** The words of that line (the guide page uses the same words). */
	public static function reminder_words(): string {
		return __( 'This draft was made from a recommendation. Read the card title and the card text before you publish it: visitors will read them exactly as they are written here.', 'scouting-memories-discovery' );
	}

	/** The answer to Trash, Restore and Delete on the list of collections, printed so that it stays on the page. */
	public function list_answer(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . CollectionPostType::NAME !== $screen->id ) {
			return;
		}
		$counts = array();
		foreach ( array( 'updated', 'locked', 'deleted', 'trashed', 'untrashed' ) as $what ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress's own counts of what was just done; nothing is changed.
			$counts[ $what ] = isset( $_REQUEST[ $what ] ) && is_scalar( $_REQUEST[ $what ] ) ? absint( $_REQUEST[ $what ] ) : 0;
		}
		$messages = $this->list_messages( array(), $counts )[ CollectionPostType::NAME ];
		foreach ( $counts as $what => $count ) {
			if ( $count > 0 ) {
				ResultMessage::show( sprintf( $messages[ $what ], number_format_i18n( $count ) ) );
			}
		}
	}
}
