<?php
/**
 * Public API.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Api;

use GoodForge\InternalLinking\Internal\Index\PostIndexer;
use GoodForge\InternalLinking\Internal\Index\PostWatcher;
use GoodForge\InternalLinking\Internal\Report\BrokenTargets;
use GoodForge\InternalLinking\Internal\Report\LinkTargets;
use GoodForge\InternalLinking\Internal\Suggest\Suggester;
use Throwable;

/**
 * Public API of the free plugin, passed to the `goodforge_ila_loaded` action (ADR 0012).
 *
 * The Pro add-on and the Redirects plugin depend on this class, on Hooks, on the function
 * `goodforge_ila_count_links_to()` and on the constant `GOODFORGE_ILA_API_VERSION` (see
 * docs/hooks.md). Nothing else in the plugin is public. Methods are only added in minor API
 * versions and removed in major ones.
 */
final class Api {

	/**
	 * Version of this API (SemVer), independent of the plugin version. Stays below 1.0.0 until
	 * the free plugin's first release; the Link Health integration contract checks it (plan 4.3)
	 * through `GOODFORGE_ILA_API_VERSION`.
	 *
	 * 0.2.0: links pointing at an address (count_links_to(), links_to(), `goodforge_ila_links_to`).
	 * 0.3.0: posts that should link to a post (link_sources()), reindex(), the
	 * `goodforge_ila_indexable` filter, broken link destinations (broken_targets(),
	 * broken_links()) and address_key().
	 */
	public const VERSION = '0.3.0';

	/**
	 * Most links links_to() returns by default.
	 */
	public const DEFAULT_LINKS = 100;

	/**
	 * Most sources link_sources() returns.
	 */
	public const MAX_SOURCES = 50;

	/**
	 * The API of the booted plugin, for the global functions.
	 *
	 * @var self|null
	 */
	private static ?self $booted = null;

	/**
	 * Creates the API.
	 *
	 * @param string        $plugin_version Version of the free plugin.
	 * @param LinkTargets   $targets        Links pointing at an address.
	 * @param Suggester     $suggester      Link suggestions.
	 * @param PostWatcher   $watcher        Index updates for one post.
	 * @param BrokenTargets $broken         Broken link destinations.
	 * @param PostIndexer   $indexer        Address rules of the index.
	 */
	public function __construct(
		private readonly string $plugin_version,
		private readonly LinkTargets $targets,
		private readonly Suggester $suggester,
		private readonly PostWatcher $watcher,
		private readonly BrokenTargets $broken,
		private readonly PostIndexer $indexer,
	) {
	}

	/**
	 * Marks this API as the booted plugin's. Called once by the plugin's bootstrap.
	 *
	 * @internal
	 *
	 * @param self $api API.
	 * @return void
	 */
	public static function set_booted( self $api ): void {
		self::$booted = $api;
	}

	/**
	 * The booted plugin's API, or null when the plugin didn't boot (requirements not met).
	 *
	 * @return self|null
	 */
	public static function booted(): ?self {
		return self::$booted;
	}

	/**
	 * Returns the free plugin's version.
	 *
	 * @return string
	 */
	public function plugin_version(): string {
		return $this->plugin_version;
	}

	/**
	 * Number of internal links pointing at an address: links written to that address (even when
	 * no post has it, as on a 404), and links that resolve to the post it belongs to. 0 for
	 * addresses that can't be posts, and when the index can't be read. Reflects the index, which
	 * covers published posts of the indexed types.
	 *
	 * @param string $url Absolute or root-relative address on this site.
	 * @return int
	 */
	public function count_links_to( string $url ): int {
		try {
			return $this->targets->count( $url );
		} catch ( Throwable ) {
			return 0;
		}
	}

	/**
	 * Internal links pointing at an address (same rules as count_links_to()), oldest linking post
	 * first.
	 *
	 * @param string $url   Absolute or root-relative address on this site.
	 * @param int    $limit Most links to return, 1 to 500.
	 * @return list<array{source_id: int, anchor: string}> Linking post and the link's words.
	 */
	public function links_to( string $url, int $limit = self::DEFAULT_LINKS ): array {
		try {
			return $this->targets->links( $url, $limit );
		} catch ( Throwable ) {
			return [];
		}
	}

	/**
	 * Published posts that should link to a post, best first: posts that share its rarest terms
	 * and don't link to it yet, each with the words in its own text that name the post: phrases
	 * made of the post's title words, by the editor's anchor rules. Anchors are only taken from
	 * paragraphs and list items, outside existing links, where a link can be added. Since API 0.3.0.
	 *
	 * @param int $target_id Post to link to: a published post of an indexed type.
	 * @param int $limit     Most sources to return, 1 to MAX_SOURCES.
	 * @return list<array{source_id: int, score: float, anchor: string, matched: list<string>}> Linking post, relevance, the words to link and the shared phrases as written in it.
	 */
	public function link_sources( int $target_id, int $limit = 10 ): array {
		try {
			return $this->suggester->sources( $target_id, max( 1, min( self::MAX_SOURCES, $limit ) ) );
		} catch ( Throwable ) {
			return [];
		}
	}

	/**
	 * Brings one post's index rows up to date, as saving it would: indexed when it's a published
	 * post of an indexed type that `goodforge_ila_indexable` allows, removed otherwise. For changes
	 * the index can't see on save, such as WooCommerce writing a product's visibility after
	 * `save_post`. Since API 0.3.0.
	 *
	 * @param int $post_id Post ID. Unknown posts and types the index doesn't cover are ignored.
	 * @return void
	 */
	public function reindex( int $post_id ): void {
		$post = get_post( $post_id );
		if ( null !== $post ) {
			$this->watcher->reindex( $post );
		}
	}

	/**
	 * Internal links that lead nowhere useful, one row per destination, most linking posts first:
	 * `missing` (nothing has the address), `moved` (it's the old slug of a published post, named
	 * in `moved_to`) or `unpublished` (the post is trashed, a draft, private, pending or
	 * scheduled; its status is in `status`). Since API 0.3.0.
	 *
	 * @param int $page     Page number, from 1.
	 * @param int $per_page Destinations per page, 1 to 100.
	 * @return array{total: int, items: list<array{id: string, address: string, reason: string, status: string, target_id: int, title: string, moved_to: array{id: int, title: string, url: string}|null, links: int, sources: int}>} `id` is opaque: pass it to broken_links().
	 */
	public function broken_targets( int $page = 1, int $per_page = 20 ): array {
		try {
			return $this->broken->query( $page, $per_page );
		} catch ( Throwable ) {
			return [
				'total' => 0,
				'items' => [],
			];
		}
	}

	/**
	 * The links to one broken destination: the address keys they were written with (compare
	 * with address_key()) and each link's post and words. Since API 0.3.0.
	 *
	 * @param string $id    Destination ID from broken_targets().
	 * @param int    $limit Most links, 1 to 500.
	 * @return array{keys: list<string>, links: list<array{source_id: int, anchor: string}>}|null Null when the destination isn't broken (anymore) or the index can't be read.
	 */
	public function broken_links( string $id, int $limit = self::DEFAULT_LINKS ): ?array {
		try {
			return $this->broken->links( $id, $limit );
		} catch ( Throwable ) {
			return null;
		}
	}

	/**
	 * The index's key for an address: two addresses with the same key lead to the same post or
	 * the same missing address, by the index's rules (`?p=` and `page_id=`, the last path
	 * segment, relative or absolute). The format is opaque. Since API 0.3.0.
	 *
	 * @param string $url Address, HTML entities decoded.
	 * @return string|null Null for addresses that can't be posts: other sites, anchors, files, archives, wp-admin.
	 */
	public function address_key( string $url ): ?string {
		$key = $this->indexer->key_for_url( $url );

		return null === $key ? null : PostIndexer::stored_key( $key );
	}
}
