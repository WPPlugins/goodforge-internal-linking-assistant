<?php
/**
 * Links pointing at an address.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Internal\Index\PostIndexer;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads of our own links table, table name from IndexSchema; the WHERE clause is built with prepare() in where(). Not cached: the links change with every save.

/**
 * Internal links that point at an address, for the Link Health integration contract (F7, plan
 * 4.3): the Redirects plugin's 404 report shows "N internal links point here".
 *
 * A link points at the address when it was written to the same address (same slug or ID, even
 * when no such post exists: the 404 case, old slugs included), or when it resolves to the post
 * the address belongs to (a `?p=` link to it, for example). The address is read with the
 * index's own rules, so addresses that can't be posts (other hosts, archives, files) have none.
 */
final class LinkTargets {

	public const MAX_LINKS = 500;

	/**
	 * Creates the reader.
	 *
	 * @param IndexSchema $schema     Index tables.
	 * @param PostIndexer $indexer    Address rules of the index.
	 * @param PostTypes   $post_types Indexed post types.
	 */
	public function __construct(
		private readonly IndexSchema $schema,
		private readonly PostIndexer $indexer,
		private readonly PostTypes $post_types,
	) {
	}

	/**
	 * Number of internal links pointing at an address.
	 *
	 * @param string $url Absolute or root-relative address on this site.
	 * @return int
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function count( string $url ): int {
		global $wpdb;

		$where = $this->where( $url );
		if ( null === $where ) {
			return 0;
		}

		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->schema->table( IndexSchema::LINKS )} WHERE {$where}" );
		$this->check( 'count links to an address' );

		return (int) $count;
	}

	/**
	 * Internal links pointing at an address, oldest linking post first.
	 *
	 * @param string $url   Absolute or root-relative address on this site.
	 * @param int    $limit Most links to return, 1 to MAX_LINKS.
	 * @return list<array{source_id: int, anchor: string}>
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function links( string $url, int $limit ): array {
		global $wpdb;

		$where = $this->where( $url );
		if ( null === $where ) {
			return [];
		}

		$limit = max( 1, min( self::MAX_LINKS, $limit ) );
		$rows  = $wpdb->get_results( "SELECT source_id, anchor FROM {$this->schema->table( IndexSchema::LINKS )} WHERE {$where} ORDER BY source_id ASC, id ASC LIMIT {$limit}", ARRAY_A );
		$this->check( 'list links to an address' );

		return array_map(
			static fn ( array $row ): array => [
				'source_id' => (int) $row['source_id'],
				'anchor'    => (string) $row['anchor'],
			],
			array_values( (array) $rows )
		);
	}

	/**
	 * Prepared WHERE clause for an address, or null when it can't be a post.
	 *
	 * @param string $url Address.
	 * @return string|null
	 *
	 * @throws RuntimeException When resolving the address fails.
	 */
	private function where( string $url ): ?string {
		global $wpdb;

		$key = $this->indexer->key_for_url( $url );
		if ( null === $key ) {
			return null;
		}

		$post_id = $this->indexer->resolve_key( $key, $this->post_types->all() );
		if ( $post_id > 0 ) {
			return (string) $wpdb->prepare( '(target_key = %s OR target_id = %d)', PostIndexer::stored_key( $key ), $post_id );
		}

		return (string) $wpdb->prepare( 'target_key = %s', PostIndexer::stored_key( $key ) );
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
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged, never rendered.
			throw new RuntimeException( 'Index query failed (' . $what . '): ' . $wpdb->last_error );
		}
	}
}
