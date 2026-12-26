<?php
/**
 * Writes posts into the index tables.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The index lives in our own tables (plan 4.4). Table names come from IndexSchema; every value is prepared row by row before the multi-row statements are joined. Results aren't cached: the index is the cache.

/**
 * Replaces the term and link rows of a set of posts in one pass: one delete per table, multi-row
 * inserts, and one query that resolves every linked URL of the set to a post ID.
 */
final class PostIndexer {

	private const TERM_ROWS_PER_INSERT = 1000;
	private const LINK_ROWS_PER_INSERT = 500;
	private const ANCHOR_LENGTH        = 190;
	private const KEY_LENGTH           = 200;

	/**
	 * Creates the indexer.
	 *
	 * @param IndexSchema $schema    Index tables.
	 * @param Tokenizer   $tokenizer Tokenizer.
	 */
	public function __construct(
		private readonly IndexSchema $schema,
		private readonly Tokenizer $tokenizer,
	) {
	}

	/**
	 * Indexes posts, replacing any rows they already have.
	 *
	 * @param list<object{ID: int|string, post_title: string, post_content: string}> $posts      Posts.
	 * @param list<string>                                                           $post_types Post types links may point to.
	 * @return array{terms: int, links: int} Rows written.
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function index( array $posts, array $post_types ): array {
		global $wpdb;

		if ( [] === $posts ) {
			return [
				'terms' => 0,
				'links' => 0,
			];
		}

		$term_rows = [];
		$links     = [];
		foreach ( $posts as $post ) {
			$post_id = (int) $post->ID;
			foreach ( $this->tokenizer->terms( (string) $post->post_title, (string) $post->post_content ) as $term => $info ) {
				$term_rows[] = $wpdb->prepare(
					'(%d,%d,%d,%d)',
					$this->tokenizer->hash( (string) $term ),
					$post_id,
					min( 65535, (int) round( $info['weight'] * 10 ) ),
					$info['in_title'] ? 1 : 0
				);
			}
			foreach ( $this->links( (string) $post->post_content ) as $link ) {
				$links[] = [ $post_id ] + $link;
			}
		}

		$this->remove( array_map( static fn ( object $post ): int => (int) $post->ID, $posts ) );

		$terms_table   = $this->schema->table( IndexSchema::TERMS );
		$written_terms = 0;
		foreach ( array_chunk( $term_rows, self::TERM_ROWS_PER_INSERT ) as $chunk ) {
			$written_terms += (int) $wpdb->query( "INSERT IGNORE INTO {$terms_table} (term_hash, post_id, weight, in_title) VALUES " . implode( ',', $chunk ) );
			$this->check( 'insert terms' );
		}

		// Unresolved links are kept with target 0 and their key, and resolved when the target is
		// published (resolve_pending()). Links to the post itself aren't kept.
		$link_rows = [];
		$targets   = $this->resolve( $links, $post_types );
		foreach ( $links as $link ) {
			$target = $targets[ $link['key'] ] ?? 0;
			if ( $target !== $link[0] && 'id:' . $link[0] !== $link['key'] ) {
				$link_rows[] = $wpdb->prepare( '(%d,%d,%s,%s)', $link[0], $target, $link['anchor'], self::stored_key( $link['key'] ) );
			}
		}

		$links_table   = $this->schema->table( IndexSchema::LINKS );
		$written_links = 0;
		foreach ( array_chunk( $link_rows, self::LINK_ROWS_PER_INSERT ) as $chunk ) {
			$written_links += (int) $wpdb->query( "INSERT INTO {$links_table} (source_id, target_id, anchor, target_key) VALUES " . implode( ',', $chunk ) );
			$this->check( 'insert links' );
		}

		return [
			'terms' => $written_terms,
			'links' => $written_links,
		];
	}

	/**
	 * Removes posts from the index: their terms and the links they contain.
	 *
	 * @param list<int> $post_ids Post IDs.
	 * @return void
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function remove( array $post_ids ): void {
		global $wpdb;

		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		if ( [] === $post_ids ) {
			return;
		}

		$in = implode( ',', $post_ids );
		$wpdb->query( "DELETE FROM {$this->schema->table( IndexSchema::TERMS )} WHERE post_id IN ({$in})" );
		$this->check( 'delete terms' );
		$wpdb->query( "DELETE FROM {$this->schema->table( IndexSchema::LINKS )} WHERE source_id IN ({$in})" );
		$this->check( 'delete links' );
	}

	/**
	 * Post IDs a text links to, resolved like the index resolves links (published posts of the
	 * given types). Used for content that isn't saved yet, such as the editor's current text.
	 *
	 * @param string       $content    Post content.
	 * @param list<string> $post_types Post types links may point to.
	 * @return list<int>
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function linked_ids( string $content, array $post_types ): array {
		return array_values( array_unique( $this->resolve( $this->links( $content ), $post_types ) ) );
	}

	/**
	 * Points links that were waiting for this post at it: links written to its slug or ID before it
	 * was published (F3). Call when a post is published.
	 *
	 * @param int    $post_id   Published post.
	 * @param string $post_name Its slug.
	 * @return int Links resolved.
	 *
	 * @throws RuntimeException When the query fails.
	 */
	public function resolve_pending( int $post_id, string $post_name ): int {
		global $wpdb;

		$keys = [ 'id:' . $post_id ];
		if ( '' !== $post_name ) {
			$keys[] = self::stored_key( 'slug:' . $post_name );
		}

		$resolved = (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET target_id = %d WHERE target_id = 0 AND source_id <> %d AND target_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')',
				array_merge( [ $this->schema->table( IndexSchema::LINKS ), $post_id, $post_id ], $keys )
			)
		);
		$this->check( 'resolve pending links' );

		return $resolved;
	}

	/**
	 * Makes links to a post unresolved again, so a later post with the same slug picks them up.
	 * Call when a post is deleted.
	 *
	 * @param int $post_id Deleted post.
	 * @return void
	 *
	 * @throws RuntimeException When the query fails.
	 */
	public function unresolve( int $post_id ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET target_id = 0 WHERE target_id = %d', $this->schema->table( IndexSchema::LINKS ), $post_id ) );
		$this->check( 'unresolve links' );
	}

	/**
	 * Empties both tables before a full build.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function clear(): void {
		global $wpdb;

		foreach ( [ IndexSchema::TERMS, IndexSchema::LINKS ] as $table ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $this->schema->table( $table ) ) );
			$this->check( 'truncate ' . $table );
		}
	}

	/**
	 * Internal link candidates of a post: the post ID from `?p=` or `page_id=`, otherwise the last
	 * path segment as a slug. Links to other hosts, anchors and non-HTTP schemes are skipped.
	 *
	 * @param string $content Post content.
	 * @return list<array{key: string, anchor: string}> `key` is `id:<n>` or `slug:<name>`.
	 */
	private function links( string $content ): array {
		if ( ! preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', $content, $matches, PREG_SET_ORDER ) ) {
			return [];
		}

		$links = [];
		foreach ( $matches as $match ) {
			$key = $this->key_for_url( html_entity_decode( $match[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			if ( null === $key ) {
				continue;
			}

			$links[] = [
				'key'    => $key,
				'anchor' => mb_substr( trim( html_entity_decode( wp_strip_all_tags( $match[3] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ), 0, self::ANCHOR_LENGTH ),
			];
		}

		return $links;
	}

	/**
	 * Lookup key of an address, as the links table stores it: `id:<n>` for `?p=` and `page_id=`,
	 * otherwise `slug:<name>` from the last path segment. Null for links to other hosts, anchors,
	 * non-HTTP schemes and addresses that can't be posts (see post_path()).
	 *
	 * @param string $href Address, relative or absolute, HTML entities decoded.
	 * @return string|null
	 */
	public function key_for_url( string $href ): ?string {
		$href  = trim( $href );
		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) || '' === $href || str_starts_with( $href, '#' ) ) {
			return null;
		}
		if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
			return null;
		}
		if ( isset( $parts['host'] ) && strtolower( $parts['host'] ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return null;
		}

		return $this->link_key( $parts );
	}

	/**
	 * A key as the links table stores it (cut to the column length).
	 *
	 * @param string $key Key from key_for_url().
	 * @return string
	 */
	public static function stored_key( string $key ): string {
		return substr( $key, 0, self::KEY_LENGTH );
	}

	/**
	 * Published post of the indexed types that a lookup key points at.
	 *
	 * @param string       $key        Key from key_for_url().
	 * @param list<string> $post_types Post types.
	 * @return int Post ID, 0 when none.
	 *
	 * @throws RuntimeException When the query fails.
	 */
	public function resolve_key( string $key, array $post_types ): int {
		return $this->resolve( [ [ 'key' => $key ] ], $post_types )[ $key ] ?? 0;
	}

	/**
	 * Lookup key of a parsed internal URL.
	 *
	 * @param array<string, mixed> $parts Result of wp_parse_url().
	 * @return string|null
	 */
	private function link_key( array $parts ): ?string {
		if ( isset( $parts['query'] ) && is_string( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );
			foreach ( [ 'p', 'page_id' ] as $arg ) {
				if ( isset( $query[ $arg ] ) && is_numeric( $query[ $arg ] ) && (int) $query[ $arg ] > 0 ) {
					return 'id:' . (int) $query[ $arg ];
				}
			}
		}

		$segments = $this->post_path( (string) ( $parts['path'] ?? '' ) );
		if ( [] === $segments ) {
			return null;
		}

		$slug = sanitize_title( rawurldecode( (string) end( $segments ) ) );

		return '' === $slug ? null : 'slug:' . $slug;
	}

	/**
	 * Path segments of a URL that can point at a post, relative to the site's home path. Empty for
	 * addresses that can't be posts: the home page, WordPress system paths (wp-admin, wp-content,
	 * wp-includes, wp-json, wp-login.php, xmlrpc.php), files, feeds, and category, tag, author,
	 * search, comment, pagination and date archives. A trailing page number (`/post/2/`) and an
	 * `.html` or `.htm` permalink ending are dropped, so those still point at the post.
	 *
	 * @param string $path URL path.
	 * @return list<string>
	 */
	private function post_path( string $path ): array {
		$path = trim( $path, '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		if ( '' === $path ) {
			return [];
		}

		$segments = explode( '/', strtolower( $path ) );
		$first    = $segments[0];
		$archives = array_filter(
			[
				'wp-admin',
				'wp-content',
				'wp-includes',
				'wp-json',
				'author',
				'search',
				'comments',
				'feed',
				'page',
				trim( (string) get_option( 'category_base' ), '/' ),
				trim( (string) get_option( 'tag_base' ), '/' ),
				'category',
				'tag',
			]
		);
		if ( in_array( $first, $archives, true ) || 'feed' === end( $segments ) ) {
			return [];
		}

		$last = (string) end( $segments );
		if ( 1 === preg_match( '/\.html?$/', $last ) ) {
			$segments[ count( $segments ) - 1 ] = (string) preg_replace( '/\.html?$/', '', $last );
		} elseif ( str_contains( $last, '.' ) ) {
			// A file, or wp-login.php and xmlrpc.php.
			return [];
		}

		// A trailing page number belongs to the post before it; only numbers is a date archive.
		while ( [] !== $segments && ctype_digit( (string) end( $segments ) ) ) {
			array_pop( $segments );
		}

		return array_values( $segments );
	}

	/**
	 * Resolves link keys to published posts of the indexed types, in one query per key kind.
	 *
	 * @param list<array{key: string}> $links      Links.
	 * @param list<string>             $post_types Post types.
	 * @return array<string, int> Key => post ID.
	 *
	 * @throws RuntimeException When a query fails.
	 */
	private function resolve( array $links, array $post_types ): array {
		global $wpdb;

		$ids   = [];
		$slugs = [];
		foreach ( $links as $link ) {
			[ $kind, $value ] = explode( ':', $link['key'], 2 );
			if ( 'id' === $kind ) {
				$ids[ (int) $value ] = true;
			} else {
				$slugs[ $value ] = true;
			}
		}
		if ( [] === $post_types || ( [] === $ids && [] === $slugs ) ) {
			return [];
		}

		$types    = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$resolved = [];

		if ( [] !== $slugs ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_name FROM {$wpdb->posts} WHERE post_name IN (" . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ") AND post_status = 'publish' AND post_type IN ({$types}) ORDER BY ID ASC",
					[ ...array_map( 'strval', array_keys( $slugs ) ), ...$post_types ]
				)
			);
			$this->check( 'resolve slugs' );
			foreach ( (array) $rows as $row ) {
				$resolved[ 'slug:' . $row->post_name ] ??= (int) $row->ID;
			}
		}

		if ( [] !== $ids ) {
			$found = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND post_status = 'publish' AND post_type IN ({$types})",
					[ ...array_keys( $ids ), ...$post_types ]
				)
			);
			$this->check( 'resolve ids' );
			foreach ( $found as $id ) {
				$resolved[ 'id:' . (int) $id ] = (int) $id;
			}
		}

		return $resolved;
	}

	/**
	 * Throws when the last query failed.
	 *
	 * @param string $what What the query did.
	 * @return void
	 *
	 * @throws RuntimeException When `$wpdb->last_error` is set.
	 */
	private function check( string $what ): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by the batch job, never rendered.
			throw new RuntimeException( sprintf( 'Index query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
