<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each line of an indexing list carries how many memories it holds.
 *
 * One job: add `data-count="12"` to every `<option>` of a list of states, councils, lodges or
 * camps. The lists themselves are built where they always were (a stored list for the states,
 * the site's own code for the others); whoever hands one out passes it through the filter
 * `sm_core_indexing_options` with the kind of list, and gets it back with the numbers on it.
 * The search form's script shows the number after the name.
 *
 * Nothing stored is changed and no line is added, removed or reordered.
 */
final class CountedOptions {

	/** The filter a list of options is passed through: the HTML, then state, council, lodge or camp. */
	public const FILTER = 'sm_core_indexing_options';

	private IndexingCounts $counts;

	public function __construct( IndexingCounts $counts ) {
		$this->counts = $counts;
	}

	public function register(): void {
		add_filter( self::FILTER, [ $this, 'add' ], 10, 2 );
	}

	/**
	 * @param string $options_html `<option>` elements, as HTML.
	 * @param string $taxonomy     state, council, lodge or camp.
	 * @return string
	 */
	public function add( $options_html, $taxonomy = '' ) {
		if ( ! is_string( $options_html ) || ! is_string( $taxonomy ) || false === stripos( $options_html, '<option' ) ) {
			return $options_html;
		}
		$tags = new \WP_HTML_Tag_Processor( $options_html );
		while ( $tags->next_tag( 'OPTION' ) ) {
			$value = $tags->get_attribute( 'value' );
			if ( is_string( $value ) && '' !== $value ) {
				$tags->set_attribute( 'data-count', (string) $this->counts->count_for( $taxonomy, $value ) );
			}
		}
		return $tags->get_updated_html();
	}
}
