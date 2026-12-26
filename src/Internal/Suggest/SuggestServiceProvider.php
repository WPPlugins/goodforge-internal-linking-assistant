<?php
/**
 * Suggestions service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Suggest;

use GoodForge\InternalLinking\Internal\Editor\EditorAssets;
use GoodForge\InternalLinking\Internal\Rest\SuggestionsController;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;

/**
 * Link suggestions: the REST route and the editor sidebar. Everything is autowired.
 */
final class SuggestServiceProvider implements ServiceProvider {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 * @return void
	 */
	public function register( Container $container ): void {
	}

	/**
	 * {@inheritDoc}
	 */
	public function hookables(): array {
		return [
			SuggestionsController::class,
			EditorAssets::class,
		];
	}
}
