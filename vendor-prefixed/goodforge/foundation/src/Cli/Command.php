<?php
/**
 * WP-CLI command base.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Cli;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use InvalidArgumentException;
use WP_CLI;

/**
 * Base for a plugin's WP-CLI command, registered as `wp goodforge <short> <name>`.
 *
 * A subclass names the command, describes it and implements `run()`. It registers only when
 * WP-CLI is running. Several plugins can add commands under `wp goodforge`; WP-CLI creates the
 * `goodforge` and `goodforge <short>` levels on its own.
 *
 * All WP-CLI calls go through this class, so plugin commands stay testable and plugins need no
 * WP-CLI stubs for static analysis.
 */
abstract class Command implements Hookable {

	/**
	 * Creates the command.
	 *
	 * @param PluginContext $context Plugin context.
	 */
	public function __construct( protected readonly PluginContext $context ) {
	}

	/**
	 * Command name after `wp goodforge <short>`, for example `index` or `index status`.
	 *
	 * @return string Lowercase words of letters, digits and hyphens, separated by single spaces.
	 */
	abstract protected function name(): string;

	/**
	 * One-line description shown in `wp help`.
	 *
	 * @return string
	 */
	abstract protected function shortdesc(): string;

	/**
	 * Runs the command.
	 *
	 * @param list<string>               $args       Positional arguments.
	 * @param array<string, string|bool> $assoc_args Flags and options.
	 * @return void
	 */
	abstract protected function run( array $args, array $assoc_args ): void;

	/**
	 * Arguments and options in WP-CLI's synopsis format.
	 *
	 * @return list<array<string, mixed>> For example `[ [ 'type' => 'flag', 'name' => 'rebuild', 'optional' => true ] ]`.
	 */
	protected function synopsis(): array {
		return [];
	}

	/**
	 * Full command, for example `goodforge ila index`.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the name isn't lowercase words separated by single spaces.
	 */
	public function command(): string {
		$name = $this->name();
		if ( 1 !== preg_match( '/^[a-z][a-z0-9-]*( [a-z][a-z0-9-]*)*$/', $name ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error message, never rendered as HTML.
			throw new InvalidArgumentException( sprintf( 'Invalid command name "%s".', $name ) );
		}

		return 'goodforge ' . $this->context->short_code . ' ' . $name;
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		if ( ! self::is_cli() ) {
			return;
		}

		WP_CLI::add_command(
			$this->command(),
			[ $this, '__invoke' ],
			[
				'shortdesc' => $this->shortdesc(),
				'synopsis'  => $this->synopsis(),
			]
		);
	}

	/**
	 * WP-CLI entry point.
	 *
	 * @param array<int, string>              $args       Positional arguments.
	 * @param array<string, string|bool|null> $assoc_args Flags and options.
	 * @return void
	 */
	public function __invoke( array $args, array $assoc_args = [] ): void {
		$this->run(
			array_values( array_map( 'strval', $args ) ),
			array_map( static fn ( mixed $value ): string|bool => is_bool( $value ) ? $value : (string) $value, $assoc_args )
		);
	}

	/**
	 * Whether this request runs under WP-CLI.
	 *
	 * @return bool
	 */
	public static function is_cli(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	/**
	 * Prints a line.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function line( string $message ): void {
		WP_CLI::line( $message );
	}

	/**
	 * Prints a success message.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function success( string $message ): void {
		WP_CLI::success( $message );
	}

	/**
	 * Prints a warning.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function warning( string $message ): void {
		WP_CLI::warning( $message );
	}

	/**
	 * Prints an error and stops with exit code 1.
	 *
	 * @param string $message Message.
	 * @return never
	 */
	protected function error( string $message ): never {
		WP_CLI::error( $message );
		exit( 1 );
		// WP_CLI::error() already exits; this satisfies `never` if a test double returns.
	}

	/**
	 * Starts a progress bar.
	 *
	 * @param string $message Label.
	 * @param int    $total   Number of ticks.
	 * @return Progress
	 */
	protected function progress( string $message, int $total ): Progress {
		return new Progress( \WP_CLI\Utils\make_progress_bar( $message, $total ) );
	}
}
