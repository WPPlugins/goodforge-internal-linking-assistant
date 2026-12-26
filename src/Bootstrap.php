<?php
/**
 * Plugin bootstrap.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking;

use GoodForge\InternalLinking\Api\Api;
use GoodForge\InternalLinking\Api\Hooks;
use GoodForge\InternalLinking\Internal\Admin\AdminServiceProvider;
use GoodForge\InternalLinking\Internal\Index\IndexServiceProvider;
use GoodForge\InternalLinking\Internal\Index\PostWatcher;
use GoodForge\InternalLinking\Internal\Index\PostIndexer;
use GoodForge\InternalLinking\Internal\Lifecycle\LifecycleServiceProvider;
use GoodForge\InternalLinking\Internal\Report\BrokenTargets;
use GoodForge\InternalLinking\Internal\Report\LinkTargets;
use GoodForge\InternalLinking\Internal\Report\ReportServiceProvider;
use GoodForge\InternalLinking\Internal\Settings\SettingsServiceProvider;
use GoodForge\InternalLinking\Internal\Suggest\Suggester;
use GoodForge\InternalLinking\Internal\Suggest\SuggestServiceProvider;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\Kernel;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Requirements\WordPressRequirement;

/**
 * Wires the plugin. Every provider the plugin runs is listed here, in boot order (ADR 0003).
 */
final class Bootstrap {

	public const SLUG          = 'goodforge-internal-linking-assistant';
	public const SHORT_CODE    = 'ila';
	public const MIN_WORDPRESS = '7.0';
	private const PLUGIN_NAME  = 'GoodForge Internal Linking Assistant';
	private const PROVIDERS    = [
		LifecycleServiceProvider::class,
		SettingsServiceProvider::class,
		IndexServiceProvider::class,
		SuggestServiceProvider::class,
		ReportServiceProvider::class,
		AdminServiceProvider::class,
	];

	/**
	 * Builds the plugin context. Also used by uninstall.php, which runs without the kernel.
	 *
	 * @param string $file    Main plugin file.
	 * @param string $version Plugin version.
	 * @return PluginContext
	 */
	public static function context( string $file, string $version ): PluginContext {
		return new PluginContext(
			file: $file,
			version: $version,
			slug: self::SLUG,
			short_code: self::SHORT_CODE,
			root_namespace: __NAMESPACE__,
			name: self::PLUGIN_NAME,
		);
	}

	/**
	 * Boots the plugin on `plugins_loaded`.
	 *
	 * @param string $file    Main plugin file.
	 * @param string $version Plugin version.
	 * @return void
	 */
	public static function run( string $file, string $version ): void {
		$kernel = new Kernel(
			self::context( $file, $version ),
			self::PROVIDERS,
			[ new WordPressRequirement( self::MIN_WORDPRESS ) ]
		);

		$kernel->on_booted(
			static function ( Container $container ) use ( $version ): void {
				$api = new Api(
					$version,
					$container->get( LinkTargets::class ),
					$container->get( Suggester::class ),
					$container->get( PostWatcher::class ),
					$container->get( BrokenTargets::class ),
					$container->get( PostIndexer::class )
				);
				Api::set_booted( $api );
				self::expose_contract( $api );

				/**
				 * Fires once the free plugin has booted. The Pro add-on starts here.
				 *
				 * @param Api $api Public API of the free plugin.
				 */
				do_action( Hooks::LOADED, $api ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed constant from Api\Hooks.
			}
		);

		$kernel->run();
	}

	/**
	 * Link Health integration contract (plan 4.3), available only once the plugin has booted:
	 * the API version constant partners check first, and the `goodforge_ila_links_to` filter.
	 * `goodforge_ila_count_links_to()` is in src/functions.php.
	 *
	 * @param Api $api Public API.
	 * @return void
	 */
	private static function expose_contract( Api $api ): void {
		if ( ! defined( 'GOODFORGE_ILA_API_VERSION' ) ) {
			define( 'GOODFORGE_ILA_API_VERSION', Api::VERSION );
		}

		add_filter(
			Hooks::LINKS_TO,
			static fn ( mixed $links, mixed $url = '' ): array => is_string( $url ) ? $api->links_to( $url ) : [],
			10,
			2
		);
	}
}
