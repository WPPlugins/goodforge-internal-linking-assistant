<?php
/**
 * Orphan report REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Internal\Report\OrphanReport;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET goodforge/v1/ila/orphans`: one page of the orphan and weakly linked pages report (F3), with
 * the index status, so the screen can say when numbers are still incomplete. Administrators only,
 * like the Link Health page.
 */
final class OrphansController extends RestController {

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param OrphanReport  $report  Report.
	 */
	public function __construct( PluginContext $context, private readonly OrphanReport $report ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'orphans';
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
					'max_inbound' => [
						'description' => __( 'Highest number of linking posts to list: 0 for orphans only, 1 to add weakly linked posts.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'enum'        => [ 0, 1 ],
						'default'     => 1,
					],
					'post_type'   => [
						'description' => __( 'Post type, empty for all indexed types.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'string',
						'default'     => '',
						'pattern'     => '^[a-z0-9_-]*$',
					],
					'category'    => [
						'description' => __( 'Category ID, 0 for all.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 0,
						'default'     => 0,
					],
					'page'        => [
						'description' => __( 'Page of results.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'default'     => 1,
					],
					'per_page'    => [
						'description' => __( 'Results per page.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => OrphanReport::MAX_PER_PAGE,
						'default'     => 20,
					],
				],
			]
		);
	}

	/**
	 * One page of the report.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function get_page( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		try {
			$result = $this->report->query(
				(int) $request->get_param( 'max_inbound' ),
				(string) $request->get_param( 'post_type' ),
				(int) $request->get_param( 'category' ),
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
