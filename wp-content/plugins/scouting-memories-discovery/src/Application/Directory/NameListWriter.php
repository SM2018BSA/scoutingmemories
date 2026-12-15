<?php
namespace ScoutingMemories\Discovery\Application\Directory;

use ScoutingMemories\Discovery\Application\Collection\CardFactory;
use ScoutingMemories\Discovery\Application\Navigation\LandingPage;
use ScoutingMemories\Discovery\Domain\HistoricalEntity\EntityDirectoryPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes a list of names onto a page: the names as cards, what is said when the list is
 * empty, and the line about the names with nothing saved yet.
 *
 * One job, shared by the pages that list names (a group's names, an A to Z list, the answer
 * to a search inside a collection).
 */
final class NameListWriter {

	public function __construct( private CardFactory $cards ) {}

	/**
	 * @param string                  $place    "in Texas", or '' for a list not kept to one group.
	 * @param callable|null           $small    Given a name: the words for the small line of its card (its state).
	 */
	public function write( LandingPage $page, EntityDirectoryPage $list, string $place, ?callable $small = null ): void {
		$collection = $page->collection;
		$words      = (array) $page->entity_words;
		$where      = '' !== $place ? ' ' . $place : '';
		$searched   = '' !== $list->search;
		$hides      = ! $collection->show_when_empty;

		$page->directory       = $list;
		$page->list_with_empty = $hides && $list->with_empty;
		foreach ( $list->items as $entity ) {
			$page->entity_cards[] = $this->cards->for_entity( $collection->id, $entity, $small ? (string) $small( $entity ) : '' );
		}

		if ( ! $list->items ) {
			if ( $searched ) {
				$page->list_empty = $list->left_out() > 0
					/* translators: 1: lodge, camp or council, 2: " in Texas" or nothing, 3: the words typed. */
					? sprintf( __( 'No %1$s with memories%2$s matches “%3$s”.', 'scouting-memories-discovery' ), $words['one'], $where, $list->search )
					/* translators: 1: lodge, camp or council, 2: " in Texas" or nothing, 3: the words typed. */
					: sprintf( __( 'No %1$s%2$s matches “%3$s”. Try fewer letters.', 'scouting-memories-discovery' ), $words['one'], $where, $list->search );
			} else {
				$page->list_empty = $list->left_out() > 0
					/* translators: 1: lodge, camp or council, 2: " in Texas" or nothing. */
					? sprintf( __( 'No %1$s%2$s has a memory yet.', 'scouting-memories-discovery' ), $words['one'], $where )
					/* translators: 1: lodge, camp or council, 2: " in Texas" or nothing. */
					: sprintf( __( 'No %1$s%2$s is listed here.', 'scouting-memories-discovery' ), $words['one'], $where );
			}
		}

		// Every one is listed whatever the visitor chose: there is nothing to offer.
		if ( ! $hides ) {
			return;
		}
		$count = $list->without;
		$kept  = '' !== $list->search ? array( 'smd_q' => rawurlencode( $list->search ) ) : array();

		if ( $list->with_empty ) {
			$page->more_line = $count > 0
				? sprintf(
					/* translators: %s: for example "118 councils in Texas". */
					_n( '%s has nothing saved yet and is shown too.', '%s have nothing saved yet and are shown too.', $count, 'scouting-memories-discovery' ),
					$this->subject( $count, $words, false, $searched, $where )
				)
				/* translators: %s: lodges, camps or councils. */
				: sprintf( __( 'The %s with nothing saved yet are shown too.', 'scouting-memories-discovery' ), $words['many'] );
			$page->more_link = 1 === $count ? __( 'Leave it out', 'scouting-memories-discovery' ) : __( 'Leave them out', 'scouting-memories-discovery' );
			$page->more_url  = add_query_arg( $kept, $page->url );
			return;
		}
		if ( $count < 1 ) {
			return;
		}
		$more            = (bool) $list->items;
		$page->more_line = sprintf(
			/* translators: %s: for example "118 more councils in Texas". */
			_n( '%s has nothing saved yet.', '%s have nothing saved yet.', $count, 'scouting-memories-discovery' ),
			$this->subject( $count, $words, $more, $searched, $where )
		);
		if ( $more ) {
			$page->more_link = 1 === $count ? __( 'Show it too', 'scouting-memories-discovery' ) : __( 'Show them too', 'scouting-memories-discovery' );
		} else {
			$page->more_link = 1 === $count ? __( 'Show it', 'scouting-memories-discovery' ) : __( 'Show them', 'scouting-memories-discovery' );
		}
		$page->more_url = add_query_arg( array_merge( $kept, array( 'smd_all' => '1' ) ), $page->url );
	}

	/**
	 * "118 more councils in Texas", "5 councils that match", "1 more camp that matches".
	 *
	 * @param array{one:string,many:string} $words
	 */
	private function subject( int $count, array $words, bool $more, bool $searched, string $where ): string {
		$counted = $more
			/* translators: 1: a number, 2: lodge(s), camp(s) or council(s). */
			? sprintf( __( '%1$s more %2$s', 'scouting-memories-discovery' ), number_format_i18n( $count ), 1 === $count ? $words['one'] : $words['many'] )
			: $this->cards->counted( $count, $words );
		if ( $searched ) {
			/* translators: %s: for example "5 more councils". */
			return sprintf( _n( '%s that matches', '%s that match', $count, 'scouting-memories-discovery' ), $counted );
		}
		return $counted . $where;
	}
}
