<?php
/**
 * WordPress version requirement.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Requirements;

/**
 * Requires a minimum WordPress version.
 */
final class WordPressRequirement implements Requirement {

	/**
	 * Creates the requirement.
	 *
	 * @param string $minimum Minimum WordPress version, for example `7.0`.
	 */
	public function __construct( private readonly string $minimum ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_met(): bool {
		return version_compare( $this->current(), $this->minimum, '>=' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function message(): string {
		return sprintf(
			/* translators: 1: Required WordPress version, 2: Installed WordPress version. */
			__( 'WordPress %1$s or later is required. This site runs WordPress %2$s.', 'goodforge-internal-linking-assistant' ),
			$this->minimum,
			$this->current()
		);
	}

	/**
	 * Returns the running WordPress version.
	 *
	 * @return string
	 */
	private function current(): string {
		return (string) get_bloginfo( 'version' );
	}
}
