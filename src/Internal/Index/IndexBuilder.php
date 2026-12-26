<?php
/**
 * Index build control.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Jobs\JobQueue;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use RuntimeException;

/**
 * Starts, pauses and resumes the full index build, and keeps it moving when Action Scheduler
 * stalls (gate G1): while the progress screen polls, a build with no progress for STALL_AFTER
 * seconds (KICKSTART_AFTER before its first batch) runs a batch in the poll request, and a build
 * with no queued batch gets one again.
 *
 * Nothing here runs on activation: a build starts only when someone asks for it.
 */
final class IndexBuilder {

	/**
	 * Seconds without progress after which the progress screen runs batches itself. Action
	 * Scheduler saves progress after every chunk and pauses about 5 seconds between runs, so a
	 * working queue never looks stalled.
	 */
	public const STALL_AFTER = 10;

	/**
	 * Seconds before the progress screen starts a fresh build that hasn't indexed anything yet.
	 * Action Scheduler's async runner only starts from admin page loads, not from the REST request
	 * that started the build, so without this a new build could wait for WP-Cron (up to a minute).
	 */
	public const KICKSTART_AFTER = 3;

	/**
	 * Creates the builder.
	 *
	 * @param PluginContext $context    Plugin context.
	 * @param BuildJob      $job        Batch job.
	 * @param PostIndexer   $indexer    Index writer.
	 * @param PostTypes     $post_types Indexed post types.
	 * @param JobQueue      $queue      Job queue.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly BuildJob $job,
		private readonly PostIndexer $indexer,
		private readonly PostTypes $post_types,
		private readonly JobQueue $queue,
	) {
	}

	/**
	 * Seconds to wait when another request holds the batch lock during run_here().
	 */
	private const LOCK_WAIT = 1;

	/**
	 * Starts a full build from scratch: empties the tables and queues the first batch.
	 *
	 * @param bool $schedule Whether to queue the first batch in Action Scheduler. WP-CLI passes
	 *                       false and runs the batches itself with run_here().
	 * @return IndexState
	 *
	 * @throws RuntimeException When the tables can't be emptied.
	 */
	public function start( bool $schedule = true ): IndexState {
		$this->queue->cancel( BuildJob::NAME );
		$this->indexer->clear();

		$now   = microtime( true );
		$state = new IndexState(
			status: IndexState::RUNNING,
			total: $this->count_posts(),
			started: $now,
			updated: $now,
		);
		$state->save( $this->context );

		if ( $schedule ) {
			$this->job->start();
		}

		return $state;
	}

	/**
	 * Pauses a running build. The batch in progress, if any, finishes its chunk.
	 *
	 * @return IndexState
	 */
	public function pause(): IndexState {
		$state = IndexState::load( $this->context );
		if ( IndexState::RUNNING === $state->status ) {
			$state->status = IndexState::PAUSED;
			$state->save( $this->context );
			$this->queue->cancel( BuildJob::NAME );
		}

		return $state;
	}

	/**
	 * Resumes a paused build where it stopped.
	 *
	 * @param bool $schedule Whether to queue the next batch in Action Scheduler (see start()).
	 * @return IndexState
	 */
	public function resume( bool $schedule = true ): IndexState {
		$state = IndexState::load( $this->context );
		if ( IndexState::PAUSED === $state->status ) {
			$state->status  = IndexState::RUNNING;
			$state->updated = microtime( true );
			$state->save( $this->context );
			if ( $schedule ) {
				$this->job->start();
			}
		}

		return $state;
	}

	/**
	 * Runs a running build to its end in this request, batch after batch (WP-CLI). Cancels the
	 * queued Action Scheduler batch first; the batch lock still keeps any other runner from
	 * overlapping. Stops when the build completes, is paused from another request, or is
	 * replaced by a new build.
	 *
	 * When this request ends early (Ctrl-C), the build stays running: the progress screen queues
	 * it again, or the next run_here() continues it.
	 *
	 * @param callable(IndexState): void $after_batch Called after every batch, with the stored state.
	 * @param callable(int): void|null   $wait        Waits the given seconds when another request holds the lock; sleep() by default.
	 * @return IndexState Final state: complete, paused, or a newer build's state.
	 *
	 * @throws RuntimeException When an index query fails.
	 */
	public function run_here( callable $after_batch, ?callable $wait = null ): IndexState {
		$wait ??= static function ( int $seconds ): void {
			sleep( $seconds );
		};

		$this->queue->cancel( BuildJob::NAME );

		$build = IndexState::load_fresh( $this->context );
		$state = $build;
		while ( IndexState::RUNNING === $state->status && $state->same_build( $build ) ) {
			$ran   = $this->job->run_now( IndexState::RUNNER_CLI );
			$after = IndexState::load_fresh( $this->context );

			if ( ! $ran && $after->done === $state->done && $after->same_build( $build ) && IndexState::RUNNING === $after->status ) {
				$wait( self::LOCK_WAIT );
			}

			$after_batch( $after );
			$state = IndexState::load_fresh( $this->context );
		}

		return $state;
	}

	/**
	 * Current state.
	 *
	 * @return IndexState
	 */
	public function state(): IndexState {
		return IndexState::load( $this->context );
	}

	/**
	 * Called by the progress screen's poll: keeps a running build moving when Action Scheduler
	 * doesn't. Runs at most one batch (about one second).
	 *
	 * @return bool Whether this request ran a batch.
	 */
	public function keep_moving(): bool {
		$state = IndexState::load( $this->context );
		if ( IndexState::RUNNING !== $state->status ) {
			return false;
		}

		if ( ! $this->queue->is_scheduled( BuildJob::NAME ) ) {
			$this->job->start();
		}

		// Once the screen has taken over, it keeps going on every poll until Action Scheduler makes
		// progress by itself again (its batches clear by_screen).
		$wait = 0 === $state->done ? self::KICKSTART_AFTER : self::STALL_AFTER;
		if ( ! $state->by_screen && microtime( true ) - $state->updated < $wait ) {
			return false;
		}

		return $this->job->run_now();
	}

	/**
	 * Published posts of the indexed types.
	 *
	 * @return int
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function count_posts(): int {
		global $wpdb;

		$types = $this->post_types->all();
		if ( [] === $types ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- One count at the start of a build; placeholders built above.
		$count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})", $types ) );
		if ( '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reported as a REST error message, which escapes it.
			throw new RuntimeException( 'Index query failed (count posts): ' . $wpdb->last_error );
		}

		return (int) $count;
	}
}
