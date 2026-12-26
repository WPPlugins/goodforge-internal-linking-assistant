<?php
/**
 * Index health.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Jobs\JobQueue;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only diagnostics over our own tables and information_schema; table names from IndexSchema. Not cached: shown on demand.

/**
 * Facts and problems of the index (F1e), for the Health card on the Index tab and for
 * Tools > Site Health > Info, so a support request carries them.
 *
 * Facts are label and value pairs, already readable. Problems say what is wrong and what to do.
 * Everything here reads; nothing changes the index.
 */
final class IndexHealth {

	/**
	 * Seconds without progress after which a running build counts as stalled.
	 */
	public const STALLED_AFTER = 300;

	/**
	 * Seconds a queued batch may be past due before Action Scheduler counts as not running.
	 */
	public const OVERDUE_AFTER = 600;

	/**
	 * Most actions counted per status.
	 */
	private const ACTION_COUNT_CAP = 100;

	/**
	 * Creates the reader.
	 *
	 * @param PluginContext $context    Plugin context.
	 * @param IndexSchema   $schema     Index tables.
	 * @param PostTypes     $post_types Indexed post types.
	 * @param JobQueue      $queue      Job queue.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly IndexSchema $schema,
		private readonly PostTypes $post_types,
		private readonly JobQueue $queue,
	) {
	}

	/**
	 * Everything at once.
	 *
	 * @return array{status: string, facts: list<array{label: string, value: string}>, problems: list<array{code: string, message: string}>}
	 */
	public function report(): array {
		$state = IndexState::load_fresh( $this->context );

		return [
			'status'   => $state->status,
			'facts'    => $this->facts( $state ),
			'problems' => $this->problems( $state ),
		];
	}

	/**
	 * What is wrong, each with what to do. Empty when all is well.
	 *
	 * @param IndexState $state Build state.
	 * @return list<array{code: string, message: string}>
	 */
	public function problems( IndexState $state ): array {
		$problems = [];
		$add      = static function ( string $code, string $message ) use ( &$problems ): void {
			$problems[] = [
				'code'    => $code,
				'message' => $message,
			];
		};

		if ( ! $this->schema->exists() ) {
			$add( 'tables_missing', __( 'The index tables are missing. Deactivate and activate the plugin to create them. If they are still missing, check that the database user may create tables.', 'goodforge-internal-linking-assistant' ) );
		}

		$migration = get_option( $this->context->prefixed( 'migration_error' ) );
		if ( is_string( $migration ) && '' !== $migration ) {
			/* translators: %s: error message. */
			$add( 'migration_failed', sprintf( __( 'The last plugin upgrade failed: %s It is tried again on the next admin page load.', 'goodforge-internal-linking-assistant' ), $migration ) );
		}

		if ( IndexState::IDLE === $state->status ) {
			$add( 'never_built', __( 'The index hasn\'t been built yet. Build it to get link suggestions and the reports.', 'goodforge-internal-linking-assistant' ) );
		}

		if ( '' !== $state->error ) {
			$add(
				'batch_failed',
				sprintf(
					/* translators: 1: date and time, 2: error message. */
					__( 'An index batch failed on %1$s: %2$s Building the index again usually helps; if it fails again, include this message in a support request.', 'goodforge-internal-linking-assistant' ),
					$this->date( $state->error_at ),
					$state->error
				)
			);
		}

		if ( IndexState::RUNNING === $state->status && $state->updated > 0 && time() - $state->updated > self::STALLED_AFTER ) {
			$add(
				'stalled',
				sprintf(
					/* translators: %d: minutes. */
					_n( 'The index build hasn\'t moved for %d minute. Keep the Index tab open to keep it going, or run "wp goodforge ila index".', 'The index build hasn\'t moved for %d minutes. Keep the Index tab open to keep it going, or run "wp goodforge ila index".', (int) floor( ( time() - $state->updated ) / 60 ), 'goodforge-internal-linking-assistant' ),
					(int) floor( ( time() - $state->updated ) / 60 )
				)
			);
		}

		if ( $this->overdue_batches() > 0 ) {
			$add( 'queue_overdue', __( 'Action Scheduler hasn\'t run the index batches on time, so WP-Cron or loopback requests may be blocked on this site. The Index tab runs the batches itself while it\'s open, and "wp goodforge ila index" builds the index without Action Scheduler.', 'goodforge-internal-linking-assistant' ) );
		}

		return $problems;
	}

	/**
	 * Facts for support, as label and value pairs.
	 *
	 * @param IndexState $state Build state.
	 * @return list<array{label: string, value: string}>
	 */
	public function facts( IndexState $state ): array {
		$rows  = $this->rows();
		$facts = [
			__( 'Index status', 'goodforge-internal-linking-assistant' )      => $this->status_text( $state ),
			__( 'Posts indexed', 'goodforge-internal-linking-assistant' )     => sprintf(
				/* translators: 1: posts indexed, 2: published posts of the indexed types, 3: post type names. */
				__( '%1$s of %2$s published (%3$s)', 'goodforge-internal-linking-assistant' ),
				number_format_i18n( $state->done ),
				number_format_i18n( $this->published_posts() ),
				implode( ', ', $this->post_types->all() )
			),
			__( 'Last build', 'goodforge-internal-linking-assistant' )        => $state->finished > 0 ? $this->date( $state->finished ) : __( 'None', 'goodforge-internal-linking-assistant' ),
			__( 'Build time', 'goodforge-internal-linking-assistant' )        => $state->finished > 0 && $state->started > 0
				/* translators: %s: seconds. */
				? sprintf( __( '%s s', 'goodforge-internal-linking-assistant' ), number_format_i18n( $state->finished - $state->started, 1 ) )
				: __( 'None', 'goodforge-internal-linking-assistant' ),
			__( 'Last batch run by', 'goodforge-internal-linking-assistant' ) => $this->runner_text( $state->runner ),
			__( 'Index rows', 'goodforge-internal-linking-assistant' )        => $this->rows_text( $rows ),
			__( 'Batch size', 'goodforge-internal-linking-assistant' )        => $state->chunk < IndexState::DEFAULT_CHUNK
				/* translators: 1: posts per chunk, 2: default posts per chunk. */
				? sprintf( __( '%1$d posts per chunk (lowered from %2$d because memory ran low)', 'goodforge-internal-linking-assistant' ), $state->chunk, IndexState::DEFAULT_CHUNK )
				/* translators: %d: posts per chunk. */
				: sprintf( __( '%d posts per chunk', 'goodforge-internal-linking-assistant' ), $state->chunk ),
			__( 'PHP memory limit', 'goodforge-internal-linking-assistant' )  => (string) ini_get( 'memory_limit' ),
			__( 'WP-Cron', 'goodforge-internal-linking-assistant' )           => defined( 'DISABLE_WP_CRON' ) && constant( 'DISABLE_WP_CRON' )
				? __( 'Disabled (DISABLE_WP_CRON)', 'goodforge-internal-linking-assistant' )
				: __( 'Enabled', 'goodforge-internal-linking-assistant' ),
			__( 'Index batches queued', 'goodforge-internal-linking-assistant' ) => sprintf(
				/* translators: 1: pending actions, 2: overdue actions, 3: failed actions. */
				__( '%1$s pending (%2$s overdue), %3$s failed', 'goodforge-internal-linking-assistant' ),
				$this->count_text( $this->actions( 'pending' ) ),
				$this->count_text( $this->overdue_batches() ),
				$this->count_text( $this->actions( 'failed' ) )
			),
			__( 'Plugin version', 'goodforge-internal-linking-assistant' )    => $this->context->version,
			__( 'Database version', 'goodforge-internal-linking-assistant' )  => $this->option_text( 'db_version' ),
			__( 'First installed version', 'goodforge-internal-linking-assistant' ) => $this->option_text( 'first_version' ),
		];

		$list = [];
		foreach ( $facts as $label => $value ) {
			$list[] = [
				'label' => (string) $label,
				'value' => $value,
			];
		}

		return $list;
	}

	/**
	 * Readable build status.
	 *
	 * @param IndexState $state Build state.
	 * @return string
	 */
	private function status_text( IndexState $state ): string {
		return match ( $state->status ) {
			IndexState::RUNNING  => sprintf(
				/* translators: 1: posts indexed, 2: posts to index. */
				__( 'Building (%1$s of %2$s posts)', 'goodforge-internal-linking-assistant' ),
				number_format_i18n( $state->done ),
				number_format_i18n( $state->total )
			),
			IndexState::PAUSED   => sprintf(
				/* translators: 1: posts indexed, 2: posts to index. */
				__( 'Paused (%1$s of %2$s posts)', 'goodforge-internal-linking-assistant' ),
				number_format_i18n( $state->done ),
				number_format_i18n( $state->total )
			),
			IndexState::COMPLETE => __( 'Complete', 'goodforge-internal-linking-assistant' ),
			default              => __( 'Not built', 'goodforge-internal-linking-assistant' ),
		};
	}

	/**
	 * Readable runner.
	 *
	 * @param string $runner One of the IndexState::RUNNER_ constants, or empty.
	 * @return string
	 */
	private function runner_text( string $runner ): string {
		return match ( $runner ) {
			IndexState::RUNNER_QUEUE  => __( 'Action Scheduler', 'goodforge-internal-linking-assistant' ),
			IndexState::RUNNER_SCREEN => __( 'The Index tab (Action Scheduler didn\'t run in time)', 'goodforge-internal-linking-assistant' ),
			IndexState::RUNNER_CLI    => __( 'WP-CLI', 'goodforge-internal-linking-assistant' ),
			default                   => __( 'None', 'goodforge-internal-linking-assistant' ),
		};
	}

	/**
	 * Row counts and size of the index tables. Term rows are the database's estimate: an exact
	 * count of millions of rows would make this screen slow. Where the database gives no estimate
	 * (SQLite, as in WordPress Playground, reports zeros) the rows are counted and the size is
	 * unknown (0).
	 *
	 * @return array{terms: int, estimated: bool, links: int, unresolved: int, bytes: int}
	 */
	private function rows(): array {
		global $wpdb;

		$rows = [
			'terms'      => 0,
			'estimated'  => false,
			'links'      => 0,
			'unresolved' => 0,
			'bytes'      => 0,
		];
		if ( ! $this->schema->exists() ) {
			return $rows;
		}

		$terms = $this->schema->table( IndexSchema::TERMS );
		$links = $this->schema->table( IndexSchema::LINKS );

		$tables = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT TABLE_NAME AS name, TABLE_ROWS AS row_estimate, DATA_LENGTH + INDEX_LENGTH AS bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)',
				$terms,
				$links
			)
		);
		foreach ( (array) $tables as $table ) {
			$rows['bytes'] += (int) $table->bytes;
			if ( $terms === $table->name ) {
				$rows['terms']     = (int) $table->row_estimate;
				$rows['estimated'] = $rows['terms'] > 0;
			}
		}
		if ( ! $rows['estimated'] ) {
			$rows['terms'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $terms ) );
		}

		$counts             = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS links, COALESCE(SUM(target_id = 0), 0) AS unresolved FROM %i', $links ) );
		$rows['links']      = (int) ( $counts->links ?? 0 );
		$rows['unresolved'] = (int) ( $counts->unresolved ?? 0 );

		return $rows;
	}

	/**
	 * Readable index rows: "about" only for an estimate, the size only when known.
	 *
	 * @param array{terms: int, estimated: bool, links: int, unresolved: int, bytes: int} $rows Rows from rows().
	 * @return string
	 */
	private function rows_text( array $rows ): string {
		$terms = $rows['estimated']
			/* translators: %s: approximate number of term rows. */
			? sprintf( __( 'about %s terms', 'goodforge-internal-linking-assistant' ), number_format_i18n( $rows['terms'] ) )
			/* translators: %s: number of term rows. */
			: sprintf( __( '%s terms', 'goodforge-internal-linking-assistant' ), number_format_i18n( $rows['terms'] ) );
		$text = sprintf(
			/* translators: 1: term rows ("about 62,050 terms"), 2: number of links, 3: links to missing pages. */
			__( '%1$s, %2$s links (%3$s to missing pages)', 'goodforge-internal-linking-assistant' ),
			$terms,
			number_format_i18n( $rows['links'] ),
			number_format_i18n( $rows['unresolved'] )
		);

		return $rows['bytes'] > 0
			/* translators: 1: index rows, 2: size in megabytes. */
			? sprintf( __( '%1$s, %2$s MB', 'goodforge-internal-linking-assistant' ), $text, number_format_i18n( $rows['bytes'] / MB_IN_BYTES, 1 ) )
			: $text;
	}

	/**
	 * Published posts of the indexed types right now.
	 *
	 * @return int
	 */
	private function published_posts(): int {
		$total = 0;
		foreach ( $this->post_types->all() as $type ) {
			$total += (int) ( wp_count_posts( $type )->publish ?? 0 );
		}

		return $total;
	}

	/**
	 * Index batch actions with a status, up to ACTION_COUNT_CAP.
	 *
	 * @param string               $status Action Scheduler status, `pending` or `failed`.
	 * @param array<string, mixed> $extra Further query arguments.
	 * @return int
	 */
	private function actions( string $status, array $extra = [] ): int {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}

		$ids = as_get_scheduled_actions(
			[
				'hook'     => $this->queue->hook( BuildJob::NAME ),
				'group'    => $this->queue->group(),
				'status'   => $status,
				'per_page' => self::ACTION_COUNT_CAP,
			] + $extra,
			'ids'
		);

		return is_array( $ids ) ? count( $ids ) : 0;
	}

	/**
	 * Pending index batches that are past due by more than OVERDUE_AFTER.
	 *
	 * @return int
	 */
	private function overdue_batches(): int {
		return $this->actions(
			'pending',
			[
				'date'         => gmdate( 'Y-m-d H:i:s', time() - self::OVERDUE_AFTER ),
				'date_compare' => '<=',
			]
		);
	}

	/**
	 * A count, with "+" at the cap.
	 *
	 * @param int $count Count.
	 * @return string
	 */
	private function count_text( int $count ): string {
		return number_format_i18n( $count ) . ( $count >= self::ACTION_COUNT_CAP ? '+' : '' );
	}

	/**
	 * A version stored by the lifecycle manager.
	 *
	 * @param string $key Unprefixed option key.
	 * @return string
	 */
	private function option_text( string $key ): string {
		$value = get_option( $this->context->prefixed( $key ) );

		return is_string( $value ) && '' !== $value ? $value : __( 'None', 'goodforge-internal-linking-assistant' );
	}

	/**
	 * Date and time in the site's format and time zone.
	 *
	 * @param float $timestamp Unix time.
	 * @return string
	 */
	private function date( float $timestamp ): string {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $timestamp );
	}
}
