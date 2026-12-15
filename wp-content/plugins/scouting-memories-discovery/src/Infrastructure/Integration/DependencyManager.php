<?php
namespace ScoutingMemories\Discovery\Infrastructure\Integration;

use ScoutingMemories\Discovery\Config;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityProvider;
use ScoutingMemories\Discovery\Infrastructure\WordPress\ArchivalCategoryRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What the plugin needs from the rest of the site, and whether it is there.
 *
 * One job: answer "is it available?" for each part the plugin leans on, so every caller can
 * step aside quietly instead of crashing, and the Status screen can show the answers.
 */
final class DependencyManager {

	private EntityProvider $entities;
	private ArchivalCategoryRepository $categories;

	public function __construct( EntityProvider $entities, ArchivalCategoryRepository $categories ) {
		$this->entities   = $entities;
		$this->categories = $categories;
	}

	/** Advanced Custom Fields draws the settings boxes on the collection screen. */
	public function has_acf(): bool {
		return function_exists( 'acf_add_local_field_group' );
	}

	/** The 2026 theme supplies the look (its shared class lists and the memory card). */
	public function has_theme_ui(): bool {
		return class_exists( 'Scouting_Memories_2026_UI' );
	}

	public function has_scouting_forms(): bool {
		return class_exists( '\\ScoutingMemories\\Forms\\Models\\ArchiveRepository' );
	}

	public function has_scouting_core(): bool {
		return defined( 'SM_CORE_VERSION' );
	}

	/**
	 * Every check as a row for the Status screen.
	 *
	 * @return array<int,array{label:string,ok:bool,note:string}>
	 */
	public function report(): array {
		$rows = array(
			array(
				'label' => __( 'Advanced Custom Fields', 'scouting-memories-discovery' ),
				'ok'    => $this->has_acf(),
				'note'  => $this->has_acf()
					? __( 'On. The settings boxes show on each collection.', 'scouting-memories-discovery' )
					: __( 'Off. Saved settings are kept and the pages still work, but the settings boxes are hidden until it is switched on.', 'scouting-memories-discovery' ),
			),
			array(
				'label' => __( 'Scouting Forms (the council, camp and lodge index)', 'scouting-memories-discovery' ),
				'ok'    => $this->has_scouting_forms(),
				'note'  => $this->has_scouting_forms()
					? __( 'On. Lists of lodges, camps and councils can be shown.', 'scouting-memories-discovery' )
					: __( 'Off. Lists of lodges, camps and councils show a "being prepared" note; other collections still work.', 'scouting-memories-discovery' ),
			),
			array(
				'label' => __( 'Scouting Memories Core', 'scouting-memories-discovery' ),
				'ok'    => $this->has_scouting_core(),
				'note'  => $this->has_scouting_core()
					? __( 'On.', 'scouting-memories-discovery' )
					: __( 'Off. The pages still work.', 'scouting-memories-discovery' ),
			),
			array(
				'label' => __( 'Scouting Memories 2026 theme', 'scouting-memories-discovery' ),
				'ok'    => $this->has_theme_ui(),
				'note'  => $this->has_theme_ui()
					? __( 'On. The pages use the theme\'s look and its memory card.', 'scouting-memories-discovery' )
					: __( 'Off. The pages show plain, unstyled lists.', 'scouting-memories-discovery' ),
			),
		);

		foreach ( Config::entity_types() as $type => $words ) {
			$ok     = $this->entities->supports( (string) $type );
			$rows[] = array(
				/* translators: %s: lodges, camps or councils. */
				'label' => sprintf( __( 'List of %s', 'scouting-memories-discovery' ), $words['many'] ),
				'ok'    => $ok,
				'note'  => $ok
					/* translators: 1: number of records, 2: lodges, camps or councils. */
					? sprintf( __( '%1$s %2$s in the index.', 'scouting-memories-discovery' ), number_format_i18n( count( $this->entities->all( (string) $type ) ) ), $words['many'] )
					: __( 'Not available on this site.', 'scouting-memories-discovery' ),
			);
		}

		$missing = $this->categories->missing();
		$rows[]  = array(
			'label' => __( 'The six archival categories', 'scouting-memories-discovery' ),
			'ok'    => ! $missing,
			'note'  => $missing
				/* translators: %s: category slugs. */
				? sprintf( __( 'Not found on this site: %s. Their cards are left out.', 'scouting-memories-discovery' ), implode( ', ', $missing ) )
				: __( 'All six found.', 'scouting-memories-discovery' ),
		);

		return $rows;
	}
}
