<?php
namespace ScoutingMemories\Taxonomy\Presentation\Admin;

use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page "Taxonomy Manager".
 *
 * One job: show the approved subjects as a tree, each with how many memories are filed
 * under it. It only shows; subjects are made and changed on Historical Dictionaries.
 */
final class SubjectTreePage {

	public function __construct( private Services $services ) {}

	public function render(): void {
		$entries  = $this->services->entries()->find_all( array( 'status' => Entry::APPROVED ) );
		$children = array();
		foreach ( $entries as $entry ) {
			$children[ $entry->parent_entry_key ][] = $entry;
		}

		echo '<div class="wrap smt-page"><h1>Taxonomy Manager</h1>';
		echo '<p>These are the approved subjects (the taxonomy <code>sm_subject</code>). The number is how many memories are filed under each one. A subject is added, renamed or moved on <a href="' . esc_url( admin_url( 'admin.php?page=smt-dictionaries' ) ) . '">Historical Dictionaries</a>.</p>';
		if ( ! $entries ) {
			echo '<p><em>No subject is approved yet.</em></p></div>';
			return;
		}
		$this->branch( '', $children );
		echo '</div>';
	}

	/** @param array<string,Entry[]> $children */
	private function branch( string $parent_key, array $children ): void {
		if ( empty( $children[ $parent_key ] ) ) {
			return;
		}
		echo '<ul class="smt-tree">';
		foreach ( $children[ $parent_key ] as $entry ) {
			printf(
				'<li><strong>%s</strong> <code>%s</code> — %s',
				esc_html( $entry->canonical_name ),
				esc_html( $entry->entry_key ),
				esc_html( self::memories( (int) $this->services->taxonomy()->link_count( $entry->term_id ) ) )
			);
			$this->branch( $entry->entry_key, $children );
			echo '</li>';
		}
		echo '</ul>';
	}

	/** "1 memory", "3 memories". */
	private static function memories( int $count ): string {
		return 1 === $count ? '1 memory' : $count . ' memories';
	}
}
