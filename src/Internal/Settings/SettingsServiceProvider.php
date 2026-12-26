<?php
/**
 * Settings service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Settings;

use GoodForge\InternalLinking\Internal\Rest\InsertedController;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Rest\OptionStoreController;

/**
 * The settings route (`goodforge/v1/ila/settings`, administrators) and the inserted suggestion
 * route. Not admin-only: REST requests don't run in wp-admin.
 */
final class SettingsServiceProvider implements ServiceProvider {

	/**
	 * Capability for reading and changing the settings.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 * @return void
	 */
	public function register( Container $container ): void {
		$container->set(
			OptionStoreController::class,
			static fn ( Container $c ): OptionStoreController => new OptionStoreController(
				$c->get( PluginContext::class ),
				$c->get( SettingsStore::class ),
				'settings',
				self::CAPABILITY
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function hookables(): array {
		return [
			OptionStoreController::class,
			InsertedController::class,
		];
	}
}
