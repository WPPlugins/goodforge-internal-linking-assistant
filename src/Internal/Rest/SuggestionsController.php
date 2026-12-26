<?php
/**
 * Suggestions REST route.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Rest;

use GoodForge\InternalLinking\Internal\Suggest\Suggester;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\RestController;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `POST goodforge/v1/ila/suggestions`: link suggestions for the editor's current text. POST because
 * the body carries the unsaved title and content. Anyone who may edit the post may ask.
 */
final class SuggestionsController extends RestController {

	/**
	 * Creates the controller.
	 *
	 * @param PluginContext $context   Plugin context.
	 * @param Suggester     $suggester Suggester.
	 */
	public function __construct( PluginContext $context, private readonly Suggester $suggester ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function resource(): string {
		return 'suggestions';
	}

	/**
	 * {@inheritDoc}
	 *
	 * The route checks `edit_post` for the given post in check_permission(); this is the floor.
	 *
	 * @param string $method HTTP method.
	 * @return string
	 */
	protected function required_capability( string $method ): string {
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
				'callback'            => [ $this, 'suggest' ],
				'permission_callback' => [ $this, 'check_permission' ],
				'args'                => [
					'post_id' => [
						'description' => __( 'Post being edited.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'integer',
						'minimum'     => 1,
						'required'    => true,
					],
					'title'   => [
						'description' => __( 'Current title.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'string',
						'default'     => '',
					],
					'content' => [
						'description' => __( 'Current content.', 'goodforge-internal-linking-assistant' ),
						'type'        => 'string',
						'default'     => '',
					],
				],
			]
		);
	}

	/**
	 * Permission: the shared capability floor, then `edit_post` on this post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function check_permission( WP_REST_Request $request ): bool|WP_Error {
		$allowed = parent::check_permission( $request );
		if ( true !== $allowed ) {
			return $allowed;
		}

		if ( ! current_user_can( 'edit_post', (int) $request->get_param( 'post_id' ) ) ) {
			return $this->error( 'forbidden', __( 'Sorry, you are not allowed to edit this post.', 'goodforge-internal-linking-assistant' ), rest_authorization_required_code() );
		}

		return true;
	}

	/**
	 * Suggestions, or a 409 error while the index has never been built.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function suggest( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->suggester->is_ready() ) {
			return $this->error( 'index_not_built', __( 'The link index hasn’t been built yet.', 'goodforge-internal-linking-assistant' ), 409 );
		}

		try {
			$suggestions = $this->suggester->suggest(
				(int) $request->get_param( 'post_id' ),
				(string) $request->get_param( 'title' ),
				(string) $request->get_param( 'content' )
			);
		} catch ( Throwable $error ) {
			return $this->error( 'suggestions_failed', $error->getMessage(), 500 );
		}

		return new WP_REST_Response( [ 'suggestions' => $suggestions ] );
	}
}
