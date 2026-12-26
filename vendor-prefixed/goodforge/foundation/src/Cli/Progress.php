<?php
/**
 * WP-CLI progress bar wrapper.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Cli;

/**
 * Wraps the bar returned by `WP_CLI\Utils\make_progress_bar()`, which is a `cli\progress\Bar`, or
 * a no-op object when output isn't a terminal. Plugin code depends on this class only.
 */
final class Progress {

	/**
	 * Creates the wrapper.
	 *
	 * @param object $bar Bar from `make_progress_bar()`.
	 */
	public function __construct( private readonly object $bar ) {
	}

	/**
	 * Advances the bar.
	 *
	 * @param int $increment Ticks to add.
	 * @return void
	 */
	public function tick( int $increment = 1 ): void {
		if ( method_exists( $this->bar, 'tick' ) ) {
			$this->bar->tick( $increment );
		}
	}

	/**
	 * Completes the bar.
	 *
	 * @return void
	 */
	public function finish(): void {
		if ( method_exists( $this->bar, 'finish' ) ) {
			$this->bar->finish();
		}
	}
}
