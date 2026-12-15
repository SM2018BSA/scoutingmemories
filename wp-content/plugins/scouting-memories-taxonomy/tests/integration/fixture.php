<?php
/**
 * What the checks share when they work beside whatever the test site holds: entries, rules,
 * draft memories and jobs of their own, and their removal.
 *
 * One job: make a check's own things and take exactly those away again. A check that uses
 * this needs the test database in no particular state and never resets it:
 *   - its entries have keys that begin "smt-test-";
 *   - its memories are drafts whose title begins "SMT test memory, please ignore", made here
 *     and deleted here (a draft is never public);
 *   - its jobs are run inside the check, one step after another, and only ever over the
 *     memories the check made, unless the job is a dry run (a dry run stores a report and
 *     changes nothing a historian sees);
 *   - picture() notes what the site holds apart from the check's own things, so a check can
 *     prove at its end that all of it is as it was.
 *
 * @package ScoutingMemories\Taxonomy
 */

use ScoutingMemories\Taxonomy\Plugin;

if ( ! class_exists( 'SmtTestFixture' ) ) {
	final class SmtTestFixture {

		public const KEY_PREFIX   = 'smt-test-';
		public const TITLE_PREFIX = 'SMT test memory, please ignore';
		private const MARK        = '_smt_test_memory';

		/** @var int[] The memories this check made. */
		private array $posts = array();

		/** @var int[] The jobs this check started. */
		private array $jobs = array();

		/** @var string[] The filing batches this check made. */
		private array $batches = array();

		/** @var array<int,array<int,array<string,mixed>>> Memory => the PDF pages it is given for this check. */
		private array $pages = array();

		public function __construct() {
			// A test memory has no PDF. Its pages are handed to the classifier the way another
			// plugin would hand them in (contract: the filter sm_taxonomy_document).
			add_filter( 'sm_taxonomy_document', array( $this, 'with_pages' ), 10, 2 );
		}

		/** Is this the local test website? These checks make and remove things; they run nowhere else. */
		public static function may_run( string $name ): bool {
			if ( preg_match( '/\.ddev\.site$/', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
				return true;
			}
			echo "NOT RUN  {$name} is for the local test website only (an address ending in .ddev.site). This website is " . home_url() . ". Nothing was checked and nothing was changed.\n";
			return false;
		}

		/**
		 * What the site holds, apart from this check's own things: subjects, links, entries,
		 * rules, results and jobs. Two pictures taken at the start and at the end of a check
		 * must be the same.
		 *
		 * @return array<string,mixed>
		 */
		public static function picture(): array {
			global $wpdb;
			$p    = $wpdb->prefix;
			$like = $wpdb->esc_like( self::KEY_PREFIX ) . '%';
			$rows = static fn( string $sql ): array => array_map( static fn( $row ): string => implode( ' ', (array) $row ), (array) $wpdb->get_results( $sql, ARRAY_N ) );
			return array(
				'subjects' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug NOT LIKE %s", $like ) ),
				'links'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'sm_subject' AND t.slug NOT LIKE %s", $like ) ),
				'entries'  => $rows( $wpdb->prepare( "SELECT status, verification_status, COUNT(*) FROM {$p}smt_entries WHERE entry_key NOT LIKE %s GROUP BY 1, 2 ORDER BY 1, 2", $like ) ),
				'rules'    => $rows( $wpdb->prepare( "SELECT status, COUNT(*) FROM {$p}smt_rules WHERE rule_key NOT LIKE %s GROUP BY 1 ORDER BY 1", $like ) ),
				'results'  => $rows( "SELECT job_id, review_status, relationship, batch_id <> '', COUNT(*) FROM {$p}smt_results GROUP BY 1, 2, 3, 4 ORDER BY 1, 2, 3, 4" ),
				'jobs'     => $rows( "SELECT id, mode, dry_run, status FROM {$p}smt_jobs ORDER BY id" ),
				'batches'  => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT batch_id ) FROM {$p}smt_assignment_log" ),
				'read'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}smt_documents" ),
			);
		}

		/**
		 * What an earlier check that broke off left behind, taken away before a new one begins.
		 *
		 * @return int How many things were taken away.
		 */
		public function sweep(): int {
			$found = count( $this->left_over_posts() ) + count( $this->own_entries() );
			$this->remove();
			return $found;
		}

		/**
		 * A draft memory of this check's own.
		 *
		 * @param string                         $title   What follows the fixed beginning of the title.
		 * @param array<int,string>              $pages   The text of each PDF page it is given.
		 * @param array<string,string>           $more    'content', 'subject' (the Subject field).
		 */
		public function memory( string $title, array $pages = array(), array $more = array() ): int {
			$post_id = (int) wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'draft',
					'post_title'   => self::TITLE_PREFIX . ': ' . $title,
					'post_content' => (string) ( $more['content'] ?? '' ),
				)
			);
			if ( $post_id < 1 ) {
				return 0;
			}
			add_post_meta( $post_id, self::MARK, '1', true );
			if ( isset( $more['subject'] ) ) {
				add_post_meta( $post_id, 'meta_subject', (string) $more['subject'], true );
			}
			$this->posts[] = $post_id;
			foreach ( array_values( $pages ) as $index => $text ) {
				$this->pages[ $post_id ][] = array(
					'doc_key'  => 'smt-test-' . $post_id,
					'document' => 1,
					'page'     => $index + 1,
					'text'     => $text,
				);
			}
			return $post_id;
		}

		/**
		 * @param array<string,mixed> $document
		 * @return array<string,mixed>
		 */
		public function with_pages( $document, $post_id ) {
			if ( is_array( $document ) && isset( $this->pages[ (int) $post_id ] ) ) {
				$document['ocr_pages']    = $this->pages[ (int) $post_id ];
			}
			return $document;
		}

		/**
		 * Start a job and run it to its end inside this request.
		 *
		 * @param array<string,mixed> $scope As JobService::enqueue(). A job that files ("dry_run" false) must name memories this check made.
		 * @return array<string,mixed> The job as the Processing Queue shows it, with 'seconds' and 'steps'; or the refusal.
		 */
		public function job( array $scope, int $most_steps = 400 ): array {
			$s = Plugin::services();
			if ( array_key_exists( 'dry_run', $scope ) && empty( $scope['dry_run'] ) && ( empty( $scope['post_ids'] ) || array_diff( array_map( 'intval', (array) $scope['post_ids'] ), $this->posts ) ) ) {
				return ScoutingMemories\Taxonomy\Application\Answer::error( 'invalid', 'A check runs a job that files only over memories it made itself.' );
			}
			$answer = $s->queue()->enqueue( $scope );
			if ( empty( $answer['ok'] ) ) {
				return $answer;
			}
			$job_id       = (int) $answer['job_id'];
			$this->jobs[] = $job_id;
			$s->scheduler()->unschedule( $job_id );

			// hrtime: the test site's clock is set right now and then, which would spoil a wall-clock time.
			$began = hrtime( true );
			$steps = 0;
			do {
				$s->runner()->step( $job_id );
				$s->scheduler()->unschedule( $job_id );
				$job = (array) ( $s->queue()->get( $job_id )['job'] ?? array() );
				++$steps;
				wp_cache_flush_runtime(); // Each step of the real queue is a request of its own and starts empty.
			} while ( $steps < $most_steps && ! in_array( (string) ( $job['status'] ?? '' ), array( 'completed', 'awaiting_review', 'failed', 'cancelled' ), true ) );

			return array( 'ok' => true ) + $job + array(
				'seconds' => ( hrtime( true ) - $began ) / 1e9,
				'steps'   => $steps,
			);
		}

		/**
		 * A published memory of this check's own, filed under one of its own subjects the way the
		 * plugin files: found by a job, approved, filed. The entry must be approved, with a
		 * validated rule, and the title must name it.
		 *
		 * @return int The memory, or 0 when it was not filed.
		 */
		public function filed_memory( string $title, string $entry_key ): int {
			global $wpdb;
			$s       = Plugin::services();
			$post_id = $this->memory( $title );
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
			$job = $this->job( array( 'mode' => 'posts', 'post_ids' => array( $post_id ), 'dry_run' => false ) );
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT r.id FROM {$wpdb->prefix}smt_results r JOIN {$wpdb->prefix}smt_entries e ON e.id = r.entry_id WHERE r.job_id = %d AND e.entry_key = %s", (int) ( $job['job_id'] ?? 0 ), $entry_key ) ) );
			$s->review()->approve_batch( $ids );
			$filed = $s->filing()->file_approved( $ids );
			$this->batch( (string) ( $filed['batch_id'] ?? '' ) );
			return has_term( $entry_key, 'sm_subject', $post_id ) ? $post_id : 0;
		}

		/** How many public memories Discovery counts under a subject. */
		public static function discovery_count( string $slug ): int {
			$api = apply_filters( 'sm_discovery_api', null );
			return is_object( $api ) ? (int) $api->public_count( array( 'terms' => array( array( 'taxonomy' => 'sm_subject', 'slug' => $slug ) ) ) ) : -1;
		}

		/** Note a job this check started by another way, so that it is removed with the rest. */
		public function own_job( int $job_id ): int {
			if ( $job_id > 0 ) {
				$this->jobs[] = $job_id;
			}
			return $job_id;
		}

		/**
		 * Take one of this check's jobs away now. A check that makes many dry runs does this as
		 * it goes: the site keeps the reports of the newest five dry runs only, and the report of
		 * a dry run that was on the site before the check must not be the one that is dropped.
		 */
		public function forget_job( int $job_id ): void {
			global $wpdb;
			if ( ! in_array( $job_id, $this->jobs, true ) ) {
				return;
			}
			$s = Plugin::services();
			$s->scheduler()->unschedule( $job_id );
			$s->results()->forget_job( $job_id );
			$wpdb->delete( "{$wpdb->prefix}smt_jobs", array( 'id' => $job_id ) );
			$this->jobs = array_values( array_diff( $this->jobs, array( $job_id ) ) );
		}

		/** Note a filing batch this check made, so that its log is removed with it. */
		public function batch( string $batch_id ): void {
			if ( '' !== $batch_id ) {
				$this->batches[] = $batch_id;
			}
		}

		/** @return int[] */
		public function posts(): array {
			return $this->posts;
		}

		/**
		 * Take this check's own things away: its jobs and their results, its memories with
		 * their links, its entries with their rules and subjects, and the log of its batches.
		 */
		public function remove(): void {
			global $wpdb;
			$p = $wpdb->prefix;
			$s = Plugin::services();

			$posts = array_values( array_unique( array_merge( $this->posts, $this->left_over_posts() ) ) );
			foreach ( $this->jobs as $job_id ) {
				$s->scheduler()->unschedule( $job_id );
				$s->results()->forget_job( $job_id );
				$wpdb->delete( "{$p}smt_jobs", array( 'id' => $job_id ) );
			}
			foreach ( $posts as $post_id ) {
				$wpdb->delete( "{$p}smt_results", array( 'post_id' => $post_id ) );
				$wpdb->delete( "{$p}smt_documents", array( 'post_id' => $post_id ) );
				$wpdb->delete( "{$p}smt_assignment_log", array( 'post_id' => $post_id ) );
				wp_delete_post( $post_id, true );
			}
			foreach ( array_unique( $this->batches ) as $batch_id ) {
				$wpdb->delete( "{$p}smt_assignment_log", array( 'batch_id' => $batch_id ) );
			}

			// Entries: the ones under another first, so that each can go back to candidate
			// (that takes its subject away; a deprecated entry may still have one).
			$entries = $this->own_entries();
			for ( $round = 0; $round < 6 && $entries; $round++ ) {
				foreach ( $entries as $entry ) {
					if ( 'candidate' !== $entry->status ) {
						$s->dictionary()->return_to_candidate( $entry->entry_key );
					}
				}
				$entries = array_filter( $this->own_entries(), static fn( $entry ): bool => 'candidate' !== $entry->status );
			}
			foreach ( $this->own_entries() as $entry ) {
				$s->rules()->delete_for_entry( $entry->id );
				$s->results()->forget_for_entry( $entry->id );
				$s->entries()->delete( $entry->id );
			}
			// A subject term of this check's own that outlived its entry.
			foreach ( (array) get_terms( array( 'taxonomy' => 'sm_subject', 'hide_empty' => false, 'search' => self::KEY_PREFIX ) ) as $term ) {
				if ( $term instanceof WP_Term && 0 === strpos( $term->slug, self::KEY_PREFIX ) ) {
					wp_delete_term( $term->term_id, 'sm_subject' );
				}
			}

			$this->posts   = array();
			$this->jobs    = array();
			$this->batches = array();
			$this->pages   = array();
		}

		/** @return object[] This check's entries, the deepest first. */
		private function own_entries(): array {
			$entries = array_filter( Plugin::services()->entries()->find_all( array( 'search' => self::KEY_PREFIX, 'limit' => 500 ) ), static fn( $entry ): bool => 0 === strpos( $entry->entry_key, self::KEY_PREFIX ) );
			usort( $entries, static fn( $a, $b ): int => ( '' === $a->parent_entry_key ) <=> ( '' === $b->parent_entry_key ) );
			return $entries;
		}

		/** @return int[] Test memories still in the database, whoever made them. */
		private function left_over_posts(): array {
			global $wpdb;
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::MARK ) ) );
		}
	}
}
