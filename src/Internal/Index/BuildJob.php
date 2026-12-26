<?php
/**
 * Index build batches.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Api\Hooks;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Jobs\BatchJob;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Jobs\JobQueue;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Support\Logger;
use RuntimeException;
use Throwable;

/**
 * One batch of the full index build, run by Action Scheduler (`goodforge_ila_index_batch`) or,
 * when Action Scheduler stalls, by the progress screen (gate G1 decisions):
 *
 * - Posts are read in chunks after the stored cursor until about one second of work is spent.
 *   A chunk that would likely overrun the budget isn't started, but every batch does at least one.
 * - The memory guard halves the chunk size when usage passes half of `memory_limit`.
 * - A lock option keeps batches single, whoever runs them.
 * - The cursor lives in IndexState, so a batch never repeats another one's work.
 * - Before saving progress, a batch rereads the stored state: a pause from another request is
 *   kept (with this chunk's progress), and a build replaced by a new one is left alone.
 */
final class BuildJob extends BatchJob {

	public const NAME = 'index_batch';

	private const MIN_CHUNK    = 2;
	private const MEMORY_SHARE = 0.5;
	private const LOCK_TTL     = 60;

	/**
	 * What runs the batch in progress: Action Scheduler unless run_now() says otherwise.
	 *
	 * @var string One of the IndexState::RUNNER_ constants.
	 */
	private string $runner = IndexState::RUNNER_QUEUE;

	/**
	 * Creates the job.
	 *
	 * @param PluginContext $context      Plugin context.
	 * @param JobQueue      $queue        Job queue.
	 * @param Logger        $logger       Logger.
	 * @param PostIndexer   $indexer      Index writer.
	 * @param PostTypes     $post_types   Indexed post types.
	 * @param float         $time_budget  Seconds of work per batch.
	 * @param int|null      $memory_limit Memory limit in bytes; null reads `memory_limit`.
	 */
	public function __construct(
		PluginContext $context,
		JobQueue $queue,
		Logger $logger,
		private readonly PostIndexer $indexer,
		private readonly PostTypes $post_types,
		private readonly float $time_budget = 1.0,
		private readonly ?int $memory_limit = null,
	) {
		parent::__construct( $context, $queue, $logger );
	}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return self::NAME;
	}

	/**
	 * Runs one batch now, in this request. Used by the progress screen when Action Scheduler
	 * hasn't made progress for a while, and by WP-CLI.
	 *
	 * @param string $runner What runs it: IndexState::RUNNER_SCREEN (the progress screen, which
	 *                       then keeps running batches on every poll) or IndexState::RUNNER_CLI.
	 * @return bool Whether a batch ran (false when another one holds the lock or the build isn't running).
	 */
	public function run_now( string $runner = IndexState::RUNNER_SCREEN ): bool {
		$state = IndexState::load_fresh( $this->context );
		if ( IndexState::RUNNING !== $state->status ) {
			return false;
		}

		$this->runner = $runner;
		try {
			$this->process_batch( [], $state->chunk );
		} finally {
			$this->runner = IndexState::RUNNER_QUEUE;
		}
		$after = IndexState::load_fresh( $this->context );

		return $after->done !== $state->done || IndexState::COMPLETE === $after->status;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<array-key, mixed> $cursor     Ignored: the cursor is read from IndexState.
	 * @param int                     $batch_size Ignored: the chunk size is read from IndexState.
	 * @return array<array-key, mixed>|null
	 *
	 * @throws Throwable When the batch fails, after its message is kept in the build state.
	 */
	protected function process_batch( array $cursor, int $batch_size ): ?array {
		$state = IndexState::load_fresh( $this->context );
		if ( IndexState::RUNNING !== $state->status ) {
			return null;
		}

		if ( ! $this->lock() ) {
			// Another batch is running. Requeue: Action Scheduler picks this up again shortly.
			return [ 'retry' => true ];
		}

		try {
			return $this->work( $state );
		} catch ( Throwable $error ) {
			$this->record_failure( $state, $error );
			throw $error;
		} finally {
			$this->unlock();
		}
	}

	/**
	 * Indexes chunks until the budget is spent or the build is complete.
	 *
	 * @param IndexState $state Build state, saved after every chunk.
	 * @return array<array-key, mixed>|null Next cursor, or null when complete.
	 */
	private function work( IndexState $state ): ?array {
		$started    = microtime( true );
		$last_chunk = 0.0;
		$types      = $this->post_types->all();
		$limit      = $this->memory_limit ?? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		// At least one chunk per batch, so the build always moves; then more while the next one
		// likely fits the budget.
		$first = true;
		while ( $first || microtime( true ) - $started + $last_chunk < $this->time_budget ) {
			$first         = false;
			$chunk_started = microtime( true );
			$posts         = $this->next_posts( $state->cursor, $state->chunk, $types );

			if ( [] === $posts ) {
				$state->status   = IndexState::COMPLETE;
				$state->finished = microtime( true );
				$state->updated  = $state->finished;
				$state->save( $this->context );

				/**
				 * Fires once when a full index build completes.
				 *
				 * @param int $posts Number of posts indexed.
				 */
				do_action( Hooks::INDEX_COMPLETED, $state->done ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed constant from Api\Hooks.

				return null;
			}

			// The cursor moves past every post read, indexed or left out by `goodforge_ila_indexable`.
			$cursor = (int) end( $posts )->ID;
			$posts  = array_values(
				array_filter(
					$posts,
					fn ( object $post ): bool => $this->post_types->indexable( (int) $post->ID, (string) $post->post_type )
				)
			);
			$this->indexer->index( $posts, $types );

			$state->cursor    = $cursor;
			$state->done     += count( $posts );
			$state->updated   = microtime( true );
			$state->by_screen = IndexState::RUNNER_SCREEN === $this->runner;
			$state->runner    = $this->runner;
			unset( $posts );

			if ( $limit > 0 && memory_get_usage() > $limit * self::MEMORY_SHARE && $state->chunk > self::MIN_CHUNK ) {
				$state->chunk = max( self::MIN_CHUNK, intdiv( $state->chunk, 2 ) );
			}

			$stored = IndexState::load_fresh( $this->context );
			if ( ! $stored->same_build( $state ) ) {
				// A new build started while this chunk ran: it owns the state now.
				return null;
			}
			if ( IndexState::RUNNING !== $stored->status ) {
				// Paused while this chunk ran: keep the pause and this chunk's progress.
				$state->status = $stored->status;
				$state->save( $this->context );

				return null;
			}

			$state->save( $this->context );
			$last_chunk = microtime( true ) - $chunk_started;
		}

		return [ 'cursor' => $state->cursor ];
	}

	/**
	 * Next published posts after the cursor, oldest ID first. Only the columns the index needs,
	 * so no post objects or caches build up during a long build.
	 *
	 * @param int          $cursor Last indexed post ID.
	 * @param int          $limit  Posts to read.
	 * @param list<string> $types  Post types.
	 * @return list<object{ID: string, post_title: string, post_content: string, post_type: string}>
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function next_posts( int $cursor, int $limit, array $types ): array {
		global $wpdb;

		if ( [] === $types ) {
			return [];
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Batched read of the posts table; caching per batch makes no sense. Placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content, post_type FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$placeholders}) ORDER BY ID ASC LIMIT %d", array_merge( [ $cursor ], $types, [ $limit ] ) ) );
		if ( '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged by the batch job, never rendered.
			throw new RuntimeException( 'Index query failed (read posts): ' . $wpdb->last_error );
		}

		return is_array( $rows ) ? array_values( $rows ) : [];
	}

	/**
	 * Keeps the message of a failed batch in the build state, for the index health screen. The
	 * caller still rethrows, so Action Scheduler marks the action failed and the logger logs it.
	 *
	 * @param IndexState $state Build state the batch started with.
	 * @param Throwable  $error Failure.
	 * @return void
	 */
	private function record_failure( IndexState $state, Throwable $error ): void {
		$stored = IndexState::load_fresh( $this->context );
		if ( ! $stored->same_build( $state ) ) {
			return;
		}

		$stored->fail( $error->getMessage() );
		$stored->save( $this->context );
	}

	/**
	 * Takes the batch lock. A lock older than LOCK_TTL is stale and replaced.
	 *
	 * @return bool
	 */
	private function lock(): bool {
		$name = $this->context->prefixed( 'index_lock' );

		if ( add_option( $name, time() + self::LOCK_TTL, '', false ) ) {
			return true;
		}

		$expires = get_option( $name, 0 );
		if ( is_numeric( $expires ) && (int) $expires > time() ) {
			return false;
		}

		delete_option( $name );

		return (bool) add_option( $name, time() + self::LOCK_TTL, '', false );
	}

	/**
	 * Releases the batch lock.
	 *
	 * @return void
	 */
	private function unlock(): void {
		delete_option( $this->context->prefixed( 'index_lock' ) );
	}
}
