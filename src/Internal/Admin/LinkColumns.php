<?php
/**
 * Link count columns in the posts lists.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Admin;

use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use GoodForge\InternalLinking\Internal\Report\LinkCounts;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Support\Logger;
use Throwable;
use WP_Query;
use WP_Screen;

/**
 * "Linked from" and "Links out" columns in Posts, Pages and every indexed type's list (F5).
 *
 * Set up on `current_screen`, so post types added through `goodforge_ila_post_types` (Pro) are
 * covered. The counts for the whole visible page load in two queries on the first cell. Both
 * columns sort; ascending "Linked from" lists orphans first. Before the first index build the
 * cells show a dash instead of misleading zeros.
 */
final class LinkColumns implements Hookable {

	/**
	 * Counts of the current list page, loaded on the first cell.
	 *
	 * @var array<int, array{inbound: int, outbound: int}>|null
	 */
	private ?array $counts = null;

	/**
	 * Creates the columns.
	 *
	 * @param PluginContext $context    Plugin context.
	 * @param PostTypes     $post_types Indexed post types.
	 * @param LinkCounts    $link_counts Counts.
	 * @param Logger        $logger     Logger.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly PostTypes $post_types,
		private readonly LinkCounts $link_counts,
		private readonly Logger $logger,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_action( 'current_screen', [ $this, 'setup' ] );
	}

	/**
	 * Hooks the columns on the list screen of an indexed post type.
	 *
	 * @param WP_Screen $screen Current screen.
	 * @return void
	 */
	public function setup( WP_Screen $screen ): void {
		$type = $screen->post_type;
		if ( 'edit' !== $screen->base || '' === $type || ! in_array( $type, $this->post_types->all(), true ) ) {
			return;
		}

		add_filter( "manage_{$type}_posts_columns", [ $this, 'columns' ] );
		add_action( "manage_{$type}_posts_custom_column", [ $this, 'cell' ], 10, 2 );
		add_filter( "manage_edit-{$type}_sortable_columns", [ $this, 'sortable' ] );
		add_filter( 'posts_clauses', [ $this, 'sort' ], 10, 2 );
	}

	/**
	 * Adds the two columns after the title.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public function columns( array $columns ): array {
		$ours = [
			LinkCounts::INBOUND  => __( 'Linked from', 'goodforge-internal-linking-assistant' ),
			LinkCounts::OUTBOUND => __( 'Links out', 'goodforge-internal-linking-assistant' ),
		];

		$position = array_search( 'title', array_keys( $columns ), true );
		if ( false === $position ) {
			return $columns + $ours;
		}

		return array_slice( $columns, 0, $position + 1, true ) + $ours + array_slice( $columns, $position + 1, null, true );
	}

	/**
	 * Prints a count.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function cell( string $column, int $post_id ): void {
		if ( LinkCounts::INBOUND !== $column && LinkCounts::OUTBOUND !== $column ) {
			return;
		}

		$counts = $this->page_counts();
		if ( null === $counts ) {
			echo '<span aria-hidden="true">&#8212;</span><span class="screen-reader-text">' . esc_html__( 'Not indexed yet', 'goodforge-internal-linking-assistant' ) . '</span>';
			return;
		}

		$key = LinkCounts::INBOUND === $column ? 'inbound' : 'outbound';
		echo esc_html( (string) ( $counts[ $post_id ][ $key ] ?? 0 ) );
	}

	/**
	 * Makes both columns sortable. "Linked from" sorts fewest first on the first click.
	 *
	 * @param array<string, mixed> $columns Sortable columns.
	 * @return array<string, mixed>
	 */
	public function sortable( array $columns ): array {
		$columns[ LinkCounts::INBOUND ]  = [ LinkCounts::INBOUND, false ];
		$columns[ LinkCounts::OUTBOUND ] = [ LinkCounts::OUTBOUND, true ];

		return $columns;
	}

	/**
	 * Applies a sort by a count to the list query.
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param WP_Query              $query   Query.
	 * @return array<string, string>
	 */
	public function sort( array $clauses, WP_Query $query ): array {
		$orderby = $query->get( 'orderby' );
		if ( ! is_admin() || ! in_array( $orderby, [ LinkCounts::INBOUND, LinkCounts::OUTBOUND ], true ) ) {
			return $clauses;
		}

		return $this->link_counts->sort_clauses( $clauses, (string) $orderby, (string) $query->get( 'order' ) );
	}

	/**
	 * Counts of the posts on the current list page, or null before the first index build.
	 *
	 * @return array<int, array{inbound: int, outbound: int}>|null
	 */
	private function page_counts(): ?array {
		if ( null !== $this->counts ) {
			return $this->counts;
		}
		if ( IndexState::IDLE === IndexState::load( $this->context )->status ) {
			return null;
		}

		global $wp_query;
		$ids = [];
		if ( $wp_query instanceof WP_Query ) {
			foreach ( $wp_query->posts ?? [] as $post ) {
				$ids[] = is_object( $post ) ? (int) $post->ID : (int) $post;
			}
		}

		try {
			$this->counts = $this->link_counts->for_posts( $ids );
		} catch ( Throwable $error ) {
			$this->logger->error( 'Could not load link counts: ' . $error->getMessage(), [ 'exception' => $error ] );
			$this->counts = [];
		}

		return $this->counts;
	}
}
