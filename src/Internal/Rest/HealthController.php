<?php
/**
 * Index health REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Index\IndexHealth;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET goodforge/v1/ila/health`: the index health facts and problems (F1e). Administrators only:
 * the facts include server details.
 */
final class HealthController extends RestController {

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param IndexHealth   $health  Index health.
	 */
	public function __construct( PluginContext $context, private readonly IndexHealth $health ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'health';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $method HTTP method.
	 * @return string
	 */
	protected function required_capability( string $method ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature defined by RestController.
		return 'manage_options';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			PluginContext::REST_NAMESPACE,
			'/' . $this->rest_base,
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_health' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Facts and problems.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function get_health( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
		return new WP_REST_Response( $this->health->report() );
	}
}
