<?php
/**
 * Link audit REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Internal\Report\LinkAudit;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET goodforge/v1/ila/links`: one page of the link audit list (F4), with the index status.
 * Administrators only, like the Link Health page.
 */
final class LinksController extends RestController {

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param LinkAudit     $audit   Report.
	 */
	public function __construct( PluginContext $context, private readonly LinkAudit $audit ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'links';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $method HTTP method.
	 * @return string
	 */
	protected function required_capability( string $method ): string {
		return IndexController::CAPABILITY;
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
				'callback'            => [ $this, 'get_page' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'search'   => [
						'description' => __( 'Text to find in the link words, the titles or a missing address.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'string',
						'default'     => '',
						'maxLength'   => 200,
					],
					'status'   => [
						'description' => __( 'All links, or only links to a missing page.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'string',
						'enum'        => [ LinkAudit::ALL, LinkAudit::UNRESOLVED ],
						'default'     => LinkAudit::ALL,
					],
					'page'     => [
						'description' => __( 'Page of results.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'default'     => 1,
					],
					'per_page' => [
						'description' => __( 'Results per page.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => LinkAudit::MAX_PER_PAGE,
						'default'     => 20,
					],
				],
			]
		);
	}

	/**
	 * One page of the list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function get_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$result = $this->audit->query(
				(string) $request->get_param( 'search' ),
				(string) $request->get_param( 'status' ),
				(int) $request->get_param( 'page' ),
				(int) $request->get_param( 'per_page' )
			);
		} catch ( Throwable $error ) {
			return $this->error( 'report_failed', $error->getMessage(), 500 );
		}

		return new WP_REST_Response(
			$result + [ 'index' => IndexState::load( $this->context )->status ]
		);
	}
}
