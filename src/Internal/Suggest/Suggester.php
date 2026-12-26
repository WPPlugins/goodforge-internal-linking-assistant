<?php
/**
 * Outbound link suggestions.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Suggest;

use GoodForge\InternalLinking\Internal\Index\IndexSchema;
use GoodForge\InternalLinking\Internal\Index\IndexState;
use GoodForge\InternalLinking\Internal\Index\PostIndexer;
use GoodForge\InternalLinking\Internal\Index\PostTypes;
use GoodForge\InternalLinking\Internal\Index\Tokenizer;
use GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Plugin\PluginContext;
use RuntimeException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads our own index tables (plan 4.4). Table names come from IndexSchema; IN lists hold integers or prepared placeholders. Not cached: the text being edited changes between calls.

/**
 * Ranks link targets for the text being edited (F2a, F2b, F2d), as measured in gates G1 and G2:
 * the text's top terms are matched against the index, each shared term counts by its rarity
 * squared times both posts' weights (double for terms in the target's title), and terms found in
 * too many posts don't select candidates. MySQL FULLTEXT isn't used (plan 4.4).
 *
 * The same scoring, run from a saved post's terms, ranks the posts that should link to it
 * (sources(), free API 0.3.0, used by the Pro add-on's inbound suggestions, ADR 0029).
 */
final class Suggester {

	public const LIMIT = 10;

	private const MAX_DF_SHARE  = 0.15;
	private const MIN_DF_CUTOFF = 3;
	private const TITLE_BOOST   = 2.0;
	private const SHOWN_PHRASES = 5;

	/**
	 * Most ranked candidates sources() reads to find enough with a linkable anchor, per result.
	 */
	private const SOURCE_CANDIDATES_PER_RESULT = 5;

	/**
	 * Blocks whose text the editor (and the Pro add-on) may link inside, as in the editor's
	 * insertLink.js: anchors for sources() are looked for only there.
	 */
	public const LINKABLE_BLOCKS = [ 'core/paragraph', 'core/list-item' ];

	/**
	 * Creates the suggester.
	 *
	 * @param PluginContext $context    Plugin context.
	 * @param IndexSchema   $schema     Index tables.
	 * @param Tokenizer     $tokenizer  Tokenizer.
	 * @param PostIndexer   $indexer    Link resolution of the current text.
	 * @param PostTypes     $post_types Indexed post types.
	 * @param AnchorFinder  $anchors    Original wording.
	 */
	public function __construct(
		private readonly PluginContext $context,
		private readonly IndexSchema $schema,
		private readonly Tokenizer $tokenizer,
		private readonly PostIndexer $indexer,
		private readonly PostTypes $post_types,
		private readonly AnchorFinder $anchors,
	) {
	}

	/**
	 * Whether the index has been built at least partly, so suggestions mean something.
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		return IndexState::IDLE !== IndexState::load( $this->context )->status;
	}

	/**
	 * Top suggestions for a post's current title and content.
	 *
	 * @param int    $post_id Post being edited (excluded from the results).
	 * @param string $title   Current title.
	 * @param string $content Current content, saved or not.
	 * @param int    $limit   Number of suggestions.
	 * @return list<array{id: int, title: string, url: string, score: float, anchor: string, matched: list<string>}>
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function suggest( int $post_id, string $title, string $content, int $limit = self::LIMIT ): array {
		$by_hash = $this->terms_by_hash( $title, $content );
		$idf     = [] === $by_hash ? [] : $this->rarities( $by_hash, $post_id );
		if ( [] === $idf ) {
			return [];
		}

		[ $scores, $matched ] = $this->score( $idf, $by_hash, $post_id );

		foreach ( $this->indexer->linked_ids( $content, $this->post_types->all() ) as $linked ) {
			unset( $scores[ $linked ] );
		}
		arsort( $scores );

		$plain  = $this->tokenizer->plain( $content );
		$result = [];
		$ids    = array_map( 'intval', array_keys( $scores ) );
		_prime_post_caches( array_slice( $ids, 0, $limit * 2 ), false, false );

		foreach ( $ids as $target_id ) {
			if ( count( $result ) >= $limit ) {
				break;
			}

			$target = get_post( $target_id );
			// A stale index row (the target was unpublished without a save hook) is skipped; the next
			// rebuild or save drops it.
			if ( null === $target || 'publish' !== $target->post_status ) {
				continue;
			}

			arsort( $matched[ $target_id ] );
			$phrases = array_map(
				static fn ( int $hash ): string => $by_hash[ $hash ][0],
				array_keys( array_slice( $matched[ $target_id ], 0, self::SHOWN_PHRASES, true ) )
			);

			$result[] = [
				'id'      => $target_id,
				'title'   => html_entity_decode( get_the_title( $target ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				'url'     => (string) get_permalink( $target ),
				'score'   => round( $scores[ $target_id ], 2 ),
				'anchor'  => (string) $this->anchors->find( $plain, $this->anchor_phrases( $target->post_title, $phrases ) ),
				'matched' => array_map( fn ( string $phrase ): string => $this->anchors->find( $plain, [ $phrase ] ) ?? $phrase, $phrases ),
			];
		}

		return $result;
	}

	/**
	 * Published posts that should link to a post: the posts that share its rarest terms and don't
	 * link to it yet, best first, each with the words in its own text that name the target.
	 *
	 * The anchor is looked for only where a link can be added (LINKABLE_BLOCKS, outside existing
	 * links), with the editor's anchor rules, and only among phrases made of the target's title
	 * words, so a link added in bulk always names its target. Posts without such words are left out.
	 *
	 * @param int $target_id Post to link to. Must be a published post of an indexed type.
	 * @param int $limit     Number of sources.
	 * @return list<array{source_id: int, score: float, anchor: string, matched: list<string>}>
	 *
	 * @throws RuntimeException When a query fails.
	 */
	public function sources( int $target_id, int $limit = self::LIMIT ): array {
		$target = get_post( $target_id );
		if ( null === $target || 'publish' !== $target->post_status || ! in_array( $target->post_type, $this->post_types->all(), true ) || ! $this->post_types->indexable( $target_id, $target->post_type ) ) {
			return [];
		}

		$by_hash = $this->terms_by_hash( (string) $target->post_title, (string) $target->post_content );
		$idf     = [] === $by_hash ? [] : $this->rarities( $by_hash, $target_id );
		if ( [] === $idf ) {
			return [];
		}

		[ $scores, $matched ] = $this->score( $idf, $by_hash, $target_id );
		foreach ( $this->linking_sources( $target_id ) as $source_id ) {
			unset( $scores[ $source_id ] );
		}
		arsort( $scores );

		$ids = array_slice( array_map( 'intval', array_keys( $scores ) ), 0, $limit * self::SOURCE_CANDIDATES_PER_RESULT );
		_prime_post_caches( $ids, false, false );

		$result = [];
		foreach ( $ids as $source_id ) {
			if ( count( $result ) >= $limit ) {
				break;
			}

			$source = get_post( $source_id );
			if ( null === $source || 'publish' !== $source->post_status ) {
				continue;
			}

			arsort( $matched[ $source_id ] );
			$phrases = array_map(
				static fn ( int $hash ): string => $by_hash[ $hash ][0],
				array_keys( array_slice( $matched[ $source_id ], 0, self::SHOWN_PHRASES, true ) )
			);

			$text   = $this->linkable_text( (string) $source->post_content );
			$anchor = $this->anchors->find( $text, $this->anchor_phrases( (string) $target->post_title, $phrases, true ) );
			if ( null === $anchor ) {
				continue;
			}

			$result[] = [
				'source_id' => $source_id,
				'score'     => round( $scores[ $source_id ], 2 ),
				'anchor'    => $anchor,
				'matched'   => array_map( fn ( string $phrase ): string => $this->anchors->find( $text, [ $phrase ] ) ?? $phrase, $phrases ),
			];
		}

		return $result;
	}

	/**
	 * Plain text of the blocks a link can be added to, without the text of existing links: each
	 * block, and each existing link, ends a phrase.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	private function linkable_text( string $content ): string {
		$pieces = [];
		$walk   = static function ( array $blocks ) use ( &$walk, &$pieces ): void {
			foreach ( $blocks as $block ) {
				if ( in_array( $block['blockName'] ?? null, self::LINKABLE_BLOCKS, true ) ) {
					$pieces[] = (string) ( $block['innerHTML'] ?? '' );
				}
				if ( ! empty( $block['innerBlocks'] ) ) {
					$walk( $block['innerBlocks'] );
				}
			}
		};
		$walk( parse_blocks( $content ) );

		$html = (string) preg_replace( '/<a\b[^>]*>.*?<\/a>/is', ' . ', implode( ' . ', $pieces ) );

		return $this->tokenizer->plain( $html );
	}

	/**
	 * Posts that already link to a post (resolved links in the index).
	 *
	 * @param int $target_id Post.
	 * @return list<int>
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function linking_sources( int $target_id ): array {
		global $wpdb;

		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT source_id FROM %i WHERE target_id = %d', $this->schema->table( IndexSchema::LINKS ), $target_id ) );
		$this->check( 'linking sources' );

		return array_values( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * A text's top terms by hash.
	 *
	 * @param string $title   Title.
	 * @param string $content Content.
	 * @return array<int, array{string, float}> Hash => term and its weight in the text.
	 */
	private function terms_by_hash( string $title, string $content ): array {
		$by_hash = [];
		foreach ( $this->tokenizer->terms( $title, $content ) as $term => $info ) {
			$by_hash[ $this->tokenizer->hash( (string) $term ) ] = [ (string) $term, $info['weight'] ];
		}

		return $by_hash;
	}

	/**
	 * Rarity of the terms that may select candidates: terms in too many posts are dropped.
	 *
	 * @param array<int, array{string, float}> $by_hash Hash => term and its weight.
	 * @param int                              $post_id Post not counted (the one being edited or linked to).
	 * @return array<int, float> Hash => rarity.
	 *
	 * @throws RuntimeException When a query fails.
	 */
	private function rarities( array $by_hash, int $post_id ): array {
		$total  = max( 1, $this->indexed_posts() );
		$cutoff = max( self::MIN_DF_CUTOFF, $total * self::MAX_DF_SHARE );
		$idf    = [];
		foreach ( $this->document_frequencies( array_keys( $by_hash ), $post_id ) as $hash => $df ) {
			if ( $df <= $cutoff ) {
				$idf[ $hash ] = log( 1 + $total / $df );
			}
		}

		return $idf;
	}

	/**
	 * Candidate anchors, best first: the target's whole title, its two-word title phrases, matched
	 * phrases made of title words, then the other matched phrases (multi-word first in each group).
	 *
	 * @param string       $title      Target title.
	 * @param list<string> $matched    Matched phrases, best first.
	 * @param bool         $title_only Leave out matched phrases with words that aren't in the title.
	 * @return list<string>
	 */
	private function anchor_phrases( string $title, array $matched, bool $title_only = false ): array {
		$runs    = [];
		$current = [];
		foreach ( $this->tokenizer->tokens( $title ) as $token ) {
			if ( null === $token ) {
				$runs[]  = $current;
				$current = [];
				continue;
			}
			$current[] = $token;
		}
		$runs[] = $current;

		$phrases = [];
		foreach ( $runs as $run ) {
			if ( count( $run ) > 1 ) {
				$phrases[] = implode( ' ', $run );
			}
		}
		foreach ( $runs as $run ) {
			$count = count( $run );
			for ( $i = 0; $i + 1 < $count; $i++ ) {
				$phrases[] = $run[ $i ] . ' ' . $run[ $i + 1 ];
			}
		}

		// Then matched phrases made only of title words (they describe the target), then the rest;
		// multi-word phrases before single words within each group.
		$title_words = array_fill_keys( array_merge( ...$runs ), true );
		$in_title    = array_filter(
			$matched,
			static fn ( string $phrase ): bool => [] === array_diff_key( array_fill_keys( explode( ' ', $phrase ), true ), $title_words )
		);
		$other       = array_diff( $matched, $in_title );
		$multi_first = static fn ( array $group ): array => [
			...array_filter( $group, static fn ( string $phrase ): bool => str_contains( $phrase, ' ' ) ),
			...array_filter( $group, static fn ( string $phrase ): bool => ! str_contains( $phrase, ' ' ) ),
		];

		$other = $title_only ? [] : $multi_first( $other );

		return array_values( array_unique( [ ...$phrases, ...$multi_first( $in_title ), ...$other ] ) );
	}

	/**
	 * Scores every post that shares a selecting term.
	 *
	 * @param array<int, float>                $idf     Hash => rarity of the selecting terms.
	 * @param array<int, array{string, float}> $by_hash Hash => term and its weight in the text.
	 * @param int                              $post_id Post being edited.
	 * @return array{0: array<int, float>, 1: array<int, array<int, float>>} Scores by post, and each post's contribution per term.
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function score( array $idf, array $by_hash, int $post_id ): array {
		global $wpdb;

		$table = $this->schema->table( IndexSchema::TERMS );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT post_id, term_hash, weight, in_title FROM %i WHERE term_hash IN (' . implode( ',', array_map( 'intval', array_keys( $idf ) ) ) . ') AND post_id <> %d', $table, $post_id ),
			ARRAY_N
		);
		$this->check( 'candidates' );

		$scores  = [];
		$matched = [];
		foreach ( (array) $rows as [ $target, $hash, $weight, $in_title ] ) {
			$target = (int) $target;
			$hash   = (int) $hash;
			$value  = $idf[ $hash ] ** 2 * log( 1 + $by_hash[ $hash ][1] ) * log( 1 + (int) $weight / 10 ) * ( (int) $in_title ? self::TITLE_BOOST : 1.0 );

			$scores[ $target ]           = ( $scores[ $target ] ?? 0.0 ) + $value;
			$matched[ $target ][ $hash ] = $value;
		}

		return [ $scores, $matched ];
	}

	/**
	 * How many other posts contain each term.
	 *
	 * @param list<int> $hashes  Term hashes.
	 * @param int       $post_id Post being edited, not counted.
	 * @return array<int, int> Hash => document frequency, for terms that other posts have.
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function document_frequencies( array $hashes, int $post_id ): array {
		global $wpdb;

		$table = $this->schema->table( IndexSchema::TERMS );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT term_hash, COUNT(*) AS df FROM %i WHERE term_hash IN (' . implode( ',', array_map( 'intval', $hashes ) ) . ') AND post_id <> %d GROUP BY term_hash', $table, $post_id ),
			ARRAY_N
		);
		$this->check( 'document frequencies' );

		$frequencies = [];
		foreach ( (array) $rows as [ $hash, $df ] ) {
			$frequencies[ (int) $hash ] = (int) $df;
		}

		return $frequencies;
	}

	/**
	 * Number of indexed posts: from the build state once complete, otherwise counted.
	 *
	 * @return int
	 *
	 * @throws RuntimeException When the query fails.
	 */
	private function indexed_posts(): int {
		global $wpdb;

		$state = IndexState::load( $this->context );
		if ( IndexState::COMPLETE === $state->status ) {
			return $state->done;
		}

		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i', $this->schema->table( IndexSchema::TERMS ) ) );
		$this->check( 'indexed posts' );

		return $count;
	}

	/**
	 * Throws when the last query failed.
	 *
	 * @param string $what What the query did.
	 * @return void
	 *
	 * @throws RuntimeException When `$wpdb->last_error` is set.
	 */
	private function check( string $what ): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Reported as a REST error message, which escapes it.
			throw new RuntimeException( sprintf( 'Suggestion query failed (%s): %s', $what, $wpdb->last_error ) );
		}
	}
}
