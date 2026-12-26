<?php
/**
 * Broken link destinations.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Report over our own links table joined with the posts table. Table names from IndexSchema and $wpdb; values through prepare(). Not cached: an admin report that must reflect the latest saves.

/**
 * Internal links that lead nowhere useful, grouped by destination (free API 0.3.0, used by the
 * Pro add-on's broken links report, P2):
 *
 * - `missing`: nothing has the address (the link is stored unresolved).
 * - `moved`: nothing has the address now, but it's an old slug of a published post, which
 *   WordPress redirects to (`_wp_old_slug`).
 * - `unpublished`: the post it points to is trashed, a draft, private, pending or scheduled.
 *
 * A destination is identified by an opaque string: `key:<link key>` for unresolved addresses,
 * `post:<ID>` for unpublished posts.
 */
final class BrokenTargets {

	public const MAX_PER_PAGE = 100;
	public const MAX_LINKS    = 500;

	/**
	 * Creates the report.
	 *
	 * @param IndexSchema $schema     Index tables.
	 * @param PostTypes   $post_types Indexed post types (where moved posts are looked up).
	 */
	public function __construct(
		private readonly IndexSchema $schema,
		private readonly PostTypes $post_types,
	) {
	}

	/**
	 * One page of broken destinations, most linking posts first.
	 *
	 * @param int $page     Page number, from 1.
	 * @param int $per_page Destinations per page.
	 * @return array{total: int, items: list<array{id: string, address: string, reason: string, status: string, target_id: int, title: string, moved_to: array{id: int, title: string, url: string}|null, links: int, sources: int}>}
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function query( int $page, int $per_page ): array {
		global $wpdb;

		$from = $this->from();

		$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT {$this->group()}) {$from}" );
		$this->check( 'count' );

		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$this->group()} AS grp, MIN(l.target_key) AS target_key, MAX(l.target_id) AS target_id, MAX(t.post_status) AS post_status, MAX(t.post_title) AS post_title,
					COUNT(*) AS links, COUNT(DISTINCT l.source_id) AS sources
				{$from}
				GROUP BY grp
				ORDER BY sources DESC, links DESC, grp ASC
				LIMIT %d OFFSET %d",
				$per_page,
				( max( 1, $page ) - 1 ) * $per_page
			)
		);
		$this->check( 'page' );

		$rows  = array_values( array_filter( (array) $rows, 'is_object' ) );
		$moved = $this->moved( $rows );
		$items = [];
		foreach ( $rows as $row ) {
			$target_id = (int) ( $row->target_id ?? 0 );
			$key       = (string) ( $row->target_key ?? '' );
			$moved_to  = 0 === $target_id ? ( $moved[ $key ] ?? null ) : null;
			$items[]   = [
				'id'        => (string) ( $row->grp ?? '' ),
				'address'   => LinkAudit::address( $key ),
				'reason'    => $target_id > 0 ? 'unpublished' : ( null === $moved_to ? 'missing' : 'moved' ),
				'status'    => $target_id > 0 ? (string) ( $row->post_status ?? '' ) : '',
				'target_id' => $target_id,
				'title'     => html_entity_decode( (string) ( $row->post_title ?? '' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'moved_to'  => null === $moved_to ? null : [
					'id'    => $moved_to,
					'title' => html_entity_decode( get_the_title( $moved_to ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'url'   => (string) get_permalink( $moved_to ),
				],
				'links'     => (int) ( $row->links ?? 0 ),
				'sources'   => (int) ( $row->sources ?? 0 ),
			];
		}

		return [
			'total' => $total,
			'items' => $items,
		];
	}

	/**
	 * The links to one broken destination: the link keys they were written with, and each link's
	 * post and words, oldest linking post first.
	 *
	 * @param string $id    Destination ID from query().
	 * @param int    $limit Most links, 1 to MAX_LINKS.
	 * @return array{keys: list<string>, links: list<array{source_id: int, anchor: string}>}|null Null when the ID isn't a broken destination (anymore).
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function links( string $id, int $limit ): ?array {
		global $wpdb;

		if ( str_starts_with( $id, 'key:' ) && '' !== substr( $id, 4 ) ) {
			$where = $wpdb->prepare( 'l.target_id = 0 AND l.target_key = %s', substr( $id, 4 ) );
		} elseif ( str_starts_with( $id, 'post:' ) && (int) substr( $id, 5 ) > 0 ) {
			$where = $wpdb->prepare( "l.target_id = %d AND ( t.ID IS NULL OR t.post_status <> 'publish' )", (int) substr( $id, 5 ) );
		} else {
			return null;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.source_id, l.anchor, l.target_key FROM {$this->schema->table( IndexSchema::LINKS )} l LEFT JOIN {$wpdb->posts} t ON t.ID = l.target_id WHERE {$where} ORDER BY l.source_id ASC, l.id ASC LIMIT %d",
				max( 1, min( self::MAX_LINKS, $limit ) )
			)
		);
		$this->check( 'links' );

		$rows = array_values( array_filter( (array) $rows, 'is_object' ) );
		if ( [] === $rows ) {
			return null;
		}

		$keys  = [];
		$links = [];
		foreach ( $rows as $row ) {
			$keys[ (string) ( $row->target_key ?? '' ) ] = true;
			$links[]                                     = [
				'source_id' => (int) ( $row->source_id ?? 0 ),
				'anchor'    => (string) ( $row->anchor ?? '' ),
			];
		}
		unset( $keys[''] );

		return [
			'keys'  => array_keys( $keys ),
			'links' => $links,
		];
	}

	/**
	 * Links whose destination is broken: unresolved, or resolved to a post that isn't published
	 * (or no longer exists).
	 *
	 * @return string
	 */
	private function from(): string {
		global $wpdb;

		return "FROM {$this->schema->table( IndexSchema::LINKS )} l
			LEFT JOIN {$wpdb->posts} t ON t.ID = l.target_id
			WHERE l.target_id = 0 OR t.ID IS NULL OR t.post_status <> 'publish'";
	}

	/**
	 * Destination ID of a link row: its key when unresolved, its post otherwise.
	 *
	 * @return string
	 */
	private function group(): string {
		return "CASE WHEN l.target_id = 0 THEN CONCAT('key:', l.target_key) ELSE CONCAT('post:', l.target_id) END";
	}

	/**
	 * Published posts of the indexed types that the unresolved slugs on this page used to belong to.
	 *
	 * @param list<object> $rows Rows of the page.
	 * @return array<string, int> Link key => post ID.
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function moved( array $rows ): array {
		global $wpdb;

		$slugs = [];
		foreach ( $rows as $row ) {
			$key = (string) ( $row->target_key ?? '' );
			if ( 0 === (int) ( $row->target_id ?? 0 ) && str_starts_with( $key, 'slug:' ) ) {
				$slugs[ substr( $key, 5 ) ] = true;
			}
		}
		$types = $this->post_types->all();
		if ( [] === $slugs || [] === $types ) {
			return [];
		}

		$slugs  = array_map( 'strval', array_keys( $slugs ) );
		$result = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT m.meta_value AS slug, MAX(p.ID) AS post_id FROM {$wpdb->postmeta} m
				INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.meta_key = '_wp_old_slug' AND m.meta_value IN (" . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ")
					AND p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')
				GROUP BY m.meta_value',
				[ ...$slugs, ...$types ]
			)
		);
		$this->check( 'moved' );

		$moved = [];
		foreach ( (array) $result as $row ) {
			if ( is_object( $row ) ) {
				$moved[ 'slug:' . (string) ( $row->slug ?? '' ) ] = (int) ( $row->post_id ?? 0 );
			}
		}

		return $moved;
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
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged or reported as a REST error message, which escapes it.
			throw new RuntimeException( sprintf( 'Broken links query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
