<?php
/**
 * Shared suite page.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin;

use Closure;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use InvalidArgumentException;

/**
 * One admin page shared by the plugins of a bundle, for example Tools > Link Health (ADR 0023).
 *
 * Every plugin of the suite creates its own instance from its own scoped copy of the foundation.
 * The first instance to run on `admin_menu` registers the page and becomes its owner; the others
 * register nothing. The owner draws the title and the tab bar and runs the active tab's callbacks.
 * Plugins add tabs through the `goodforge_suite_<suite>_tabs` filter, usually with `SuiteTab`.
 *
 * Everything shared between copies is a plain string or array, because Strauss renames classes
 * but not strings: the page slug, the filter name and the `contract` version in each tab.
 */
final class SuitePage implements Hookable {

	/**
	 * Tab contract version this copy understands (ADR 0023).
	 */
	public const CONTRACT = 1;

	/**
	 * Parent menu: Tools.
	 */
	public const PARENT = 'tools.php';

	/**
	 * Capability of the page itself.
	 */
	public const CAPABILITY = 'manage_options';

	/**
	 * Query argument of the active tab. `tab` is left to each plugin's own shell.
	 */
	public const TAB_ARG = 'suite_tab';

	/**
	 * Hook suffix when this instance owns the page, otherwise an empty string.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Creates the page.
	 *
	 * @param string                     $suite Suite slug, for example `link-health`.
	 * @param (Closure(): string)|string $title Page and menu title, for example "Link Health". Pass a closure that
	 *                                          translates it: plugins boot before `init`, when translating is too early.
	 *
	 * @throws InvalidArgumentException When the suite slug isn't lowercase letters, digits or hyphens.
	 */
	public function __construct(
		private readonly string $suite,
		private readonly Closure|string $title,
	) {
		if ( 1 !== preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $suite ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer error message, never rendered as HTML.
			throw new InvalidArgumentException( sprintf( 'Invalid suite slug "%s".', $suite ) );
		}
	}

	/**
	 * Menu slug of a suite page, for example `goodforge-link-health`.
	 *
	 * @param string $suite Suite slug.
	 * @return non-falsy-string
	 */
	public static function menu_slug( string $suite ): string {
		return 'goodforge-' . $suite;
	}

	/**
	 * Screen id (and page hook) of a suite page, for example `tools_page_goodforge-link-health`.
	 *
	 * @param string $suite Suite slug.
	 * @return non-falsy-string
	 */
	public static function screen_id( string $suite ): string {
		return 'tools_page_' . self::menu_slug( $suite );
	}

	/**
	 * Filter that collects a suite's tabs, for example `goodforge_suite_link-health_tabs`.
	 *
	 * @param string $suite Suite slug.
	 * @return non-falsy-string
	 */
	public static function tabs_filter( string $suite ): string {
		return 'goodforge_suite_' . $suite . '_tabs';
	}

	/**
	 * URL of a tab on a suite page.
	 *
	 * @param string $suite Suite slug.
	 * @param string $tab   Tab slug.
	 * @return string
	 */
	public static function tab_url( string $suite, string $tab ): string {
		return add_query_arg(
			[
				'page'        => self::menu_slug( $suite ),
				self::TAB_ARG => $tab,
			],
			admin_url( self::PARENT )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', [ $this, 'register_page' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	/**
	 * Registers the page unless another copy already did.
	 *
	 * @return void
	 */
	public function register_page(): void {
		if ( '' !== $this->hook_suffix || false !== has_action( self::screen_id( $this->suite ) ) ) {
			return;
		}

		$title       = $this->title();
		$hook_suffix = add_submenu_page(
			self::PARENT,
			$title,
			$title,
			self::CAPABILITY,
			self::menu_slug( $this->suite ),
			[ $this, 'render' ]
		);

		if ( false !== $hook_suffix ) {
			$this->hook_suffix = $hook_suffix;
		}
	}

	/**
	 * The page title, translated on first use.
	 *
	 * @return string
	 */
	private function title(): string {
		return $this->title instanceof Closure ? (string) ( $this->title )() : $this->title;
	}

	/**
	 * Whether this instance registered the page.
	 *
	 * @return bool
	 */
	public function is_owner(): bool {
		return '' !== $this->hook_suffix;
	}

	/**
	 * Tabs the current user may see, in display order.
	 *
	 * @return array<string, array{label: string, order: int, render: callable(): void, enqueue: callable(): void}>
	 */
	public function tabs(): array {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Shared, unprefixed suite contract (ADR 0023); starts with goodforge_suite_.
		$raw = apply_filters( self::tabs_filter( $this->suite ), [] );
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$tabs = [];
		foreach ( $raw as $slug => $tab ) {
			if ( ! is_string( $slug ) || 1 !== preg_match( '/^[a-z0-9-]+$/', $slug ) || ! self::is_valid_tab( $tab ) ) {
				continue;
			}
			if ( ! current_user_can( $tab['capability'] ) ) {
				continue;
			}

			$tabs[ $slug ] = [
				'label'   => $tab['label'],
				'order'   => $tab['order'],
				'render'  => $tab['render'],
				'enqueue' => $tab['enqueue'],
			];
		}

		uasort(
			$tabs,
			static fn ( array $a, array $b ): int => [ $a['order'], $a['label'] ] <=> [ $b['order'], $b['label'] ]
		);

		return $tabs;
	}

	/**
	 * Slug of the active tab: the requested one if the user may see it, otherwise the first.
	 *
	 * @param array<string, mixed> $tabs Visible tabs.
	 * @return string|null Null when there is no tab.
	 */
	public function active_tab( array $tabs ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation argument.
		$requested = isset( $_GET[ self::TAB_ARG ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::TAB_ARG ] ) ) : '';

		if ( '' !== $requested && array_key_exists( $requested, $tabs ) ) {
			return $requested;
		}

		$first = array_key_first( $tabs );

		return null === $first ? null : (string) $first;
	}

	/**
	 * Enqueues the active tab's assets on the page, when this instance owns it.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! $this->is_owner() || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		$tabs   = $this->tabs();
		$active = $this->active_tab( $tabs );
		if ( null !== $active ) {
			( $tabs[ $active ]['enqueue'] )();
		}
	}

	/**
	 * Prints the page: title, tab bar and the active tab's body.
	 *
	 * @return void
	 */
	public function render(): void {
		$tabs   = $this->tabs();
		$active = $this->active_tab( $tabs );

		echo '<div class="wrap goodforge-suite">';
		printf( '<h1>%s</h1>', esc_html( $this->title() ) );

		if ( count( $tabs ) > 1 ) {
			echo '<nav class="nav-tab-wrapper">';
			foreach ( $tabs as $slug => $tab ) {
				$current = $slug === $active;
				printf(
					'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
					esc_url( self::tab_url( $this->suite, $slug ) ),
					$current ? ' nav-tab-active' : '',
					$current ? ' aria-current="page"' : '',
					esc_html( $tab['label'] )
				);
			}
			echo '</nav>';
		}

		if ( null !== $active ) {
			( $tabs[ $active ]['render'] )();
		}

		echo '</div>';
	}

	/**
	 * Whether a filtered tab entry follows a contract this copy understands.
	 *
	 * @param mixed $tab Entry from the filter.
	 * @return bool
	 *
	 * @phpstan-assert-if-true array{contract: int, label: string, order: int, capability: string, render: callable(): void, enqueue: callable(): void} $tab
	 */
	private static function is_valid_tab( mixed $tab ): bool {
		return is_array( $tab )
			&& isset( $tab['contract'], $tab['label'], $tab['order'], $tab['capability'], $tab['render'], $tab['enqueue'] )
			&& is_int( $tab['contract'] ) && $tab['contract'] >= 1 && $tab['contract'] <= self::CONTRACT
			&& is_string( $tab['label'] ) && '' !== $tab['label']
			&& is_int( $tab['order'] )
			&& is_string( $tab['capability'] ) && '' !== $tab['capability']
			&& is_callable( $tab['render'] )
			&& is_callable( $tab['enqueue'] );
	}
}
