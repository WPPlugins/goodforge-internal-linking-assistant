<?php
/**
 * Link audit list.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Report over our own links table joined with the posts table. Table names from IndexSchema and $wpdb; the search goes through esc_like() and prepare(). Not cached: an admin report that must reflect the latest saves.

/**
 * Every internal link the index knows (F4): the post it's in, its words and the post it points to.
 * Links whose target doesn't exist (stored unresolved since 0.2.0) show their address instead.
 */
final class LinkAudit {

	public const ALL        = 'all';
	public const UNRESOLVED = 'unresolved';

	public const MAX_PER_PAGE = 100;

	/**
	 * Creates the report.
	 *
	 * @param IndexSchema $schema Index tables.
	 */
	public function __construct( private readonly IndexSchema $schema ) {
	}

	/**
	 * One page of links, by linking post title, then link order.
	 *
	 * @param string $search   Text to find in the link words, either title or a missing address.
	 * @param string $status   ALL or UNRESOLVED.
	 * @param int    $page     Page number, from 1.
	 * @param int    $per_page Rows per page.
	 * @return array{items: list<array{id: int, anchor: string, source: array{id: int, title: string, edit_url: string}, target: array{id: int, title: string, status: string, url: string, address: string}}>, total: int}
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function query( string $search, string $status, int $page, int $per_page ): array {
		global $wpdb;

		$links = $this->schema->table( IndexSchema::LINKS );
		// Starts with a placeholder, so every query below goes through prepare().
		$where = '1 = %d';
		$args  = [ 1 ];

		if ( self::UNRESOLVED === $status ) {
			$where .= ' AND l.target_id = 0';
		}

		$search = trim( $search );
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND ( l.anchor LIKE %s OR s.post_title LIKE %s OR t.post_title LIKE %s OR l.target_key LIKE %s )';
			$args   = array_merge( $args, [ $like, $like, $like, $like ] );
		}

		$from = "FROM {$links} l
			INNER JOIN {$wpdb->posts} s ON s.ID = l.source_id
			LEFT JOIN {$wpdb->posts} t ON t.ID = l.target_id
			WHERE {$where}";

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$from}", $args ) );
		$this->check( 'count' );

		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.id, l.anchor, l.target_key, l.source_id, l.target_id, s.post_title AS source_title, t.post_title AS target_title, t.post_status AS target_status
				{$from}
				ORDER BY s.post_title ASC, l.source_id ASC, l.id ASC
				LIMIT %d OFFSET %d",
				array_merge( $args, [ $per_page, ( max( 1, $page ) - 1 ) * $per_page ] )
			)
		);
		$this->check( 'page' );

		return [
			'items' => $this->items( (array) $rows ),
			'total' => $total,
		];
	}

	/**
	 * Report rows. Rows that aren't query objects are skipped.
	 *
	 * @param array<mixed> $rows Rows from $wpdb->get_results().
	 * @return list<array{id: int, anchor: string, source: array{id: int, title: string, edit_url: string}, target: array{id: int, title: string, status: string, url: string, address: string}}>
	 */
	private function items( array $rows ): array {
		$rows = array_values( array_filter( $rows, static fn ( mixed $row ): bool => is_object( $row ) && isset( $row->id, $row->source_id ) ) );

		$items = [];
		foreach ( $rows as $row ) {
			$target_id = (int) ( $row->target_id ?? 0 );
			$status    = (string) ( $row->target_status ?? '' );
			$items[]   = [
				'id'     => (int) $row->id,
				'anchor' => (string) ( $row->anchor ?? '' ),
				'source' => [
					'id'       => (int) $row->source_id,
					'title'    => html_entity_decode( (string) ( $row->source_title ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'edit_url' => (string) get_edit_post_link( (int) $row->source_id, 'raw' ),
				],
				'target' => [
					'id'      => $target_id,
					'title'   => html_entity_decode( (string) ( $row->target_title ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					// "missing" when nothing with that address exists; otherwise the post status.
					'status'  => 0 === $target_id || '' === $status ? 'missing' : $status,
					'url'     => $target_id > 0 && 'publish' === $status ? (string) get_permalink( $target_id ) : '',
					'address' => self::address( (string) ( $row->target_key ?? '' ) ),
				],
			];
		}

		return $items;
	}

	/**
	 * Readable address of a link key: `/slug/` or `?p=ID`.
	 *
	 * @param string $key `slug:<name>` or `id:<n>`.
	 * @return string
	 */
	public static function address( string $key ): string {
		if ( str_starts_with( $key, 'slug:' ) ) {
			return '/' . substr( $key, 5 ) . '/';
		}
		if ( str_starts_with( $key, 'id:' ) ) {
			return '?p=' . substr( $key, 3 );
		}

		return '';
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
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reported as a REST error message, which escapes it.
			throw new RuntimeException( sprintf( 'Link audit query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
