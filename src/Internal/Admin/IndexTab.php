<?php
/**
 * The plugin's tab on Tools > Link Health.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Admin;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\AssetLoader;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\Notices;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Admin\SuiteTab;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;

/**
 * "Internal links" on the shared Link Health page (ADR 0023). Its React app holds the plugin's
 * screens; for now it shows the index status.
 */
final class IndexTab extends SuiteTab {

	public const SLUG = 'internal-links';

	/**
	 * Creates the tab.
	 *
	 * @param PluginContext $context Plugin context.
	 * @param AssetLoader   $assets  Asset loader.
	 * @param Notices       $notices Notices service.
	 * @param IndexSchema   $schema     Index tables.
	 * @param PostTypes     $post_types Indexed post types.
	 */
	public function __construct(
		PluginContext $context,
		AssetLoader $assets,
		Notices $notices,
		private readonly IndexSchema $schema,
		private readonly PostTypes $post_types,
	) {
		parent::__construct( $context, $assets, $notices, AdminServiceProvider::SUITE );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function slug(): string {
		return self::SLUG;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function label(): string {
		return __( 'Internal links', 'goodforge-internal-linking-assistant' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function config(): array {
		$posts = wp_count_posts( 'post' );
		$pages = wp_count_posts( 'page' );

		return [
			'tablesReady'    => $this->schema->exists(),
			'publishedCount' => (int) ( $posts->publish ?? 0 ) + (int) ( $pages->publish ?? 0 ),
			'indexPath'      => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'index' ),
			'orphansPath'    => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'orphans' ),
			'linksPath'      => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'links' ),
			'settingsPath'   => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'settings' ),
			'healthPath'     => '/' . PluginContext::REST_NAMESPACE . '/' . $this->context->rest_base( 'health' ),
			'postTypes'      => $this->post_type_options(),
			'categories'     => $this->category_options(),
		];
	}

	/**
	 * Indexed post types for the report filter.
	 *
	 * @return list<array{value: string, label: string}>
	 */
	private function post_type_options(): array {
		$options = [];
		foreach ( $this->post_types->all() as $name ) {
			$type      = get_post_type_object( $name );
			$options[] = [
				'value' => $name,
				'label' => null === $type ? $name : (string) $type->labels->name,
			];
		}

		return $options;
	}

	/**
	 * Categories that have posts, for the report filter.
	 *
	 * @return list<array{value: int, label: string}>
	 */
	private function category_options(): array {
		$terms = get_terms(
			[
				'taxonomy'   => 'category',
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
				'number'     => 200,
			]
		);
		if ( ! is_array( $terms ) ) {
			return [];
		}

		$options = [];
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$options[] = [
					'value' => $term->term_id,
					'label' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				];
			}
		}

		return $options;
	}
}
