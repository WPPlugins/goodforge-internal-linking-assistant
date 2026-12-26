<?php
/**
 * Block editor assets.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Editor;

use GoodForge\InternalLinking\Internal\Admin\AdminServiceProvider;
use GoodForge\InternalLinking\Internal\Admin\IndexTab;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\AssetLoader;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\SuitePage;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * Loads the suggestions sidebar in the block editor, for indexed post types only (F2a, F2e).
 * The sidebar is a normal editor panel: nothing opens by itself, and closing it keeps it closed.
 */
final class EditorAssets implements Hookable {

	/**
	 * Creates the loader.
	 *
	 * @param PluginContext $context    Plugin context.
	 * @param AssetLoader   $assets     Asset loader.
	 * @param PostTypes     $post_types Indexed post types.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly AssetLoader $assets,
		private readonly PostTypes $post_types,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue' ] );
	}

	/**
	 * Enqueues the sidebar with its boot data.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || ! in_array( $screen->post_type, $this->post_types->all(), true ) ) {
			return;
		}

		$handle = $this->assets->enqueue( 'editor' );
		if ( null === $handle ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			'window.goodforgeIlaEditor = ' . wp_json_encode(
				[
					'suggestionsPath' => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'suggestions' ),
					'insertedPath'    => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'inserted' ),
					'indexUrl'        => current_user_can( SuitePage::CAPABILITY ) ? SuitePage::tab_url( AdminServiceProvider::SUITE, IndexTab::SLUG ) : '',
				]
			) . ';',
			'before'
		);
	}
}
