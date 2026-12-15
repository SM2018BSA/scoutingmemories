<?php
namespace ScoutingMemories\Taxonomy\Infrastructure\WordPress\Rest;

use ScoutingMemories\Taxonomy\Application\Answer;
use ScoutingMemories\Taxonomy\Application\Forms\FormSuggestions;
use ScoutingMemories\Taxonomy\Application\Review\ReviewService;
use ScoutingMemories\Taxonomy\Config;
use ScoutingMemories\Taxonomy\Domain\Dictionary\Entry;
use ScoutingMemories\Taxonomy\Domain\Job\JobMode;
use ScoutingMemories\Taxonomy\Domain\Rule\Rule;
use ScoutingMemories\Taxonomy\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's REST routes, under sm-taxonomy/v1 (contract section 9).
 *
 * One job: turn a request into one call of a service and the service's answer into a
 * response. Every route names the right it needs, and WordPress checks the signed-in
 * person's cookie and nonce before any of this runs. The services check the right again.
 *
 * One route is for people who are not historians: form-suggestions, which the box in the
 * "add a memory" form asks while a person types. It needs the code the box was drawn with,
 * reads nothing but what is sent to it, changes nothing, and answers only with the names of
 * approved subjects.
 */
final class RestRoutes {

	public const SPACE = 'sm-taxonomy/v1';

	/** HTTP status for each error code of the contract (5.7). */
	private const STATUS = array(
		Answer::NOT_ALLOWED      => 403,
		Answer::NOT_FOUND        => 404,
		Answer::INVALID          => 400,
		Answer::CONFLICT         => 409,
		Answer::BUSY             => 503,
		Answer::VERSION_MISMATCH => 409,
	);

	public function __construct( private Services $services ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'add_routes' ) );
	}

	public function add_routes(): void {
		$s = $this->services;

		// Historian Review.
		$this->route( 'GET', '/results', 'smt_review', fn( $r ) => $s->review()->queue( self::result_filter( $r ) + array( 'dry_run' => false ) ) );
		$this->route( 'POST', '/results/(?P<id>\d+)/approve', 'smt_review', fn( $r ) => $s->review()->approve( (int) $r['id'] ) );
		$this->route( 'POST', '/results/(?P<id>\d+)/reject', 'smt_review', fn( $r ) => $s->review()->reject( (int) $r['id'] ) );
		$this->route( 'POST', '/results/(?P<id>\d+)/reopen', 'smt_review', fn( $r ) => $s->review()->reopen( (int) $r['id'] ) );
		$this->route( 'POST', '/results/(?P<id>\d+)/correct', 'smt_review', fn( $r ) => $s->review()->correct( (int) $r['id'], (array) $r->get_json_params() ) );
		$this->route( 'POST', '/results/approve-batch', 'smt_review', fn( $r ) => $s->review()->approve_batch( (array) $r->get_param( 'ids' ) ) );
		$this->route( 'POST', '/results/file', 'smt_apply_classifications', fn( $r ) => $s->filing()->file_approved( array_map( 'intval', (array) $r->get_param( 'ids' ) ) ) );
		$this->route(
			'POST',
			'/results/rerun',
			'smt_run_queue',
			fn( $r ) => $s->queue()->enqueue(
				array(
					'mode'     => JobMode::POSTS,
					'post_ids' => (array) $r->get_param( 'post_ids' ),
					'dry_run'  => false,
				)
			)
		);

		// The dictionary, as the review and rule screens need it.
		$this->route( 'GET', '/entries', 'smt_review', fn( $r ) => $this->entries( $r ) );
		$this->route(
			'POST',
			'/entries/(?P<key>[a-z0-9-]+)/words',
			'smt_manage_vocabulary',
			fn( $r ) => $s->dictionary()->add_word( (string) $r['key'], (string) $r->get_param( 'kind' ), (string) $r->get_param( 'value' ) )
		);

		// Classification Rules. A rule's key has a slash in it, so it travels as a parameter.
		$this->route( 'GET', '/rules', 'smt_manage_rules', fn( $r ) => $this->rules( $r ) );
		$this->route( 'GET', '/rules/history', 'smt_manage_rules', fn( $r ) => Answer::ok( array( 'versions' => $s->rules()->history( (string) $r->get_param( 'rule_key' ) ) ) ) );
		$this->route( 'POST', '/rules', 'smt_manage_rules', fn( $r ) => $s->rule_service()->save( (array) $r->get_param( 'rule' ) ) );
		$this->route( 'POST', '/rules/validate', 'smt_manage_rules', fn( $r ) => $s->rule_service()->validate( (string) $r->get_param( 'rule_key' ) ) );
		$this->route( 'POST', '/rules/validate-batch', 'smt_manage_rules', fn( $r ) => $s->rule_service()->validate_many( (array) $r->get_param( 'rule_keys' ) ) );
		$this->route( 'POST', '/rules/retire', 'smt_manage_rules', fn( $r ) => $s->rule_service()->retire( (string) $r->get_param( 'rule_key' ) ) );
		$this->route( 'POST', '/rules/auto-apply', 'smt_manage_rules', fn( $r ) => $s->rule_service()->set_auto_apply( (string) $r->get_param( 'rule_key' ), (bool) $r->get_param( 'on' ) ) );
		$this->route( 'POST', '/rules/preview', 'smt_manage_rules', fn( $r ) => $s->rule_service()->preview( (array) $r->get_param( 'rule' ), (array) $r->get_param( 'post_ids' ) ) );
		$this->route( 'GET', '/memories', 'smt_manage_rules', fn( $r ) => $this->memories( $r ) );

		// Processing Queue.
		$this->route( 'GET', '/jobs', 'smt_run_queue', fn( $r ) => $s->queue()->list( 30, max( 0, (int) $r->get_param( 'offset' ) ) ) );
		$this->route( 'POST', '/jobs', 'smt_run_queue', fn( $r ) => $s->queue()->enqueue( (array) $r->get_json_params() ) );
		$this->route( 'GET', '/jobs/(?P<id>\d+)', 'smt_run_queue', fn( $r ) => $s->queue()->get( (int) $r['id'] ) );
		$this->route( 'GET', '/jobs/(?P<id>\d+)/results', 'smt_run_queue', fn( $r ) => $s->review()->queue( self::result_filter( $r ) + array( 'job_id' => (int) $r['id'] ) ) );
		$this->route( 'POST', '/jobs/(?P<id>\d+)/step', 'smt_run_queue', fn( $r ) => $s->queue()->step_now( (int) $r['id'] ) );
		foreach ( array( 'pause', 'resume', 'cancel', 'retry' ) as $verb ) {
			$this->route( 'POST', '/jobs/(?P<id>\d+)/' . $verb, 'smt_run_queue', fn( $r ) => $s->queue()->$verb( (int) $r['id'] ) );
		}

		// Rollback.
		$this->route( 'GET', '/batches', 'smt_apply_classifications', fn( $r ) => Answer::ok( array( 'batches' => $s->log()->batches( 50, max( 0, (int) $r->get_param( 'offset' ) ) ) ) ) );
		$this->route( 'POST', '/batches/(?P<id>[a-f0-9-]{36})/rollback', 'smt_apply_classifications', fn( $r ) => $s->rollback()->undo( (string) $r['id'] ) );

		// The suggestions box of the "add a memory" form.
		register_rest_route(
			self::SPACE,
			'/form-suggestions',
			array(
				'methods'             => 'POST',
				'permission_callback' => static fn( \WP_REST_Request $request ): bool => false !== wp_verify_nonce( (string) $request->get_param( 'code' ), FormSuggestions::CODE_ACTION ),
				'callback'            => static function ( \WP_REST_Request $request ) use ( $s ): \WP_REST_Response {
					$typed = array( 'places' => is_array( $request->get_param( 'places' ) ) ? $request->get_param( 'places' ) : array() );
					foreach ( array( 'title', 'content', 'excerpt', 'subject', 'year_start', 'year_end' ) as $part ) {
						$typed[ $part ] = is_scalar( $request->get_param( $part ) ) ? (string) $request->get_param( $part ) : '';
					}
					return new \WP_REST_Response( Answer::ok( array( 'subjects' => $s->form_suggestions()->suggest( $typed ) ) ), 200 );
				},
			)
		);
	}

	private function route( string $method, string $path, string $right, callable $do ): void {
		register_rest_route(
			self::SPACE,
			$path,
			array(
				'methods'             => $method,
				'permission_callback' => static fn(): bool => current_user_can( $right ),
				'callback'            => static function ( \WP_REST_Request $request ) use ( $do ): \WP_REST_Response {
					$answer = (array) $do( $request );
					$status = 200;
					if ( empty( $answer['ok'] ) ) {
						$status = self::STATUS[ (string) ( $answer['errors'][0]['code'] ?? '' ) ] ?? 400;
					}
					return new \WP_REST_Response( $answer, $status );
				},
			)
		);
	}

	/** @return array<string,mixed> What a results request may narrow by. */
	private static function result_filter( \WP_REST_Request $request ): array {
		$filter = array(
			'queue'    => (string) ( $request->get_param( 'queue' ) ?? 'all' ),
			'page'     => (int) ( $request->get_param( 'page' ) ?? 1 ),
			'per_page' => (int) ( $request->get_param( 'per_page' ) ?? 20 ),
		);
		$status = (string) ( $request->get_param( 'review_status' ) ?? '' );
		if ( '' !== $status ) {
			$filter['review_status'] = $status;
		}
		if ( 'approved' === $status ) {
			$filter['unfiled'] = true;
		}
		$entry_key = (string) ( $request->get_param( 'entry_key' ) ?? '' );
		if ( '' !== $entry_key ) {
			$filter['entry_key'] = $entry_key;
		}
		return $filter;
	}

	/** @return array<string,mixed> Subjects in use, for choosing one. */
	private function entries( \WP_REST_Request $request ): array {
		$found = $this->services->entries()->find_all(
			array(
				'status' => array( Entry::APPROVED, Entry::CANDIDATE ),
				'search' => (string) ( $request->get_param( 'search' ) ?? '' ),
				'limit'  => 500,
			)
		);
		return Answer::ok(
			array(
				'entries' => array_map(
					static fn( Entry $entry ): array => array(
						'entry_key'        => $entry->entry_key,
						'canonical_name'   => $entry->canonical_name,
						'domain'           => $entry->domain,
						'parent_entry_key' => $entry->parent_entry_key,
						'status'           => $entry->status,
						'aliases'          => $entry->aliases,
					),
					$found
				),
				'domains' => Config::domains(),
			)
		);
	}

	/** @return array<string,mixed> Every rule's newest version. */
	private function rules( \WP_REST_Request $request ): array {
		$rules = array_map( static fn( Rule $rule ): array => $rule->to_array(), $this->services->rules()->current() );
		return Answer::ok(
			array(
				'rules'   => $rules,
				'scoring' => Config::default_scoring(),
				'types'   => Rule::TYPES,
				'fields'  => Rule::FIELDS,
			)
		);
	}

	/** @return array<string,mixed> Memories to try a rule on: the ones whose title has the words, that the person may edit. */
	private function memories( \WP_REST_Request $request ): array {
		$search = trim( (string) ( $request->get_param( 'search' ) ?? '' ) );
		$posts  = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => Config::memory_statuses(),
				's'                => $search,
				'search_columns'   => array( 'post_title' ),
				'posts_per_page'   => Config::limit( 'preview_memories' ),
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			if ( current_user_can( 'edit_post', $post->ID ) ) {
				$out[] = array(
					'post_id' => (int) $post->ID,
					'title'   => html_entity_decode( (string) get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), // The screen escapes it itself.
				);
			}
		}
		return Answer::ok( array( 'memories' => $out ) );
	}
}
