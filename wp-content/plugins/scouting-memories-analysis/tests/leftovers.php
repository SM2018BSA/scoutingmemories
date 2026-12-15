<?php
/**
 * Removes the test data that the two hand-off tests of this plugin make in the other two
 * plugins' data, so that neither test leaves anything behind:
 *   draft collections with the title   "SMA test: Jamboree"       (tests/discovery-handoff.php)
 *   the candidate dictionary entry     sma-test-jamboree          (tests/taxonomy-handoff.php)
 *   with its names and words, and every version of its draft rule
 *                                      sma-test-jamboree/title-or-subject
 *
 * and what the sending click-through (tests/clicks-send.mjs) made by pressing Approve, Send
 * and "Create draft discovery collection" as a test user: the candidate entries, their draft
 * rules and the draft collections that it names.
 *
 * One job: remove exactly that, and nothing else.
 *
 * Both hand-off tests call it at their end. Run alone (from the site's folder) it says what
 * is there; with the word "yes" it removes it:
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/leftovers.php
 *   ddev wp eval-file wp-content/plugins/scouting-memories-analysis/tests/leftovers.php yes
 *
 * The sending click-through calls it with the word "clicks", the moment it began (UTC), the
 * keys of the entries and the numbers of the collections it made (a comma between them, a
 * dash for none), and "yes" to remove them:
 *   ddev wp eval-file .../tests/leftovers.php clicks 2026-12-08T11:00:00 uniforms,camps 123 yes
 * It prints one line of JSON: what it removed and what it left alone, with the reason.
 *
 * THIS IS THE ONE FILE OF THIS PLUGIN THAT NAMES TABLES OF THE TAXONOMY PLUGIN. The shared
 * contract has no method to take a proposed entry or rule back, and the Taxonomy plugin has
 * no page or address for it, so a test that wants to clean up has no other way. The plugin
 * itself (everything under src/) never does this.
 *
 * What keeps it narrow:
 *   - it works only on a test site on this PC (an address ending in ".ddev.site");
 *   - a collection is removed only when it is a collection, is not published, and has
 *     exactly the test title; it is removed the way WordPress removes any post;
 *   - a dictionary entry is removed only when its key begins "sma-test-", it is a candidate,
 *     no other entry sits inside it, no result names it, and every rule of it has a key that
 *     begins "sma-test-" too. If any of that is not so, nothing of the entry is removed and
 *     the answer says why;
 *   - what the click-through made is removed only when a test user (a login that begins
 *     "smtest_") made it at or after the moment the click-through began: an entry only when
 *     it is still a candidate, no result names it, nothing sits inside it that is not removed
 *     with it, and every rule of it is a draft that a test user made in that time; a
 *     collection only when it is a collection and still a draft.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'sma_leftovers_allowed' ) ) {

	/** The beginning of every key and title this file may remove. */
	define( 'SMA_LEFTOVER_KEY', 'sma-test-' );
	define( 'SMA_LEFTOVER_TITLE', 'SMA test: Jamboree' );
	define( 'SMA_LEFTOVER_ENTRY', 'sma-test-jamboree' );

	/** Only on a test site on this PC. */
	function sma_leftovers_allowed(): bool {
		return '.ddev.site' === substr( (string) wp_parse_url( home_url(), PHP_URL_HOST ), -10 );
	}

	/**
	 * The collections with the test title, whatever their state: number => state.
	 *
	 * @return array<int,string>
	 */
	function sma_leftover_collections(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type = 'sm_collection' AND post_title = %s ORDER BY ID", SMA_LEFTOVER_TITLE ), ARRAY_A );
		return array_map( 'strval', array_column( $rows, 'post_status', 'ID' ) );
	}

	/**
	 * Removes the test collections that are not published.
	 *
	 * @return array{removed:int[],kept:string[]}
	 */
	function sma_remove_leftover_collections(): array {
		$answer = array(
			'removed' => array(),
			'kept'    => array(),
		);
		if ( ! sma_leftovers_allowed() ) {
			$answer['kept'][] = 'This is not a test site on this PC, so no collection was removed.';
			return $answer;
		}
		foreach ( sma_leftover_collections() as $id => $status ) {
			$post = get_post( (int) $id );
			if ( ! $post instanceof WP_Post || 'sm_collection' !== $post->post_type || SMA_LEFTOVER_TITLE !== $post->post_title ) {
				continue;
			}
			if ( 'publish' === $status ) {
				$answer['kept'][] = 'Collection ' . (int) $id . ' is published, so it was left alone.';
				continue;
			}
			if ( wp_delete_post( (int) $id, true ) ) {
				$answer['removed'][] = (int) $id;
			} else {
				$answer['kept'][] = 'WordPress did not remove collection ' . (int) $id . '.';
			}
		}
		return $answer;
	}

	/**
	 * What the dictionary holds of the test entry: the entry, its names and words, the
	 * versions of its rules.
	 *
	 * @return array{entry_id:int,status:string,words:int,rule_versions:int,rule_keys:string[],inside:int,results:int}
	 */
	function sma_leftover_dictionary(): array {
		global $wpdb;
		$found = array(
			'entry_id'      => 0,
			'status'        => '',
			'words'         => 0,
			'rule_versions' => 0,
			'rule_keys'     => array(),
			'inside'        => 0,
			'results'       => 0,
		);
		$p     = $wpdb->prefix . 'smt_';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $p . 'entries' !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p . 'entries' ) ) ) ) {
			return $found;
		}
		$entry = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$p}entries WHERE entry_key = %s", SMA_LEFTOVER_ENTRY ), ARRAY_A );
		if ( ! $entry ) {
			return $found;
		}
		$id                     = (int) $entry['id'];
		$found['entry_id']      = $id;
		$found['status']        = (string) $entry['status'];
		$found['words']         = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}entry_terms WHERE entry_id = %d", $id ) );
		$found['rule_versions'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}rules WHERE entry_id = %d", $id ) );
		$found['rule_keys']     = array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT rule_key FROM {$p}rules WHERE entry_id = %d ORDER BY rule_key", $id ) ) );
		$found['inside']        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}entries WHERE parent_id = %d", $id ) );
		$found['results']       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}results WHERE entry_id = %d", $id ) );
		// phpcs:enable
		return $found;
	}

	/**
	 * Removes the test entry with its names and words and every version of its rules.
	 *
	 * @return array{entries:int,words:int,rule_versions:int,kept:string}
	 */
	function sma_remove_leftover_dictionary(): array {
		global $wpdb;
		$answer = array(
			'entries'       => 0,
			'words'         => 0,
			'rule_versions' => 0,
			'kept'          => '',
		);
		$found  = sma_leftover_dictionary();
		if ( 0 === $found['entry_id'] ) {
			return $answer;
		}
		$foreign = array_filter( $found['rule_keys'], static fn( string $key ): bool => 0 !== strpos( $key, SMA_LEFTOVER_KEY ) );
		if ( ! sma_leftovers_allowed() ) {
			$answer['kept'] = 'This is not a test site on this PC, so the test entry was left in the dictionary.';
		} elseif ( 0 !== strpos( SMA_LEFTOVER_ENTRY, SMA_LEFTOVER_KEY ) || 'candidate' !== $found['status'] ) {
			$answer['kept'] = 'The test entry is "' . $found['status'] . '", not a candidate, so it was left alone.';
		} elseif ( $found['inside'] > 0 || $found['results'] > 0 || $foreign ) {
			$answer['kept'] = 'Something else uses the test entry (' . $found['inside'] . ' entries inside it, ' . $found['results'] . ' results, ' . count( $foreign ) . ' rules that are not test rules), so it was left alone.';
		}
		if ( '' !== $answer['kept'] ) {
			return $answer;
		}
		$p  = $wpdb->prefix . 'smt_';
		$id = $found['entry_id'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$answer['rule_versions'] = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}rules WHERE entry_id = %d AND rule_key LIKE %s", $id, $wpdb->esc_like( SMA_LEFTOVER_KEY ) . '%' ) );
		$answer['words']         = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}entry_terms WHERE entry_id = %d", $id ) );
		$answer['entries']       = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}entries WHERE id = %d AND entry_key = %s AND status = 'candidate'", $id, SMA_LEFTOVER_ENTRY ) );
		// phpcs:enable
		return $answer;
	}

	/** What is there of this plugin's test data, in one sentence. */
	function sma_leftovers_in_words(): string {
		$collections = sma_leftover_collections();
		$dictionary  = sma_leftover_dictionary();
		$parts       = array();
		foreach ( $collections as $id => $status ) {
			$parts[] = 'collection ' . (int) $id . ' (' . $status . ')';
		}
		if ( $dictionary['entry_id'] > 0 ) {
			$parts[] = 'dictionary entry ' . SMA_LEFTOVER_ENTRY . ' (' . $dictionary['status'] . ', ' . $dictionary['words'] . ' names and words, ' . $dictionary['rule_versions'] . ' rule versions)';
		}
		return $parts ? implode( '; ', $parts ) : 'nothing';
	}
}

if ( ! function_exists( 'sma_clicked' ) ) {

	/**
	 * The numbers of the test users (logins that begin "smtest_").
	 *
	 * @return int[]
	 */
	function sma_test_user_ids(): array {
		return array_map( 'intval', (array) get_users( array( 'search' => 'smtest_*', 'search_columns' => array( 'user_login' ), 'fields' => 'ID' ) ) );
	}

	/**
	 * When a post was made, in UTC. WordPress keeps no UTC date for a draft (it writes
	 * zeros), so a draft's is worked out from the date in the site's own time.
	 */
	function sma_made_at( WP_Post $post ): string {
		return '0000-00-00 00:00:00' === (string) $post->post_date_gmt ? (string) get_gmt_from_date( $post->post_date ) : (string) $post->post_date_gmt;
	}

	/**
	 * What a sending click-through made, and whether each piece may be removed.
	 *
	 * @param string   $since          The moment the click-through began, "Y-m-d H:i:s" (UTC).
	 * @param string[] $entry_keys     The keys of the entries it made.
	 * @param int[]    $collection_ids The numbers of the collections it made.
	 * @return array{entries:array<string,array<string,mixed>>,collections:array<int,array<string,mixed>>}
	 *         Each with 'there' (bool), 'why_kept' ('' when it may be removed) and, for an
	 *         entry, its id, names and words, rule keys and rule versions.
	 */
	function sma_clicked( string $since, array $entry_keys, array $collection_ids ): array {
		global $wpdb;
		$found = array(
			'entries'     => array(),
			'collections' => array(),
		);
		$users = sma_test_user_ids();
		$p     = $wpdb->prefix . 'smt_';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tables = $p . 'entries' === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p . 'entries' ) ) );
		$ids    = array();
		foreach ( $entry_keys as $key ) {
			$entry = $tables ? $wpdb->get_row( $wpdb->prepare( "SELECT id, status, created_by, created_at FROM {$p}entries WHERE entry_key = %s", $key ), ARRAY_A ) : null;
			if ( ! $entry ) {
				$found['entries'][ $key ] = array( 'there' => false, 'why_kept' => '' );
				continue;
			}
			$id    = (int) $entry['id'];
			$rules = (array) $wpdb->get_results( $wpdb->prepare( "SELECT rule_key, version, status, created_by, created_at FROM {$p}rules WHERE entry_id = %d ORDER BY rule_key, version", $id ), ARRAY_A );
			$why   = '';
			if ( 'candidate' !== (string) $entry['status'] ) {
				$why = 'it is "' . $entry['status'] . '", no longer a candidate';
			} elseif ( ! in_array( (int) $entry['created_by'], $users, true ) || (string) $entry['created_at'] < $since ) {
				$why = 'it was not made by a test user during this click-through';
			} elseif ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}results WHERE entry_id = %d", $id ) ) > 0 ) {
				$why = 'a result names it';
			}
			foreach ( $rules as $rule ) {
				if ( '' === $why && ( 'draft' !== (string) $rule['status'] || ! in_array( (int) $rule['created_by'], $users, true ) || (string) $rule['created_at'] < $since ) ) {
					$why = 'its rule ' . $rule['rule_key'] . ' is not a draft made by a test user during this click-through';
				}
			}
			$ids[ $id ]               = $key;
			$found['entries'][ $key ] = array(
				'there'         => true,
				'id'            => $id,
				'words'         => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}entry_terms WHERE entry_id = %d", $id ) ),
				'rule_keys'     => array_values( array_unique( array_column( $rules, 'rule_key' ) ) ),
				'rule_versions' => count( $rules ),
				'why_kept'      => $why,
			);
		}
		// Nothing may sit inside an entry that is not removed with it.
		do {
			$again = false;
			foreach ( $ids as $id => $key ) {
				if ( '' !== $found['entries'][ $key ]['why_kept'] ) {
					continue;
				}
				foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$p}entries WHERE parent_id = %d", $id ) ) as $inside ) {
					$inside_key = $ids[ (int) $inside ] ?? '';
					if ( '' === $inside_key || '' !== $found['entries'][ $inside_key ]['why_kept'] ) {
						$found['entries'][ $key ]['why_kept'] = 'an entry that stays sits inside it';
						$again                                = true;
						break;
					}
				}
			}
		} while ( $again );
		// phpcs:enable
		foreach ( $collection_ids as $id ) {
			$post = get_post( (int) $id );
			if ( ! $post instanceof WP_Post ) {
				$found['collections'][ (int) $id ] = array( 'there' => false, 'why_kept' => '' );
				continue;
			}
			$why = '';
			if ( 'sm_collection' !== $post->post_type ) {
				$why = 'it is not a collection';
			} elseif ( 'draft' !== $post->post_status ) {
				$why = 'it is "' . $post->post_status . '", no longer a draft';
			} elseif ( ! in_array( (int) $post->post_author, $users, true ) || sma_made_at( $post ) < $since ) {
				$why = 'it was not made by a test user during this click-through';
			}
			$found['collections'][ (int) $id ] = array( 'there' => true, 'title' => $post->post_title, 'why_kept' => $why );
		}
		return $found;
	}

	/**
	 * Removes what a sending click-through made (see sma_clicked() for what may be removed).
	 *
	 * @param string[] $entry_keys
	 * @param int[]    $collection_ids
	 * @return array{removed:string[],kept:string[],left:string[]} In words; "left" is what is still there afterwards.
	 */
	function sma_remove_clicked( string $since, array $entry_keys, array $collection_ids ): array {
		global $wpdb;
		$answer = array(
			'removed' => array(),
			'kept'    => array(),
			'left'    => array(),
		);
		if ( ! sma_leftovers_allowed() || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $since ) ) {
			$answer['kept'][] = 'This is not a test site on this PC, or the moment the click-through began is not given, so nothing was removed.';
			return $answer;
		}
		$found = sma_clicked( $since, $entry_keys, $collection_ids );
		$p     = $wpdb->prefix . 'smt_';
		foreach ( $found['collections'] as $id => $one ) {
			if ( ! $one['there'] ) {
				continue;
			}
			if ( '' !== $one['why_kept'] ) {
				$answer['kept'][] = 'Collection ' . $id . ' was left alone: ' . $one['why_kept'] . '.';
			} elseif ( wp_delete_post( $id, true ) ) {
				$answer['removed'][] = 'draft collection ' . $id . ' "' . $one['title'] . '"';
			} else {
				$answer['kept'][] = 'WordPress did not remove collection ' . $id . '.';
			}
		}
		foreach ( $found['entries'] as $key => $one ) {
			if ( ! $one['there'] ) {
				continue;
			}
			if ( '' !== $one['why_kept'] ) {
				$answer['kept'][] = 'The entry ' . $key . ' was left alone: ' . $one['why_kept'] . '.';
				continue;
			}
			$id = (int) $one['id'];
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rules = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}rules WHERE entry_id = %d AND status = 'draft'", $id ) );
			$words = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}entry_terms WHERE entry_id = %d", $id ) );
			$gone  = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$p}entries WHERE id = %d AND entry_key = %s AND status = 'candidate'", $id, $key ) );
			// phpcs:enable
			if ( 1 === $gone ) {
				$answer['removed'][] = 'candidate entry ' . $key . ' (' . $words . ' names and words, ' . $rules . ' rule version' . ( 1 === $rules ? '' : 's' ) . ( $one['rule_keys'] ? ': ' . implode( ', ', $one['rule_keys'] ) : '' ) . ')';
			} else {
				$answer['kept'][] = 'The entry ' . $key . ' was not removed.';
			}
		}
		$after = sma_clicked( $since, $entry_keys, $collection_ids );
		foreach ( $after['entries'] as $key => $one ) {
			if ( $one['there'] ) {
				$answer['left'][] = 'entry ' . $key;
			}
		}
		foreach ( $after['collections'] as $id => $one ) {
			if ( $one['there'] ) {
				$answer['left'][] = 'collection ' . $id;
			}
		}
		return $answer;
	}
}

// For the sending click-through: what it made, and its removal when asked with "yes".
if ( empty( $GLOBALS['sma_leftovers_functions_only'] ) && 'clicks' === ( $args[0] ?? '' ) ) {
	$sma_list   = static fn( string $given ): array => array_values( array_filter( explode( ',', $given ), static fn( string $one ): bool => '' !== $one && '-' !== $one ) );
	$sma_since  = str_replace( 'T', ' ', (string) ( $args[1] ?? '' ) );
	$sma_keys   = array_values( array_filter( $sma_list( (string) ( $args[2] ?? '' ) ), static fn( string $key ): bool => 1 === preg_match( '/^[a-z0-9][a-z0-9-]*$/', $key ) ) );
	$sma_posts  = array_values( array_filter( array_map( 'intval', $sma_list( (string) ( $args[3] ?? '' ) ) ) ) );
	$sma_answer = 'yes' === ( $args[4] ?? '' )
		? sma_remove_clicked( $sma_since, $sma_keys, $sma_posts )
		: array( 'found' => sma_clicked( $sma_since, $sma_keys, $sma_posts ) );
	echo wp_json_encode( $sma_answer ) . "\n";
	return;
}

// Run alone: say what is there, and remove it when asked with the word "yes".
if ( empty( $GLOBALS['sma_leftovers_functions_only'] ) ) {
	echo 'Test data of Scouting Memories Analysis in the other plugins\' data: ' . sma_leftovers_in_words() . ".\n";
	if ( 'yes' !== ( $args[0] ?? '' ) ) {
		echo "Nothing was removed. Add the word yes to remove it.\n";
		return;
	}
	$sma_collections = sma_remove_leftover_collections();
	$sma_dictionary  = sma_remove_leftover_dictionary();
	echo 'Removed: ' . count( $sma_collections['removed'] ) . ' collection(s)' . ( $sma_collections['removed'] ? ' (' . implode( ', ', $sma_collections['removed'] ) . ')' : '' ) . ', ' . $sma_dictionary['entries'] . ' dictionary entry, ' . $sma_dictionary['words'] . ' names and words, ' . $sma_dictionary['rule_versions'] . " rule version(s).\n";
	foreach ( array_filter( array_merge( $sma_collections['kept'], array( $sma_dictionary['kept'] ) ) ) as $sma_why ) {
		echo $sma_why . "\n";
	}
	echo 'Now there: ' . sma_leftovers_in_words() . ".\n";
}
