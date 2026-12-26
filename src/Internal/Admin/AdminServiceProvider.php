<?php
/**
 * Admin service provider.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Admin;

use GoodForge\InternalLinking\Internal\Settings\InsertCounter;
use GoodForge\InternalLinking\Internal\Settings\SettingsServiceProvider;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\Notices;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\ReviewRequest;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\SuitePage;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Conditional;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Container;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\ServiceProvider;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Security\Nonce;

/**
 * The shared Tools > Link Health page, this plugin's tab on it, own-screen notices, the review
 * request, the link count columns in the posts lists, and the Site Health info section.
 *
 * Whichever Link Health plugin loads first registers the page (ADR 0023); this one always adds
 * its tab.
 */
final class AdminServiceProvider implements ServiceProvider, Conditional {

	/**
	 * Suite slug shared by the Link Health plugins.
	 */
	public const SUITE = 'link-health';

	/**
	 * Where "Leave a review" goes.
	 */
	public const REVIEW_URL = 'https://wordpress.org/support/plugin/goodforge-internal-linking-assistant/reviews/#new-post';

	/**
	 * Installs from this version on can see the review request; earlier (development) installs never do.
	 */
	public const REVIEW_SINCE = '1.0.0';

	/**
	 * {@inheritDoc}
	 */
	public static function is_needed(): bool {
		return is_admin();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Container $container The plugin's container.
	 * @return void
	 */
	public function register( Container $container ): void {
		$container->set(
			SuitePage::class,
			// Title as a closure: this runs on plugins_loaded, before translations may load.
			static fn (): SuitePage => new SuitePage( self::SUITE, static fn (): string => __( 'Link Health', 'goodforge-internal-linking-assistant' ) )
		);

		// One request on our own screen after 20 inserted suggestions; never anywhere else (plan 9).
		$container->set(
			ReviewRequest::class,
			static fn ( Container $c ): ReviewRequest => new ReviewRequest(
				$c->get( PluginContext::class ),
				$c->get( Notices::class ),
				$c->get( Nonce::class ),
				self::REVIEW_URL,
				$c->get( InsertCounter::class )->reached( ... ),
				self::REVIEW_SINCE,
				SettingsServiceProvider::CAPABILITY
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function hookables(): array {
		return [
			Notices::class,
			SuitePage::class,
			IndexTab::class,
			LinkColumns::class,
			ReviewRequest::class,
			SiteHealthInfo::class,
		];
	}
}
