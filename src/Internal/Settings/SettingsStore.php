<?php
/**
 * Plugin settings.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Settings;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Settings\OptionStore;

/**
 * General settings, stored in `goodforge_ila_settings` (ADR 0007). Read only on our screen and on
 * uninstall, so not autoloaded (plan 4.4).
 */
final class SettingsStore extends OptionStore {

	/**
	 * {@inheritDoc}
	 */
	protected function key(): string {
		return 'settings';
	}

	/**
	 * {@inheritDoc}
	 */
	public function schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'keep_data_on_uninstall' => [
					'description' => __( 'Keep the link index and settings when the plugin is deleted.', 'goodforge-internal-linking-assistant' ),
					'type'        => 'boolean',
					'default'     => false,
				],
			],
		];
	}
}
