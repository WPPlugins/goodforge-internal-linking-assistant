<?php
/**
 * Site Health info section.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Admin;

use GoodForge\InternalLinking\Internal\Index\IndexHealth;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * The index health facts and problems in Tools > Site Health > Info (F1e), so "Copy site info to
 * clipboard" carries them into a support request. Built in the plugin for now; it moves to the
 * foundation when the Redirects plugin needs the same (owner decision 2026-12-12).
 */
final class SiteHealthInfo implements Hookable {

	/**
	 * Creates the section.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param IndexHealth   $health  Index health.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly IndexHealth $health,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_filter( 'debug_information', [ $this, 'add_section' ] );
	}

	/**
	 * Adds the plugin's section.
	 *
	 * @param mixed $info Sections so far.
	 * @return mixed
	 */
	public function add_section( mixed $info ): mixed {
		if ( ! is_array( $info ) ) {
			return $info;
		}

		$report = $this->health->report();
		$fields = [];
		foreach ( $report['facts'] as $index => $fact ) {
			$fields[ 'fact_' . $index ] = [
				'label' => $fact['label'],
				'value' => $fact['value'],
			];
		}

		$fields['problems'] = [
			'label' => __( 'Problems', 'goodforge-internal-linking-assistant' ),
			'value' => [] === $report['problems']
				? __( 'None', 'goodforge-internal-linking-assistant' )
				: implode( ' | ', array_column( $report['problems'], 'message' ) ),
		];

		$info[ $this->context->slug ] = [
			'label'  => $this->context->name,
			'fields' => $fields,
		];

		return $info;
	}
}
