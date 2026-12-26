<?php
/**
 * Orphan and weakly linked pages.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Report over our own index tables joined with the posts table. Table names from IndexSchema and $wpdb; every value goes through prepare(). Not cached: an admin report that must reflect the latest saves.

/**
 * Published posts and pages that few other posts link to (F3): inbound links count distinct linking
 * posts, outbound links distinct targets. The front page and the posts page are left out, because
 * they're reached through menus, which the index doesn't read.
 */
final class OrphanReport {

	public const MAX_PER_PAGE = 100;

	/**
	 * Creates the report.
	 *
	 * @param IndexSchema $schema     Index tables.
	 * @param PostTypes   $post_types Indexed post types.
	 */
	public function __construct(
		private readonly IndexSchema $schema,
		private readonly PostTypes $post_types,
	) {
	}

	/**
	 * One page of the report.
	 *
	 * @param int    $max_inbound Highest inbound count to list: 0 for orphans, 1 to add weakly linked posts.
	 * @param string $post_type   Indexed post type, or '' for all.
	 * @param int    $category    Category term ID, or 0 for all.
	 * @param int    $page        Page number, from 1.
	 * @param int    $per_page    Rows per page.
	 * @return array{items: list<array{id: int, title: string, type: string, edit_url: string, view_url: string, inbound: int, outbound: int, date: string}>, total: int}
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function query( int $max_inbound, string $post_type, int $category, int $page, int $per_page ): array {
		global $wpdb;

		$types = $this->post_types->all();
		if ( '' !== $post_type ) {
			$types = in_array( $post_type, $types, true ) ? [ $post_type ] : [];
		}
		if ( [] === $types ) {
			return [
				'items' => [],
				'total' => 0,
			];
		}

		$links  = $this->schema->table( IndexSchema::LINKS );
		$args   = [];
		$join   = '';
		$where  = "p.post_status = 'publish' AND p.post_type IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$args   = array_merge( $args, $types );
		$hidden = array_values( array_filter( [ (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ] ) );
		if ( [] !== $hidden ) {
			$where .= ' AND p.ID NOT IN (' . implode( ',', array_fill( 0, count( $hidden ), '%d' ) ) . ')';
			$args   = array_merge( $args, $hidden );
		}
		if ( $category > 0 ) {
			$term = get_term( $category, 'category' );
			if ( ! $term instanceof \WP_Term ) {
				return [
					'items' => [],
					'total' => 0,
				];
			}
			$join .= " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID AND tr.term_taxonomy_id = %d";
			$args  = array_merge( [ (int) $term->term_taxonomy_id ], $args );
		}
		$where .= ' AND COALESCE(i.inbound, 0) <= %d';
		$args[] = max( 0, $max_inbound );

		$inbound  = "LEFT JOIN ( SELECT target_id, COUNT(DISTINCT source_id) AS inbound FROM {$links} WHERE target_id > 0 GROUP BY target_id ) i ON i.target_id = p.ID";
		$outbound = "LEFT JOIN ( SELECT source_id, COUNT(DISTINCT target_id) AS outbound FROM {$links} WHERE target_id > 0 GROUP BY source_id ) o ON o.source_id = p.ID";

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p {$inbound} {$join} WHERE {$where}", $args ) );
		$this->check( 'count' );

		$per_page = max( 1, min( self::MAX_PER_PAGE, $per_page ) );
		$offset   = ( max( 1, $page ) - 1 ) * $per_page;
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_type, p.post_date, COALESCE(i.inbound, 0) AS inbound, COALESCE(o.outbound, 0) AS outbound
				FROM {$wpdb->posts} p {$inbound} {$outbound} {$join}
				WHERE {$where}
				ORDER BY inbound ASC, p.post_date DESC, p.ID DESC
				LIMIT %d OFFSET %d",
				array_merge( $args, [ $per_page, $offset ] )
			)
		);
		$this->check( 'page' );

		return [
			'items' => $this->items( (array) $rows ),
			'total' => $total,
		];
	}

	/**
	 * Report rows with titles, links and outbound counts. Rows that aren't query objects are skipped.
	 *
	 * @param array<mixed> $rows Rows from $wpdb->get_results().
	 * @return list<array{id: int, title: string, type: string, edit_url: string, view_url: string, inbound: int, outbound: int, date: string}>
	 */
	private function items( array $rows ): array {
		$rows = array_values( array_filter( $rows, static fn ( mixed $row ): bool => is_object( $row ) && isset( $row->ID, $row->post_type ) ) );
		_prime_post_caches( array_map( static fn ( object $row ): int => (int) $row->ID, $rows ), false, false );

		$items = [];
		foreach ( $rows as $row ) {
			$id        = (int) $row->ID;
			$post_type = (string) $row->post_type;
			$type      = get_post_type_object( $post_type );
			$items[]   = [
				'id'       => $id,
				'title'    => html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'type'     => null === $type ? $post_type : (string) $type->labels->singular_name,
				'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
				'view_url' => (string) get_permalink( $id ),
				'inbound'  => (int) ( $row->inbound ?? 0 ),
				'outbound' => (int) ( $row->outbound ?? 0 ),
				'date'     => (string) ( $row->post_date ?? '' ),
			];
		}

		return $items;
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
			throw new RuntimeException( sprintf( 'Orphan report query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
