<?php
/**
 * Index service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Internal\Cli\IndexCommand;
use GoodForge\InternalLinking\Internal\Rest\HealthController;
use GoodForge\InternalLinking\Internal\Rest\IndexController;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;

/**
 * The local index: its batch job, reindexing on save, the build and health routes and
 * `wp goodforge ila index`. Everything else is autowired.
 */
final class IndexServiceProvider implements ServiceProvider {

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
			BuildJob::class,
			PostWatcher::class,
			IndexController::class,
			HealthController::class,
			IndexCommand::class,
		];
	}
}
