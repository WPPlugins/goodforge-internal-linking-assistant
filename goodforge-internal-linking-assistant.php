<?php
/**
 * Plugin Name:       GoodForge Internal Linking Assistant
 * Plugin URI:        https://plugins.aj-ua.com/internal-linking-assistant/
 * Description:       Internal link suggestions from your own content as you write, plus orphan pages and every internal link, from an index built in minutes.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            GoodForge
 * Author URI:        https://plugins.aj-ua.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       goodforge-internal-linking-assistant
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

/*
 * This file must parse on old PHP versions so it can explain the problem instead of
 * crashing the site: no syntax newer than PHP 7.0 here (ADR 0001).
 */

defined( 'ABSPATH' ) || exit;

define( 'GOODFORGE_ILA_FILE', __FILE__ );
define( 'GOODFORGE_ILA_VERSION', '1.0.0' );

if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	/**
	 * Explains that the PHP version is too old. The plugin stays active but does nothing.
	 *
	 * @return void
	 */
	function goodforge_ila_php_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: Required PHP version, 2: Installed PHP version. */
					__( 'GoodForge Internal Linking Assistant is not running: it requires PHP %1$s or later, and this site runs PHP %2$s.', 'goodforge-internal-linking-assistant' ),
					'8.1',
					PHP_VERSION
				)
			)
		);
	}

	add_action( 'admin_notices', 'goodforge_ila_php_notice' );
	return;
}

if ( ! is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) || ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	/**
	 * Explains that the plugin's dependencies are missing (a source checkout without `composer install`).
	 *
	 * @return void
	 */
	function goodforge_ila_build_notice() {
		if ( current_user_can( 'activate_plugins' ) ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'GoodForge Internal Linking Assistant is not running: its dependencies are missing. Run "composer install" in the plugin folder.', 'goodforge-internal-linking-assistant' )
			);
		}
	}

	add_action( 'admin_notices', 'goodforge_ila_build_notice' );
	return;
}

require_once __DIR__ . '/vendor-prefixed/autoload.php';
require_once __DIR__ . '/vendor/autoload.php';

// Global functions of the integration contract (goodforge_ila_count_links_to()). Not a Composer
// `files` entry: Composer's autoloader also runs outside WordPress (PHPStan, test bootstraps),
// where the file's direct-access guard would stop the process.
require_once __DIR__ . '/src/functions.php';

// Action Scheduler isn't bundled with WordPress. Loading it here, unscoped, lets it pick the newest
// copy among all active plugins (ADR 0010).
require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';

\GoodForge\InternalLinking\Bootstrap::run( GOODFORGE_ILA_FILE, GOODFORGE_ILA_VERSION );
