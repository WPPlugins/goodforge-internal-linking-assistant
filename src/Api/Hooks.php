<?php
/**
 * Public hook names.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Api;

/**
 * Every public action and filter of the free plugin (ADR 0004, 0012). See docs/hooks.md.
 */
final class Hooks {

	/**
	 * Action. Fires once the plugin has booted with all requirements met.
	 *
	 * Arguments: Api $api.
	 */
	public const LOADED = 'goodforge_ila_loaded';

	/**
	 * Filter. Post types the index covers. Only published posts of these types are indexed and
	 * suggested. Types that aren't registered are dropped.
	 *
	 * Arguments: list<string> $post_types (default `[ 'post', 'page' ]`).
	 */
	public const POST_TYPES = 'goodforge_ila_post_types';

	/**
	 * Action. Fires once when a full index build completes.
	 *
	 * Arguments: int $posts (number of posts indexed).
	 */
	public const INDEX_COMPLETED = 'goodforge_ila_index_completed';

	/**
	 * Filter, used as an API by other plugins: `apply_filters( 'goodforge_ila_links_to', [], $url )`
	 * returns the internal links pointing at an address (Api::links_to()), or the default when
	 * the plugin isn't active. The plugin's own callback runs at priority 10 and replaces the value.
	 *
	 * Arguments: list<array{source_id: int, anchor: string}> $links, string $url.
	 */
	public const LINKS_TO = 'goodforge_ila_links_to';

	/**
	 * Filter. Whether a published post of an indexed type goes into the index, so it can be
	 * suggested and get suggestions. Return false to leave it out (the Pro add-on leaves out
	 * WooCommerce products hidden from the catalog and search). Since API 0.3.0.
	 *
	 * Arguments: bool $indexable (default true), int $post_id, string $post_type.
	 */
	public const INDEXABLE = 'goodforge_ila_indexable';
}
