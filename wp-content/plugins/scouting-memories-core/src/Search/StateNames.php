<?php
namespace ScoutingMemories\Core\Search;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The full name of every state term.
 *
 * One job: posts carry their state as a term named by its two-letter code ("NY"), and a few
 * old ones by the state entry's number ("336"). A person types "New York". This gives the
 * full name for each term name, from the same states list the search form's drop-down prints
 * (the states view) and, for the numbered terms, from the state's own entry.
 *
 * The list is kept for a day in a transient: states do not change from one search to the next.
 */
final class StateNames {

	private const TRANSIENT = 'sm_core_state_names';

	/**
	 * Term name => full state name, both as stored (e.g. "NY" => "New York").
	 *
	 * @return array<string,string>
	 */
	public function all(): array {
		$names = get_transient( self::TRANSIENT );
		if ( is_array( $names ) && $names ) {
			return $names;
		}

		$by_code = $this->names_by_code();
		$names   = [];
		$terms   = get_terms( [ 'taxonomy' => 'state', 'hide_empty' => false, 'fields' => 'names' ] );
		foreach ( is_array( $terms ) ? $terms : [] as $term_name ) {
			$term_name = (string) $term_name;
			if ( isset( $by_code[ $term_name ] ) ) {
				$names[ $term_name ] = $by_code[ $term_name ];
			} elseif ( ctype_digit( $term_name ) && class_exists( '\StateEntry' ) ) {
				$name = trim( wp_strip_all_tags( (string) ( new \StateEntry( (int) $term_name ) )->name ) );
				if ( '' !== $name ) {
					$names[ $term_name ] = $name;
				}
			}
		}

		if ( $names ) {
			set_transient( self::TRANSIENT, $names, DAY_IN_SECONDS );
		}
		return $names;
	}

	/**
	 * The states view prints one <option value="NY">New York</option> per state.
	 *
	 * @return array<string,string> Code => full name.
	 */
	private function names_by_code(): array {
		if ( ! class_exists( '\View' ) || ! defined( 'AASTATE_V' ) ) {
			return [];
		}
		$names   = [];
		$options = new \WP_HTML_Tag_Processor( (string) ( new \View( AASTATE_V ) )->show_view() );
		while ( $options->next_tag( 'OPTION' ) ) {
			$code = (string) $options->get_attribute( 'value' );
			if ( '' !== $code && $options->next_token() && '#text' === $options->get_token_type() ) {
				$names[ $code ] = trim( $options->get_modifiable_text() );
			}
		}
		return $names;
	}
}
