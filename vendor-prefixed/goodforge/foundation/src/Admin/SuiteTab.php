<?php
/**
 * A plugin's tab on a shared suite page.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * Adds a plugin's tab to a suite page (ADR 0023) through the suite's tabs filter.
 *
 * The tab body is the plugin's own React app: a mount element with boot data, and assets from the
 * plugin's own build, exactly as on an `AdminPage`. Whichever plugin owns the page calls back into
 * this tab to print and enqueue it, so the tab works under any copy of the foundation.
 */
abstract class SuiteTab implements Hookable {

	/**
	 * Creates the tab.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param AssetLoader   $assets  Asset loader of this plugin.
	 * @param Notices       $notices Notices service of this plugin.
	 * @param string        $suite   Suite slug, for example `link-health`.
	 */
	public function __construct(
		protected readonly PluginContext $context,
		private readonly AssetLoader $assets,
		private readonly Notices $notices,
		protected readonly string $suite,
	) {
	}

	/**
	 * Tab slug, unique within the suite, for example `internal-links`.
	 *
	 * @return string Lowercase letters, digits and hyphens.
	 */
	abstract protected function slug(): string;

	/**
	 * Translated tab label.
	 *
	 * @return string
	 */
	abstract protected function label(): string;

	/**
	 * Position among the suite's tabs, lower first.
	 *
	 * @return int
	 */
	protected function order(): int {
		return 10;
	}

	/**
	 * Capability required to see the tab.
	 *
	 * @return string
	 */
	protected function capability(): string {
		return SuitePage::CAPABILITY;
	}

	/**
	 * Build entry to enqueue.
	 *
	 * @return string
	 */
	protected function entry(): string {
		return 'admin';
	}

	/**
	 * Boot data for the React app. Must be JSON-serializable and contain no secrets.
	 *
	 * @return array<string, mixed>
	 */
	protected function config(): array {
		return [];
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_filter( SuitePage::tabs_filter( $this->suite ), [ $this, 'add_tab' ] );
		$this->notices->add_screen( SuitePage::screen_id( $this->suite ) );
	}

	/**
	 * Filter callback: adds this tab in the contract format.
	 *
	 * @param mixed $tabs Tabs added so far.
	 * @return array<mixed>
	 */
	public function add_tab( mixed $tabs ): array {
		$tabs = is_array( $tabs ) ? $tabs : [];

		$tabs[ $this->slug() ] = [
			'contract'   => SuitePage::CONTRACT,
			'label'      => $this->label(),
			'order'      => $this->order(),
			'capability' => $this->capability(),
			'render'     => [ $this, 'render' ],
			'enqueue'    => [ $this, 'enqueue' ],
		];

		return $tabs;
	}

	/**
	 * Enqueues this tab's app.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$this->assets->enqueue( $this->entry() );
	}

	/**
	 * Prints the mount element.
	 *
	 * @return void
	 */
	public function render(): void {
		printf(
			'<div id="%1$s" class="goodforge-admin" data-config="%2$s"></div>',
			esc_attr( $this->mount_id() ),
			esc_attr( (string) wp_json_encode( $this->config() ) )
		);
	}

	/**
	 * Id of the mount element, for example `goodforge-ila-admin-root`.
	 *
	 * @return string
	 */
	public function mount_id(): string {
		return $this->context->handle( $this->entry() . '-root' );
	}

	/**
	 * URL of this tab.
	 *
	 * @return string
	 */
	public function url(): string {
		return SuitePage::tab_url( $this->suite, $this->slug() );
	}
}
