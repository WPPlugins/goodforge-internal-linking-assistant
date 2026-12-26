<?php
/**
 * Lifecycle service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Lifecycle;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Jobs\JobQueue;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Lifecycle\LifecycleManager;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Support\Logger;

/**
 * Version tracking, the index tables and data migrations (ADR 0011).
 *
 * The tables are created on install and re-applied on every upgrade. The first index build is
 * never started here: on a fresh site, Action Scheduler creates its own tables during the first
 * request that loads it, and an action queued in that same request is lost (gate G1). The build
 * starts from the index screen or a later request.
 *
 * Migrations are listed here in release order, for example `new Migration_0_2_0()`.
 */
final class LifecycleServiceProvider implements ServiceProvider {

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 * @return void
	 */
	public function register( Container $container ): void {
		$container->set(
			LifecycleManager::class,
			static fn ( Container $c ): LifecycleManager => new LifecycleManager(
				$c->get( PluginContext::class ),
				$c->get( JobQueue::class ),
				$c->get( Logger::class ),
				[],
				null,
				$c->get( IndexSchema::class )
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function hookables(): array {
		return [ LifecycleManager::class ];
	}
}
