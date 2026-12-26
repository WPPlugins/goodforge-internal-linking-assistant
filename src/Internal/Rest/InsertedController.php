<?php
/**
 * Inserted suggestion REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Settings\InsertCounter;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `POST goodforge/v1/ila/inserted`: the editor reports one suggestion inserted with one click, for
 * the review request's threshold. Anyone who can edit posts.
 */
final class InsertedController extends RestController {

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param InsertCounter $counter Inserted suggestions count.
	 */
	public function __construct( PluginContext $context, private readonly InsertCounter $counter ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'inserted';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $method HTTP method.
	 * @return string
	 */
	protected function required_capability( string $method ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Signature defined by RestController.
		return 'edit_posts';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_routes(): void {
		register_rest_route(
			PluginContext::REST_NAMESPACE,
			'/' . $this->rest_base,
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'record' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Counts one inserted suggestion.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function record( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
		return new WP_REST_Response( [ 'count' => $this->counter->add() ] );
	}
}
