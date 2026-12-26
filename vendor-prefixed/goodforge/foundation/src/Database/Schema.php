<?php
/**
 * Custom table schema.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Database;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use InvalidArgumentException;
use RuntimeException;

/**
 * A plugin's custom tables, applied with `dbDelta()` (ADR 0011).
 *
 * A plugin extends this class and lists its tables in `definitions()`. Table names are always
 * `{$wpdb->prefix}goodforge_<short>_<suffix>`. `LifecycleManager` applies the schema on a fresh
 * install and after the migrations of every upgrade; `suffixes()` feeds `Uninstaller`.
 *
 * Column definitions follow `dbDelta()`'s format, which it parses line by line:
 *
 * - one column or key per line, separated by commas;
 * - `PRIMARY KEY  (col)` with **two spaces** before the parenthesis;
 * - `KEY name (col)`, not `INDEX`;
 * - lowercase types such as `bigint unsigned`, no backticks.
 *
 * `dbDelta()` only adds and widens: it never drops or renames a column or an index. Put such
 * changes in a migration, which runs before the schema is applied.
 */
abstract class Schema {

	/**
	 * Creates the schema.
	 *
	 * @param PluginContext $context Plugin context.
	 */
	public function __construct( protected readonly PluginContext $context ) {
	}

	/**
	 * Table definitions: unprefixed suffix => the column and key lines inside `CREATE TABLE ( ... )`.
	 *
	 * @return array<string, string> For example `[ 'links' => "id bigint unsigned NOT NULL AUTO_INCREMENT,\nPRIMARY KEY  (id)" ]`.
	 */
	abstract protected function definitions(): array;

	/**
	 * Unprefixed table suffixes, for `Uninstaller::uninstall()`.
	 *
	 * @return list<string>
	 *
	 * @throws InvalidArgumentException When a suffix isn't lowercase letters, digits or underscores.
	 */
	public function suffixes(): array {
		$suffixes = array_keys( $this->definitions() );
		foreach ( $suffixes as $suffix ) {
			self::assert_suffix( $suffix );
		}

		return $suffixes;
	}

	/**
	 * Full table name of a declared table, for example `wp_goodforge_ila_links`.
	 *
	 * @param string $suffix Declared suffix.
	 * @return string
	 *
	 * @throws InvalidArgumentException When the suffix isn't declared.
	 */
	public function table( string $suffix ): string {
		if ( ! array_key_exists( $suffix, $this->definitions() ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error message, never rendered as HTML.
			throw new InvalidArgumentException( sprintf( 'Table "%s" isn\'t declared in the schema.', $suffix ) );
		}
		self::assert_suffix( $suffix );

		global $wpdb;

		return $wpdb->prefix . $this->context->prefixed( $suffix );
	}

	/**
	 * Creates missing tables and adds missing columns and keys.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a table still doesn't exist afterwards.
	 */
	public function apply(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset = $wpdb->get_charset_collate();
		$sql     = [];
		foreach ( $this->definitions() as $suffix => $columns ) {
			$sql[] = sprintf( "CREATE TABLE %s (\n%s\n) %s;", $this->table( $suffix ), trim( $columns ), $charset );
		}

		if ( [] === $sql ) {
			return;
		}

		dbDelta( $sql );

		$missing = $this->missing_tables();
		if ( [] !== $missing ) {
			$message = sprintf(
				'Could not create table(s) %s. Database error: %s',
				implode( ', ', $missing ),
				'' !== $wpdb->last_error ? $wpdb->last_error : 'none reported'
			);
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Logged and stored for an admin notice, which escapes it.
			throw new RuntimeException( $message );
		}
	}

	/**
	 * Whether every declared table exists.
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return [] === $this->missing_tables();
	}

	/**
	 * Declared tables that don't exist.
	 *
	 * @return list<string> Full table names.
	 */
	private function missing_tables(): array {
		global $wpdb;

		$missing = [];
		foreach ( array_keys( $this->definitions() ) as $suffix ) {
			$table = $this->table( $suffix );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check of our own table; must not be cached across a dbDelta() call.
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}

		return $missing;
	}

	/**
	 * Validates a table suffix.
	 *
	 * @param string $suffix Suffix.
	 * @return void
	 *
	 * @throws InvalidArgumentException When it isn't lowercase letters, digits or underscores.
	 */
	private static function assert_suffix( string $suffix ): void {
		if ( 1 !== preg_match( '/^[a-z0-9_]+$/', $suffix ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error message, never rendered as HTML.
			throw new InvalidArgumentException( sprintf( 'Invalid table suffix "%s".', $suffix ) );
		}
	}
}
