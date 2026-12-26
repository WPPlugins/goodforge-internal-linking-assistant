<?php
/**
 * Global functions of the Link Health integration contract (plan 4.3). Loaded by the main plugin
 * file, inside WordPress only; see docs/hooks.md.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

use GoodForge\InternalLinking\Api\Api;

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'goodforge_ila_count_links_to' ) ) {
	/**
	 * Number of internal links pointing at an address on this site (Api::count_links_to()).
	 * Check `GOODFORGE_ILA_API_VERSION` before calling: the function returns 0 when the plugin
	 * didn't boot.
	 *
	 * @param string $url Absolute or root-relative address on this site.
	 * @return int
	 */
	function goodforge_ila_count_links_to( string $url ): int {
		$api = Api::booted();

		return null === $api ? 0 : $api->count_links_to( $url );
	}
}
