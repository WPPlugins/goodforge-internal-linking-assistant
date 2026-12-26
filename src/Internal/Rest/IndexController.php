<?php
/**
 * Index REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Index\IndexBuilder;
use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `goodforge/v1/ila/index`: the build status (GET, which also keeps a stalled build moving) and the
 * build controls (POST with `action` start, pause or resume). Administrators only.
 */
final class IndexController extends RestController {

	public const CAPABILITY = 'manage_options';

	private const ACTIONS = [ 'start', 'pause', 'resume' ];

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param IndexBuilder  $builder Index build control.
	 */
	public function __construct( PluginContext $context, private readonly IndexBuilder $builder ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'index';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $method HTTP method.
	 * @return string
	 */
	protected function required_capability( string $method ): string {
		return self::CAPABILITY;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			PluginContext::REST_NAMESPACE,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_status' ],
					'permission_callback' => [ $this, 'check_permission' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'control' ],
					'permission_callback' => [ $this, 'check_permission' ],
					'args'                => [
						'action' => [
							'description' => __( 'What to do with the index build.', 'goodforge-internal-linking-assistant' ),
							'type'        => 'string',
							'enum'        => self::ACTIONS,
							'required'    => true,
						],
					],
				],
			]
		);
	}

	/**
	 * GET: build status. Runs a batch when the build is stalled (see IndexBuilder::keep_moving()).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function get_status( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$this->builder->keep_moving();
		} catch ( Throwable $error ) {
			return $this->error( 'index_failed', $error->getMessage(), 500 );
		}

		return new WP_REST_Response( self::payload( $this->builder->state() ) );
	}

	/**
	 * POST: start, pause or resume the build.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function control( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$state = match ( (string) $request->get_param( 'action' ) ) {
				'start'  => $this->builder->start(),
				'pause'  => $this->builder->pause(),
				default  => $this->builder->resume(),
			};
		} catch ( Throwable $error ) {
			return $this->error( 'index_failed', $error->getMessage(), 500 );
		}

		return new WP_REST_Response( self::payload( $state ) );
	}

	/**
	 * Response body.
	 *
	 * @param IndexState $state State.
	 * @return array{status: string, done: int, total: int, percent: int, started: int, finished: int}
	 */
	private static function payload( IndexState $state ): array {
		return [
			'status'   => $state->status,
			'done'     => $state->done,
			'total'    => $state->total,
			'percent'  => $state->percent(),
			'started'  => (int) $state->started,
			'finished' => (int) $state->finished,
		];
	}
}
