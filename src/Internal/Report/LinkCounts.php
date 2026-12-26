<?php
/**
 * Inbound and outbound link counts.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Report;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Counts over our own links table. Table names from IndexSchema; ID lists are integers. Not cached: the counts change with every save.

/**
 * Link counts per post (F5): "linked from" counts distinct linking posts, "links out" distinct
 * targets that exist. Loaded for a whole list page in two queries, and usable as a sort.
 */
final class LinkCounts {

	public const INBOUND  = 'goodforge_ila_inbound';
	public const OUTBOUND = 'goodforge_ila_outbound';

	/**
	 * Creates the counter.
	 *
	 * @param IndexSchema $schema Index tables.
	 */
	public function __construct( private readonly IndexSchema $schema ) {
	}

	/**
	 * Counts for a set of posts.
	 *
	 * @param list<int> $post_ids Post IDs.
	 * @return array<int, array{inbound: int, outbound: int}> Every given ID, zeros included.
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function for_posts( array $post_ids ): array {
		global $wpdb;

		$post_ids = array_values( array_unique( array_filter( array_map( 'intval', $post_ids ) ) ) );
		$inbound  = [];
		$outbound = [];

		if ( [] !== $post_ids ) {
			$links = $this->schema->table( IndexSchema::LINKS );
			$in    = implode( ',', $post_ids );

			$rows = $wpdb->get_results( "SELECT target_id, COUNT(DISTINCT source_id) FROM {$links} WHERE target_id IN ({$in}) GROUP BY target_id", ARRAY_N );
			$this->check( 'inbound' );
			foreach ( (array) $rows as [ $id, $count ] ) {
				$inbound[ (int) $id ] = (int) $count;
			}

			$rows = $wpdb->get_results( "SELECT source_id, COUNT(DISTINCT target_id) FROM {$links} WHERE source_id IN ({$in}) AND target_id > 0 GROUP BY source_id", ARRAY_N );
			$this->check( 'outbound' );
			foreach ( (array) $rows as [ $id, $count ] ) {
				$outbound[ (int) $id ] = (int) $count;
			}
		}

		$counts = [];
		foreach ( $post_ids as $id ) {
			$counts[ $id ] = [
				'inbound'  => $inbound[ $id ] ?? 0,
				'outbound' => $outbound[ $id ] ?? 0,
			];
		}

		return $counts;
	}

	/**
	 * Adds a sort by a count to a posts query's clauses (`posts_clauses`): fewest first for ASC.
	 * Posts with equal counts keep newest first.
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param string                $which   INBOUND or OUTBOUND.
	 * @param string                $order   ASC or DESC.
	 * @return array<string, string>
	 */
	public function sort_clauses( array $clauses, string $which, string $order ): array {
		global $wpdb;

		$links     = $this->schema->table( IndexSchema::LINKS );
		$direction = 'DESC' === strtoupper( $order ) ? 'DESC' : 'ASC';
		$derived   = self::INBOUND === $which
			? "SELECT target_id AS post_id, COUNT(DISTINCT source_id) AS n FROM {$links} WHERE target_id > 0 GROUP BY target_id"
			: "SELECT source_id AS post_id, COUNT(DISTINCT target_id) AS n FROM {$links} WHERE target_id > 0 GROUP BY source_id";

		$clauses['join']    = ( $clauses['join'] ?? '' ) . " LEFT JOIN ( {$derived} ) goodforge_ila_counts ON goodforge_ila_counts.post_id = {$wpdb->posts}.ID";
		$clauses['orderby'] = "COALESCE(goodforge_ila_counts.n, 0) {$direction}, {$wpdb->posts}.post_date DESC";

		return $clauses;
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
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught by the caller and logged, never rendered.
			throw new RuntimeException( sprintf( 'Link count query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
