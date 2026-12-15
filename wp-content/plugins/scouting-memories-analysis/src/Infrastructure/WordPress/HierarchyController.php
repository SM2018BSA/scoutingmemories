<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Application\Hierarchy\DraftTree;
use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyDecisions;
use ScoutingMemories\Analysis\Application\Hierarchy\HierarchyView;
use ScoutingMemories\Analysis\Application\Hierarchy\ManualRecommendations;
use ScoutingMemories\Analysis\Domain\Contract\Answer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The REST routes of the tab "Recommended hierarchy".
 *
 * One job: check who asks, hand the question to the service that answers it, and send the
 * answer back in the shape of contract 5.7. Reading needs "view reports"; every press that
 * decides, adds, removes or sends needs "decide".
 */
final class HierarchyController {

	public function __construct(
		private HierarchyView $view,
		private HierarchyDecisions $decisions,
		private ManualRecommendations $manual,
		private DraftTree $drafts
	) {}

	public function register(): void {
		$may_view   = static fn(): bool => current_user_can( Capabilities::VIEW_REPORTS );
		$may_decide = static fn(): bool => current_user_can( Capabilities::DECIDE );
		$key        = array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
		);
		$line       = '/hierarchy/lines/(?P<key>[a-z0-9_-]+)';

		register_rest_route(
			RestController::NAMESPACE,
			'/hierarchy',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'callback'            => fn() => RestController::answer(
					Answer::ok(
						$this->view->tree() + array(
							'may_decide'      => current_user_can( Capabilities::DECIDE ),
							'may_make_drafts' => current_user_can( Capabilities::DECIDE ) && current_user_can( Capabilities::MAKE_COLLECTIONS ),
						)
					)
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			$line,
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'args'                => array( 'key' => $key ),
				'callback'            => function ( \WP_REST_Request $request ) {
					$detail = $this->view->detail( (string) $request['key'] );
					return RestController::answer( $detail ? Answer::ok( array( 'line' => $detail ) ) : HierarchyDecisions::no_line() );
				},
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			$line . '/decision',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'key'      => $key,
					'decision' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->shaped( $this->decisions->decide( (string) $request['key'], (string) $request['decision'], get_current_user_id() ) ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			$line . '/propose',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array( 'key' => $key ),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->shaped( $this->decisions->propose( (string) $request['key'], get_current_user_id() ) ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			$line . '/make-again',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array( 'key' => $key ),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->shaped( $this->decisions->make_again( (string) $request['key'], get_current_user_id() ) ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			$line . '/remove',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array( 'key' => $key ),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->manual->remove( (string) $request['key'] ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/hierarchy/manual',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'title'        => array(
						'type'     => 'string',
						'required' => true,
					),
					'parent_key'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'presentation' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'lists'        => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'phrases'      => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'inherit'      => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'conditions'   => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'taxonomy' => array( 'type' => 'string' ),
								'slug'     => array( 'type' => 'string' ),
								'has'      => array( 'type' => 'boolean' ),
							),
						),
					),
				),
				'callback'            => function ( \WP_REST_Request $request ) {
					$conditions = array();
					foreach ( (array) $request['conditions'] as $condition ) {
						$conditions[] = array(
							'taxonomy' => sanitize_key( (string) ( $condition['taxonomy'] ?? '' ) ),
							'slug'     => sanitize_text_field( (string) ( $condition['slug'] ?? '' ) ),
							'has'      => ! isset( $condition['has'] ) || (bool) $condition['has'],
						);
					}
					return RestController::answer(
						$this->manual->add(
							array(
								'title'        => (string) $request['title'],
								'parent_key'   => (string) $request['parent_key'],
								'presentation' => (string) $request['presentation'],
								'lists'        => (string) $request['lists'],
								'phrases'      => (string) $request['phrases'],
								'inherit'      => (bool) $request['inherit'],
								'conditions'   => $conditions,
							),
							get_current_user_id()
						)
					);
				},
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/hierarchy/drafts',
			array(
				'methods'             => 'POST',
				// Historians approve what should exist; a person who may manage discovery collections makes them.
				'permission_callback' => static fn(): bool => current_user_can( Capabilities::DECIDE ) && current_user_can( Capabilities::MAKE_COLLECTIONS ),
				'callback'            => fn() => RestController::answer( $this->drafts->create() ),
			)
		);
	}

	/**
	 * Swaps the stored row in an answer for the words the screen shows.
	 *
	 * @param array<string,mixed> $answer
	 * @return array<string,mixed>
	 */
	private function shaped( array $answer ): array {
		if ( isset( $answer['line'] ) && is_array( $answer['line'] ) && $answer['line'] ) {
			$answer['line'] = $this->view->line( $answer['line'] );
		}
		return $answer;
	}
}
