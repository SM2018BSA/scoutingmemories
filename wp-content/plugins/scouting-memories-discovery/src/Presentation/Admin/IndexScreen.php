<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Application\Directory\IndexDirectoryService;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scouting Memories > General Index, in the dashboard.
 *
 * One job: say what the public general index page holds right now (one complete list for
 * each kind of name the site has, with how many names and how many of them have memories),
 * with a link to the page itself and to each list. The index keeps nothing of its own, so
 * there is nothing to set and nothing to rebuild. It only reads.
 */
final class IndexScreen {

	public const PAGE = 'smd-index';

	public function __construct(
		private IndexDirectoryService $index,
		private CollectionUrls $urls
	) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
	}

	public function add_page(): void {
		add_submenu_page(
			CollectionPostType::MENU,
			__( 'General Index', 'scouting-memories-discovery' ),
			__( 'General Index', 'scouting-memories-discovery' ),
			'edit_' . CollectionPostType::CAPABILITY_TYPE[1],
			self::PAGE,
			array( $this, 'render' )
		);
	}

	public function render(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return;
		}
		$kinds = $this->index->kinds();
		$total = array_sum( array_column( $kinds, 'total' ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'General Index', 'scouting-memories-discovery' ); ?></h1>
			<p><?php esc_html_e( 'The general index is a public page that holds the complete lists: every council, camp, lodge, state and approved subject on record, and every published collection, by name from A to Z. A visitor can search it by name, choose one kind, and turn its pages.', 'scouting-memories-discovery' ); ?></p>
			<p><?php esc_html_e( 'There is nothing to set. A name with no memory is listed too and says "Nothing saved yet". A draft collection is not listed. A kind the site holds no names of has no list.', 'scouting-memories-discovery' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $this->urls->index() ); ?>"><?php esc_html_e( 'View the general index page', 'scouting-memories-discovery' ); ?></a>
			</p>

			<h2>
				<?php
				/* translators: %s: a number. */
				echo esc_html( sprintf( _n( '%s name in the index now', '%s names in the index now', $total, 'scouting-memories-discovery' ), number_format_i18n( $total ) ) );
				?>
			</h2>

			<?php if ( $kinds ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'List', 'scouting-memories-discovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Names on record', 'scouting-memories-discovery' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Of them, with memories', 'scouting-memories-discovery' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $kinds as $kind => $words ) : ?>
						<tr>
							<td><a href="<?php echo esc_url( $this->urls->index_directory( (string) $kind ) ); ?>"><?php echo esc_html( $words['title'] ); ?></a></td>
							<td><?php echo esc_html( number_format_i18n( $words['total'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( $words['with_memories'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
