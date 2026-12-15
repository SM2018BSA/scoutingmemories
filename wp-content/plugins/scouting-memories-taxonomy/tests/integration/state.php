<?php
/**
 * What the integration checks share: a look at the test database before a check begins, and
 * the removal of the jobs a check made when it ends.
 *
 * One job: say whether this plugin's data is in its resting state, and take a check's own
 * jobs away again. The resting state is: no subject exists, no memory is filed under one,
 * every entry of the example is a candidate, no rule is validated, and no approved result is
 * waiting to be filed. A check that begins anywhere else fails for reasons that have nothing
 * to do with the code, so it does not begin: it says what is in the way and stops.
 *
 * Entries and rules that another plugin proposed (their keys do not begin with
 * "national-jamboree") are never looked at and never touched.
 *
 * @package ScoutingMemories\Taxonomy
 */

if ( ! class_exists( 'SmtTestState' ) ) {
	final class SmtTestState {

		private const RESET = 'ddev wp --user=smtest_admin eval-file wp-content/plugins/scouting-memories-taxonomy/tests/integration/reset.php';

		/** Is this the local test website? These checks make and remove links; they run nowhere else. */
		public static function is_test_site(): bool {
			return (bool) preg_match( '/\.ddev\.site$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		}

		/**
		 * What stands in the way of a check, each as one plain sentence. Empty when nothing does.
		 *
		 * @return string[]
		 */
		public static function problems(): array {
			global $wpdb;
			$p    = $wpdb->prefix;
			$said = array();

			$slugs = $wpdb->get_col( "SELECT t.slug FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'sm_subject' ORDER BY t.term_id LIMIT 20" );
			if ( $slugs ) {
				$said[] = count( $slugs ) . ' subject(s) exist (' . implode( ', ', $slugs ) . '). The checks need none.';
			}
			$links = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'sm_subject'" );
			if ( $links ) {
				$said[] = $links . ' link(s) between a memory and a subject exist. The checks need none.';
			}
			$entries = $wpdb->get_col( "SELECT CONCAT( entry_key, ' is ', status, IF( verification_status <> 'unverified', CONCAT( ' and ', verification_status ), '' ) ) FROM {$p}smt_entries WHERE entry_key LIKE 'national-jamboree%' AND ( status <> 'candidate' OR verification_status <> 'unverified' ) ORDER BY id LIMIT 20" );
			if ( $entries ) {
				$said[] = 'Not every entry of the example is an unverified candidate: ' . implode( '; ', $entries ) . '.';
			}
			$rules = array_map( static fn( $rule ): string => (string) $rule->rule_key, ScoutingMemories\Taxonomy\Plugin::services()->rules()->current( array( 'validated' ) ) );
			if ( $rules ) {
				$said[] = count( $rules ) . ' rule(s) are validated (' . implode( ', ', array_slice( $rules, 0, 10 ) ) . '). The checks need every rule to be a draft.';
			}
			$approved = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results r LEFT JOIN {$p}smt_jobs j ON j.id = r.job_id WHERE r.review_status = 'approved' AND r.batch_id = '' AND COALESCE( j.dry_run, 0 ) = 0" );
			if ( $approved ) {
				$said[] = $approved . ' approved result(s) are waiting to be filed. The checks need none.';
			}
			return $said;
		}

		/**
		 * May the check begin? When not, this prints why in plain words and the check must stop.
		 *
		 * @param string $name The check's file name.
		 * @param string $hint One more sentence for this check, or ''.
		 */
		public static function ready( string $name, string $hint = '' ): bool {
			if ( ! self::is_test_site() ) {
				echo "NOT RUN  {$name} is for the local test website only (an address ending in .ddev.site). This website is " . home_url() . ". Nothing was checked and nothing was changed.\n";
				return false;
			}
			$problems = self::problems();
			if ( ! $problems ) {
				return true;
			}
			echo "NOT RUN  {$name} was not run, because the test database is not in the state it needs:\n";
			foreach ( $problems as $problem ) {
				echo "  - {$problem}\n";
			}
			echo "Nothing was checked and nothing was changed.\n";
			echo '' !== $hint ? $hint . "\n" : '';
			echo "To see what is left over and put it back: " . self::RESET . "\n";
			return false;
		}

		/**
		 * Notes where this plugin's tables stand before a check makes anything.
		 *
		 * @return array{jobs:int,results:int,documents:int[],counts:array<string,int>}
		 */
		public static function mark(): array {
			global $wpdb;
			$p = $wpdb->prefix;
			return array(
				'jobs'      => (int) $wpdb->get_var( "SELECT COALESCE( MAX(id), 0 ) FROM {$p}smt_jobs" ),
				'results'   => (int) $wpdb->get_var( "SELECT COALESCE( MAX(id), 0 ) FROM {$p}smt_results" ),
				'documents' => array_map( 'intval', $wpdb->get_col( "SELECT post_id FROM {$p}smt_documents" ) ),
				'counts'    => self::counts(),
			);
		}

		/**
		 * Rows in the three tables a job writes.
		 *
		 * @return array<string,int>
		 */
		public static function counts(): array {
			global $wpdb;
			$p = $wpdb->prefix;
			return array(
				'jobs'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_jobs" ),
				'results'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_results" ),
				'documents' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_documents" ),
			);
		}

		/**
		 * Removes what a check made since mark(): its jobs with their waiting steps, its results,
		 * and the memories it noted as read. Rule versions and the log of undone batches stay:
		 * they are the record of what was done.
		 *
		 * @param array<string,mixed> $mark What mark() gave.
		 * @return bool Do the three tables hold as many rows as at mark()?
		 */
		public static function remove_since( array $mark ): bool {
			global $wpdb;
			$p         = $wpdb->prefix;
			$scheduler = ScoutingMemories\Taxonomy\Plugin::services()->scheduler();
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$p}smt_jobs WHERE id > %d", (int) $mark['jobs'] ) ) as $job_id ) {
				$scheduler->unschedule( (int) $job_id );
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$p}smt_results WHERE id > %d", (int) $mark['results'] ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$p}smt_jobs WHERE id > %d", (int) $mark['jobs'] ) );
			$kept = array_map( 'intval', (array) $mark['documents'] ) ?: array( 0 );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- whole numbers only.
			$wpdb->query( "DELETE FROM {$p}smt_documents WHERE post_id NOT IN (" . implode( ',', $kept ) . ')' );
			return self::counts() === $mark['counts'];
		}
	}
}
