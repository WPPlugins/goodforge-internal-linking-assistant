<?php
/**
 * Minimal WP-CLI declarations for PHPStan: only the API that `Cli\Command` calls.
 * Signatures follow WP-CLI 2.x. Not loaded at runtime.
 *
 * @package GoodForge\Foundation
 */

// phpcs:disable

namespace {
	class WP_CLI {
		/**
		 * @param callable|object|string $callable
		 * @param array<string, mixed>   $args
		 */
		public static function add_command( string $name, $callable, array $args = [] ): bool {}

		public static function line( string $message = '' ): void {}

		public static function success( string $message ): void {}

		public static function warning( string $message ): void {}

		/**
		 * @param string|\WP_Error $message
		 * @param bool|int         $exit
		 */
		public static function error( $message, $exit = true ): void {}
	}
}

namespace WP_CLI\Utils {
	function make_progress_bar( string $message, int $count, int $interval = 100 ): object {}
}
