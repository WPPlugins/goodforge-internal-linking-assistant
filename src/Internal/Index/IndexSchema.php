<?php
/**
 * Index tables.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Database\Schema;

/**
 * The local link index: two custom tables (plan 4.4, designed and measured in gate G1).
 *
 * - `terms`: each post's top weighted terms as CRC32 hashes. The primary key `(term_hash, post_id)`
 *   serves the suggestion query (all posts sharing a term); `post_id` serves reindexing a post.
 * - `links`: every internal link, source to target, with its anchor text, for the orphan report,
 *   the link audit list and the link counts. `target_key` is the link's address (`slug:<name>` or
 *   `id:<n>`); a link whose target doesn't exist yet is kept with `target_id` 0 and resolved when a
 *   post with that slug or ID is published (added in 0.2.0).
 *
 * No queue table: Action Scheduler and one non-autoloaded state option are enough (gate G1).
 */
final class IndexSchema extends Schema {

	public const TERMS = 'terms';
	public const LINKS = 'links';

	/**
	 * {@inheritDoc}
	 */
	protected function definitions(): array {
		return [
			self::TERMS => implode(
				",\n",
				[
					'term_hash int unsigned NOT NULL',
					'post_id bigint unsigned NOT NULL',
					'weight smallint unsigned NOT NULL',
					'in_title tinyint unsigned NOT NULL DEFAULT 0',
					'PRIMARY KEY  (term_hash,post_id)',
					'KEY post_id (post_id)',
				]
			),
			self::LINKS => implode(
				",\n",
				[
					'id bigint unsigned NOT NULL AUTO_INCREMENT',
					'source_id bigint unsigned NOT NULL',
					'target_id bigint unsigned NOT NULL',
					"anchor varchar(190) NOT NULL DEFAULT ''",
					"target_key varchar(200) NOT NULL DEFAULT ''",
					'PRIMARY KEY  (id)',
					'KEY source_id (source_id)',
					'KEY target_id (target_id)',
					'KEY target_key (target_key(64))',
				]
			),
		];
	}
}
