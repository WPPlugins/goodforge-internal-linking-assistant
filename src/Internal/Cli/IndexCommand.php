<?php
/**
 * `wp goodforge ila index`.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Cli;

use GoodForge\InternalLinking\Internal\Index\IndexBuilder;
use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Cli\Command;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use Throwable;

/**
 * Builds the index in the WP-CLI process, for very large sites and scheduled maintenance.
 *
 * Continues an unfinished build (running or paused) from where it stopped; otherwise, or with
 * `--restart`, empties the index and builds it from scratch. Batches are the same ones Action
 * Scheduler runs, under the same lock, so nothing indexes twice.
 */
final class IndexCommand extends Command {

	/**
	 * Creates the command.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param IndexBuilder  $builder Index build control.
	 */
	public function __construct( PluginContext $context, private readonly IndexBuilder $builder ) {
		parent::__construct( $context );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function name(): string {
		return 'index';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function shortdesc(): string {
		return 'Builds the internal link index. Continues an unfinished build unless --restart is given.';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function synopsis(): array {
		return [
			[
				'type'        => 'flag',
				'name'        => 'restart',
				'description' => 'Empty the index and build it from scratch, even when a build is unfinished.',
				'optional'    => true,
			],
		];
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param list<string>               $args       Positional arguments (none).
	 * @param array<string, string|bool> $assoc_args Flags.
	 * @return void
	 */
	protected function run( array $args, array $assoc_args ): void {
		$started = microtime( true );

		try {
			$state = $this->prepare( ! empty( $assoc_args['restart'] ) );
		} catch ( Throwable $error ) {
			$this->error( 'The index build could not start: ' . $error->getMessage() );
		}

		$first    = $state;
		$progress = $this->progress( 'Indexing posts', max( 0, $state->total - $state->done ) );
		$done     = $state->done;

		try {
			$state = $this->builder->run_here(
				static function ( IndexState $after ) use ( $progress, &$done ): void {
					if ( $after->done > $done ) {
						$progress->tick( $after->done - $done );
						$done = $after->done;
					}

					// Long runs: drop the per-request object cache so memory stays flat.
					if ( wp_cache_supports( 'flush_runtime' ) ) {
						wp_cache_flush_runtime();
					}
				}
			);
		} catch ( Throwable $error ) {
			$progress->finish();
			$this->error( 'The index build failed: ' . $error->getMessage() . ' Run the command again to continue it.' );
		}

		$progress->finish();

		if ( ! $state->same_build( $first ) ) {
			$this->error( 'A new build was started from Tools > Link Health while this one ran. It continues in the background.' );
		}

		if ( IndexState::PAUSED === $state->status ) {
			$this->error( sprintf( 'The build was paused from Tools > Link Health after %1$d of %2$d posts. Run the command again to continue it.', $state->done, $state->total ) );
		}

		$this->success( sprintf( 'Indexed %1$d posts in %2$.1f s.', $state->done, microtime( true ) - $started ) );
	}

	/**
	 * Puts the build in the running state without queuing it, and says what happens.
	 *
	 * @param bool $restart Whether to start from scratch even when a build is unfinished.
	 * @return IndexState
	 */
	private function prepare( bool $restart ): IndexState {
		$state = $this->builder->state();

		if ( $restart || ! in_array( $state->status, [ IndexState::RUNNING, IndexState::PAUSED ], true ) ) {
			$state = $this->builder->start( false );
			$this->line( sprintf( 'Indexing %d published posts.', $state->total ) );

			return $state;
		}

		$state = IndexState::PAUSED === $state->status ? $this->builder->resume( false ) : $state;
		$this->line( sprintf( 'Continuing the unfinished build: %1$d of %2$d posts indexed.', $state->done, $state->total ) );

		return $state;
	}
}
