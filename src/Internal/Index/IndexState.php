<?php
/**
 * Index build state.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * Progress of the index build, kept in one non-autoloaded option, `goodforge_ila_index_state`
 * (plan 4.4: no autoloaded options besides the settings and version rows).
 *
 * The cursor here is authoritative: Action Scheduler batches and batches run by the progress
 * screen both read it, so neither repeats work the other already did.
 */
final class IndexState {

	public const IDLE     = 'idle';
	public const RUNNING  = 'running';
	public const PAUSED   = 'paused';
	public const COMPLETE = 'complete';

	public const DEFAULT_CHUNK = 25;

	public const RUNNER_QUEUE  = 'queue';
	public const RUNNER_SCREEN = 'screen';
	public const RUNNER_CLI    = 'cli';

	private const RUNNERS = [ self::RUNNER_QUEUE, self::RUNNER_SCREEN, self::RUNNER_CLI ];

	/**
	 * Longest stored error message.
	 */
	private const ERROR_LENGTH = 500;

	/**
	 * Creates a state.
	 *
	 * @param string $status   One of the status constants.
	 * @param int    $cursor   Highest post ID indexed in this build.
	 * @param int    $done     Posts indexed in this build.
	 * @param int    $total    Posts to index, counted at the start.
	 * @param int    $chunk    Posts per chunk; the memory guard lowers it.
	 * @param float  $started  Start time (Unix, microseconds), 0 before the first build.
	 * @param float  $finished Completion time, 0 while not complete.
	 * @param float  $updated  Time of the last progress, for the stall check.
	 * @param bool   $by_screen Whether the last batch ran in a progress-screen request rather than
	 *                          in Action Scheduler; the screen then keeps going on every poll.
	 * @param string $runner   What ran the last batch: Action Scheduler, the progress screen or
	 *                         WP-CLI (one of the RUNNER_ constants), empty before the first batch.
	 * @param string $error    Message of the last failed batch of this build, empty when none.
	 * @param float  $error_at Time of that failure, 0 when none.
	 */
	public function __construct(
		public string $status = self::IDLE,
		public int $cursor = 0,
		public int $done = 0,
		public int $total = 0,
		public int $chunk = self::DEFAULT_CHUNK,
		public float $started = 0.0,
		public float $finished = 0.0,
		public float $updated = 0.0,
		public bool $by_screen = false,
		public string $runner = '',
		public string $error = '',
		public float $error_at = 0.0,
	) {
	}

	/**
	 * Option name.
	 *
	 * @param PluginContext $context Plugin context.
	 * @return string
	 */
	public static function option( PluginContext $context ): string {
		return $context->prefixed( 'index_state' );
	}

	/**
	 * Loads the stored state, or an idle one.
	 *
	 * @param PluginContext $context Plugin context.
	 * @return self
	 */
	public static function load( PluginContext $context ): self {
		$raw = get_option( self::option( $context ), [] );
		$raw = is_array( $raw ) ? $raw : [];

		$status = isset( $raw['status'] ) && in_array( $raw['status'], [ self::IDLE, self::RUNNING, self::PAUSED, self::COMPLETE ], true ) ? $raw['status'] : self::IDLE;

		return new self(
			$status,
			self::int( $raw, 'cursor', 0 ),
			self::int( $raw, 'done', 0 ),
			self::int( $raw, 'total', 0 ),
			max( 1, self::int( $raw, 'chunk', self::DEFAULT_CHUNK ) ),
			self::float( $raw, 'started' ),
			self::float( $raw, 'finished' ),
			self::float( $raw, 'updated' ),
			! empty( $raw['by_screen'] ),
			isset( $raw['runner'] ) && in_array( $raw['runner'], self::RUNNERS, true ) ? $raw['runner'] : '',
			isset( $raw['error'] ) && is_string( $raw['error'] ) ? $raw['error'] : '',
			self::float( $raw, 'error_at' ),
		);
	}

	/**
	 * Loads the stored state from the database, skipping the object cache. A long request (a
	 * WP-CLI build, or a batch between chunks) uses it to see a pause or a new build started by
	 * another request.
	 *
	 * @param PluginContext $context Plugin context.
	 * @return self
	 */
	public static function load_fresh( PluginContext $context ): self {
		wp_cache_delete( self::option( $context ), 'options' );

		return self::load( $context );
	}

	/**
	 * Whether this state belongs to the same build as another one (same start time).
	 *
	 * @param self $other Other state.
	 * @return bool
	 */
	public function same_build( self $other ): bool {
		return abs( $this->started - $other->started ) < 0.000001;
	}

	/**
	 * Stores the state, never autoloaded.
	 *
	 * @param PluginContext $context Plugin context.
	 * @return void
	 */
	public function save( PluginContext $context ): void {
		update_option( self::option( $context ), $this->to_array(), false );
	}

	/**
	 * Records a failed batch: its message, cut to a safe length, and the time.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	public function fail( string $message ): void {
		$this->error    = mb_substr( $message, 0, self::ERROR_LENGTH );
		$this->error_at = microtime( true );
	}

	/**
	 * Progress in percent, 0-100.
	 *
	 * @return int
	 */
	public function percent(): int {
		if ( self::COMPLETE === $this->status ) {
			return 100;
		}
		if ( $this->total <= 0 ) {
			return 0;
		}

		return (int) min( 99, floor( $this->done * 100 / $this->total ) );
	}

	/**
	 * Plain array for storage and the REST response.
	 *
	 * @return array{status: string, cursor: int, done: int, total: int, chunk: int, started: float, finished: float, updated: float, by_screen: bool, runner: string, error: string, error_at: float}
	 */
	public function to_array(): array {
		return [
			'status'    => $this->status,
			'cursor'    => $this->cursor,
			'done'      => $this->done,
			'total'     => $this->total,
			'chunk'     => $this->chunk,
			'started'   => $this->started,
			'finished'  => $this->finished,
			'updated'   => $this->updated,
			'by_screen' => $this->by_screen,
			'runner'    => $this->runner,
			'error'     => $this->error,
			'error_at'  => $this->error_at,
		];
	}

	/**
	 * Reads a non-negative integer.
	 *
	 * @param array<mixed> $raw      Stored array.
	 * @param string       $key      Key.
	 * @param int          $fallback Default.
	 * @return int
	 */
	private static function int( array $raw, string $key, int $fallback ): int {
		return isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? max( 0, (int) $raw[ $key ] ) : $fallback;
	}

	/**
	 * Reads a non-negative float.
	 *
	 * @param array<mixed> $raw Stored array.
	 * @param string       $key Key.
	 * @return float
	 */
	private static function float( array $raw, string $key ): float {
		return isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? max( 0.0, (float) $raw[ $key ] ) : 0.0;
	}
}
