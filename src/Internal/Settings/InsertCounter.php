<?php
/**
 * Inserted suggestions count.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Settings;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * Counts the suggestions inserted with one click in the editor, site-wide, for the review request
 * (plan 9: ask after 20 inserted suggestions). Kept in one non-autoloaded option,
 * `goodforge_ila_inserted_links`, and only counted up to a cap: nothing else reads it.
 */
final class InsertCounter {

	/**
	 * Inserted suggestions before the review request may appear.
	 */
	public const REVIEW_THRESHOLD = 20;

	/**
	 * Highest stored count.
	 */
	private const CAP = 1000;

	/**
	 * Creates the counter.
	 *
	 * @param PluginContext $context Plugin context.
	 */
	public function __construct( private readonly PluginContext $context ) {
	}

	/**
	 * Option name.
	 *
	 * @return string
	 */
	public function option(): string {
		return $this->context->prefixed( 'inserted_links' );
	}

	/**
	 * Current count.
	 *
	 * @return int
	 */
	public function count(): int {
		$count = get_option( $this->option(), 0 );

		return is_numeric( $count ) ? max( 0, (int) $count ) : 0;
	}

	/**
	 * Counts one inserted suggestion.
	 *
	 * @return int The new count.
	 */
	public function add(): int {
		$count = min( self::CAP, $this->count() + 1 );
		update_option( $this->option(), $count, false );

		return $count;
	}

	/**
	 * Whether enough suggestions were inserted for the review request.
	 *
	 * @return bool
	 */
	public function reached(): bool {
		return $this->count() >= self::REVIEW_THRESHOLD;
	}
}
