<?php
/**
 * Keeps the index current as posts change.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Container\Hookable;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Support\Logger;
use Throwable;
use WP_Post;

/**
 * Reindexes a post when it's saved (F1d): published posts of an indexed type are indexed, any other
 * status (draft, pending, private, scheduled, trash) removes the post from the index, and deleting a
 * post removes it too. Revisions and autosaves are ignored.
 *
 * Publishing a post also resolves links that other posts wrote to its address before it existed;
 * deleting one makes links to it unresolved again (F3). Index errors are logged and never interrupt
 * saving. Known limit, recorded in the implementation plan: when a post's slug changes, links to the
 * old address keep pointing at it (bundle feature P4 updates them).
 */
final class PostWatcher implements Hookable {

	/**
	 * Creates the watcher.
	 *
	 * @param PostIndexer $indexer    Index writer.
	 * @param PostTypes   $post_types Indexed post types.
	 * @param Logger      $logger     Logger.
	 */
	public function __construct(
		private readonly PostIndexer $indexer,
		private readonly PostTypes $post_types,
		private readonly Logger $logger,
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register_hooks(): void {
		add_action( 'save_post', [ $this, 'on_save' ], 20, 2 );
		add_action( 'before_delete_post', [ $this, 'on_delete' ], 10, 2 );
	}

	/**
	 * `save_post`: indexes a published post, removes any other, and any post that
	 * `goodforge_ila_indexable` leaves out.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public function on_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$this->reindex( $post );
	}

	/**
	 * Brings one post's index rows up to date: indexes it when it's a published, indexable post of
	 * an indexed type, removes it when it's of an indexed type but not (any longer) indexable.
	 * Failures are logged, never thrown (Api::reindex()).
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public function reindex( WP_Post $post ): void {
		$post_id = (int) $post->ID;
		$types   = $this->post_types->all();
		if ( ! in_array( $post->post_type, $types, true ) ) {
			return;
		}

		try {
			if ( 'publish' === $post->post_status && $this->post_types->indexable( $post_id, $post->post_type ) ) {
				$this->indexer->index(
					[
						(object) [
							'ID'           => $post_id,
							'post_title'   => $post->post_title,
							'post_content' => $post->post_content,
						],
					],
					$types
				);
				$this->indexer->resolve_pending( $post_id, $post->post_name );
			} else {
				$this->indexer->remove( [ $post_id ] );
			}
		} catch ( Throwable $error ) {
			$this->log( $post_id, $error );
		}
	}

	/**
	 * `before_delete_post`: removes the post from the index.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post (passed since WordPress 5.5).
	 * @return void
	 */
	public function on_delete( int $post_id, ?WP_Post $post = null ): void {
		if ( null !== $post && ! in_array( $post->post_type, $this->post_types->all(), true ) ) {
			return;
		}

		try {
			$this->indexer->remove( [ $post_id ] );
			$this->indexer->unresolve( $post_id );
		} catch ( Throwable $error ) {
			$this->log( $post_id, $error );
		}
	}

	/**
	 * Logs an index failure.
	 *
	 * @param int       $post_id Post ID.
	 * @param Throwable $error   Failure.
	 * @return void
	 */
	private function log( int $post_id, Throwable $error ): void {
		$this->logger->error(
			sprintf( 'Could not update the index for post %d: %s', $post_id, $error->getMessage() ),
			[ 'exception' => $error ]
		);
	}
}
