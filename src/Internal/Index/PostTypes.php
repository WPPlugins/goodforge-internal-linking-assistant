<?php
/**
 * Indexed post types.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Api\Hooks;

/**
 * The post types the index covers: posts and pages by default, changed through the
 * `goodforge_ila_post_types` filter (the Pro add-on adds custom post types, P3), and the
 * `goodforge_ila_indexable` filter that can leave single posts out.
 */
final class PostTypes {

	/**
	 * Indexed post types that are registered.
	 *
	 * @return list<string>
	 */
	public function all(): array {
		/**
		 * Filters the post types the index covers.
		 *
		 * @param list<string> $post_types Post type names.
		 */
		$types = apply_filters( Hooks::POST_TYPES, [ 'post', 'page' ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed constant from Api\Hooks.
		if ( ! is_array( $types ) ) {
			return [];
		}

		return array_values( array_unique( array_filter( $types, static fn ( mixed $type ): bool => is_string( $type ) && post_type_exists( $type ) ) ) );
	}

	/**
	 * Whether a published post of an indexed type goes into the index (`goodforge_ila_indexable`).
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Its post type.
	 * @return bool
	 */
	public function indexable( int $post_id, string $post_type ): bool {
		/**
		 * Filters whether a published post of an indexed type goes into the index.
		 *
		 * @param bool   $indexable Default true.
		 * @param int    $post_id   Post ID.
		 * @param string $post_type Post type.
		 */
		return false !== apply_filters( Hooks::INDEXABLE, true, $post_id, $post_type ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed constant from Api\Hooks.
	}
}
