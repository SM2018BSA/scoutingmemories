<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Application\Laboratory\LaboratoryView;
use ScoutingMemories\Analysis\Application\Recommendation\DecisionService;
use ScoutingMemories\Analysis\Application\Recommendation\TickedDecisions;
use ScoutingMemories\Analysis\Domain\Contract\Answer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The addresses the Card Discovery Laboratory calls (namespace sm-analysis/v1).
 *
 * One job: let a signed-in person read the candidates (right sma_view_reports) and decide
 * them (right sma_decide_recommendations). Every address checks the person's right; none
 * is open to the public. Reading is LaboratoryView's work, deciding is DecisionService's,
 * and one decision for everything a person ticked is TickedDecisions's.
 */
final class LaboratoryController {

	public function __construct(
		private LaboratoryView $view,
		private DecisionService $decisions,
		private TickedDecisions $ticked
	) {}

	public function register(): void {
		$may_view   = static fn(): bool => current_user_can( Capabilities::VIEW_REPORTS );
		$may_decide = static fn(): bool => current_user_can( Capabilities::DECIDE );
		$number     = array(
			'type'              => 'integer',
			'required'          => true,
			'sanitize_callback' => 'absint',
		);
		$text       = array(
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/laboratory',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'callback'            => fn() => RestController::answer(
					Answer::ok(
						array(
							'overview'   => $this->view->overview(),
							'may_decide' => current_user_can( Capabilities::DECIDE ),
						)
					)
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/candidates',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'args'                => array(
					'show'      => $text,
					'placement' => $text,
					'search'    => $text,
					'page'      => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page'  => array(
						'type'              => 'integer',
						'default'           => 25,
						'sanitize_callback' => 'absint',
					),
				),
				'callback'            => function ( \WP_REST_Request $request ) {
					$per_page = max( 1, min( 100, (int) $request['per_page'] ) );
					return RestController::answer(
						Answer::ok(
							$this->view->candidates(
								array(
									'show'      => '' !== (string) $request['show'] ? (string) $request['show'] : 'open',
									'placement' => (string) $request['placement'],
									'search'    => (string) $request['search'],
									'limit'     => $per_page,
									'offset'    => ( max( 1, (int) $request['page'] ) - 1 ) * $per_page,
								)
							) + array( 'per_page' => $per_page )
						)
					);
				},
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/candidates/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'args'                => array( 'id' => $number ),
				'callback'            => function ( \WP_REST_Request $request ) {
					$candidate = $this->view->candidate( (int) $request['id'] );
					return RestController::answer( $candidate ? Answer::ok( array( 'candidate' => $candidate ) ) : self::no_candidate() );
				},
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/candidates/(?P<id>\d+)/memories',
			array(
				'methods'             => 'GET',
				'permission_callback' => $may_view,
				'args'                => array(
					'id'   => $number,
					'page' => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
				'callback'            => function ( \WP_REST_Request $request ) {
					$per_page = 20;
					$memories = $this->view->memories( (int) $request['id'], $per_page, ( max( 1, (int) $request['page'] ) - 1 ) * $per_page );
					return RestController::answer( $memories ? Answer::ok( $memories + array( 'per_page' => $per_page ) ) : self::no_candidate() );
				},
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/recommendations/(?P<id>\d+)/decision',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'id'       => $number,
					'decision' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->shaped( $this->decisions->decide( (int) $request['id'], (string) $request['decision'], get_current_user_id() ) ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/recommendations/(?P<id>\d+)/send',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array( 'id' => $number ),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->shaped( $this->decisions->send( (int) $request['id'] ) ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/candidates/ticked',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'ids'    => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
					'action' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->ticked->apply( (array) $request['ids'], (string) $request['action'], get_current_user_id() ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/everyday-words/put-back-ticked',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'phrases' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'string' ),
					),
				),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->ticked->put_back( (array) $request['phrases'] ) ),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/everyday-words',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $may_view,
					'callback'            => fn() => RestController::answer( Answer::ok( array( 'words' => $this->view->everyday_words() ) ) ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $may_decide,
					'args'                => array( 'recommendation_id' => $number ),
					'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->decisions->set_aside( (int) $request['recommendation_id'], get_current_user_id() ) ),
				),
			)
		);

		register_rest_route(
			RestController::NAMESPACE,
			'/everyday-words/put-back',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_decide,
				'args'                => array(
					'phrase' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => fn( \WP_REST_Request $request ) => RestController::answer( $this->decisions->put_back( (string) $request['phrase'] ) ),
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
		if ( isset( $answer['recommendation'] ) && is_array( $answer['recommendation'] ) ) {
			$answer['suggestion'] = $this->view->suggestion( $answer['recommendation'] );
			unset( $answer['recommendation'] );
		}
		return $answer;
	}

	/** @return array{ok:bool,errors:array<int,array{code:string,message:string}>} */
	private static function no_candidate(): array {
		return Answer::refusal( 'not_found', 'The newest finished scan has no such candidate. Load the page again: a new scan may have finished.' );
	}
}
