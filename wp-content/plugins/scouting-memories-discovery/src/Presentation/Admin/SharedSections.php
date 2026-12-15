<?php
namespace ScoutingMemories\Discovery\Presentation\Admin;

use ScoutingMemories\Discovery\Infrastructure\Integration\ContractHooks;
use ScoutingMemories\Discovery\Infrastructure\Integration\DependencyManager;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionCapabilities;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionPostType;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionRepository;
use ScoutingMemories\Discovery\Infrastructure\WordPress\CollectionUrls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What this plugin prints on two shared pages of the Scouting Memories menu:
 *
 *   Dashboard ...... a card: how many collections there are, and where to go
 *   Diagnostics .... whether each part the plugin leans on is there
 *
 * One job: print those two, each only for a person who may manage collections. It changes
 * nothing. (Collections are made by a person on the collection screen, or as drafts from a
 * recommendation; no button makes a ready set of them.)
 */
final class SharedSections {

	public function __construct(
		private DependencyManager $dependencies,
		private CollectionRepository $collections,
		private CollectionUrls $urls
	) {}

	public function register(): void {
		add_action( 'sm_hds_dashboard', array( $this, 'dashboard_card' ) );
		add_action( 'sm_hds_diagnostics', array( $this, 'diagnostics' ) );
	}

	public function dashboard_card(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return;
		}
		$published = count( $this->collections->all( array( 'publish' ) ) );
		$waiting   = count( $this->collections->all( array( 'draft', 'pending', 'future', 'private' ) ) );
		?>
		<div class="card">
			<h2 class="title"><?php esc_html_e( 'Discovery', 'scouting-memories-discovery' ); ?></h2>
			<p><?php esc_html_e( 'The cards and collections visitors use on the Explore page.', 'scouting-memories-discovery' ); ?></p>
			<p>
				<?php
				/* translators: 1: number of published collections, 2: number of collections not published yet. */
				echo esc_html( sprintf( __( 'Published collections: %1$s. Not published yet: %2$s.', 'scouting-memories-discovery' ), number_format_i18n( $published ), number_format_i18n( $waiting ) ) );
				?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . CollectionPostType::NAME ) ); ?>"><?php esc_html_e( 'Discovery Collections', 'scouting-memories-discovery' ); ?></a>
				<a class="button" href="<?php echo esc_url( SharedMenu::url( TreeScreen::PAGE ) ); ?>"><?php esc_html_e( 'Collection Tree', 'scouting-memories-discovery' ); ?></a>
				<a class="button" href="<?php echo esc_url( $this->urls->explore() ); ?>"><?php esc_html_e( 'View the Explore page', 'scouting-memories-discovery' ); ?></a>
			</p>
		</div>
		<?php
	}

	public function diagnostics(): void {
		if ( ! CollectionCapabilities::current_user_can_manage() ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Discovery', 'scouting-memories-discovery' ); ?></h2>
		<p><?php esc_html_e( 'Scouting Memories Discovery only reads the memories, the categories, the subjects and the council, camp and lodge index. It never changes them. What it adds are the collections you make.', 'scouting-memories-discovery' ); ?></p>

		<table class="widefat striped" role="presentation">
			<tbody>
			<?php foreach ( array_merge( $this->dependencies->report(), $this->version_rows() ) as $row ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $row['label'] ); ?></strong></td>
					<td><?php echo $row['ok'] ? esc_html__( 'Ready', 'scouting-memories-discovery' ) : esc_html__( 'Not available', 'scouting-memories-discovery' ); ?></td>
					<td><?php echo esc_html( $row['note'] ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * The plugin's version, the shared contract it follows, and what the other Scouting
	 * Memories plugins say they follow (first numbers must match).
	 *
	 * @return array<int,array{label:string,ok:bool,note:string}>
	 */
	private function version_rows(): array {
		$rows = array(
			array(
				'label' => __( 'Scouting Memories Discovery', 'scouting-memories-discovery' ),
				'ok'    => true,
				/* translators: 1: plugin version, 2: contract version. */
				'note'  => sprintf( __( 'Version %1$s. Follows the shared contract version %2$s.', 'scouting-memories-discovery' ), SMD_VERSION, SMD_CONTRACT ),
			),
		);

		$versions = apply_filters( 'sm_hds_contract_versions', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the shared contract's filter.
		foreach ( is_array( $versions ) ? $versions : array() as $slug => $version ) {
			if ( ContractHooks::SLUG === $slug || ! is_string( $slug ) || ! is_string( $version ) ) {
				continue;
			}
			$fits   = (int) $version === (int) SMD_CONTRACT;
			$rows[] = array(
				'label' => $this->plain_name( $slug ),
				'ok'    => $fits,
				'note'  => $fits
					/* translators: %s: contract version. */
					? sprintf( __( 'On. Follows the shared contract version %s.', 'scouting-memories-discovery' ), $version )
					/* translators: %s: contract version. */
					: sprintf( __( 'On, but it follows contract version %s, which does not fit this plugin. What the two share is left off; everything else works.', 'scouting-memories-discovery' ), $version ),
			);
		}
		return $rows;
	}

	/**
	 * A plugin's name as a person knows it. The shared contract names plugins by their folder;
	 * a folder this plugin has not heard of is shown as words made from it.
	 */
	private function plain_name( string $slug ): string {
		$known = array(
			'scouting-memories-analysis' => __( 'Scouting Memories Analysis', 'scouting-memories-discovery' ),
			'scouting-memories-taxonomy' => __( 'Scouting Memories Taxonomy', 'scouting-memories-discovery' ),
		);
		return $known[ $slug ] ?? ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
	}
}
