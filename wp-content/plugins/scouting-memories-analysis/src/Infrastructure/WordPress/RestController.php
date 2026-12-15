<?php
namespace ScoutingMemories\Analysis\Infrastructure\WordPress;

use ScoutingMemories\Analysis\Application\Scan\ScanService;
use ScoutingMemories\Analysis\Domain\Scan\ScanStage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The addresses the dashboard screen calls to run a scan (namespace sm-analysis/v1).
 *
 * One job: let a signed-in person with the right role start a scan, ask for its next step,
 * cancel it, and see how far it is. Every address checks the person's right; none is open
 * to the public. The work itself is the scan service's.
 */
final class RestController {

	public const NAMESPACE = 'sm-analysis/v1';

	private const HTTP = array(
		'not_allowed'      => 403,
		'not_found'        => 404,
		'invalid'          => 400,
		'conflict'         => 409,
		'busy'             => 409,
		'version_mismatch' => 409,
	);

	public function __construct( private ScanService $scans ) {}

	public function register(): void {
		$may_run  = static fn(): bool => current_user_can( Capabilities::RUN_SCANS );
		$may_view = static fn(): bool => current_user_can( Capabilities::VIEW_REPORTS );

		register_rest_route(
			self::NAMESPACE,
			'/scan',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $may_view,
					'callback'            => fn() => self::answer(
						array(
							'ok'     => true,
							'errors' => array(),
							'run'    => $this->scans->progress(),
						)
					),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $may_run,
					'args'                => array(
						'mode' => array(
							'type'              => 'string',
							'default'           => ScanStage::MODE_FULL,
							'validate_callback' => static fn( $mode ): bool => is_string( $mode ) && ScanStage::is_mode( $mode ),
						),
					),
					'callback'            => fn( \WP_REST_Request $request ) => self::answer( $this->scans->start( (string) $request['mode'], get_current_user_id() ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/scan/step',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_run,
				'callback'            => fn() => self::answer( $this->scans->step() ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/scan/cancel',
			array(
				'methods'             => 'POST',
				'permission_callback' => $may_run,
				'callback'            => fn() => self::answer( $this->scans->cancel() ),
			)
		);
	}

	/**
	 * An answer in the shape of contract 5.7 as a REST response, with the HTTP code that
	 * fits its first error.
	 *
	 * @param array<string,mixed> $answer
	 */
	public static function answer( array $answer ): \WP_REST_Response {
		$status = ! empty( $answer['ok'] ) ? 200 : ( self::HTTP[ $answer['errors'][0]['code'] ?? '' ] ?? 400 );
		return new \WP_REST_Response( $answer, $status );
	}
}
