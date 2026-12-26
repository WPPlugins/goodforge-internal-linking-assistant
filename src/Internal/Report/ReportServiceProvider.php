<?php
/**
 * Report service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Rest\LinksController;
use GoodForge\InternalLinking\Internal\Rest\OrphansController;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;

/**
 * Reports over the index: orphan and weakly linked pages, and the link audit list. Everything is autowired.
 */
final class ReportServiceProvider implements ServiceProvider {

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
			OrphansController::class,
			LinksController::class,
		];
	}
}
