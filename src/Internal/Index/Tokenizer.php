<?php
/**
 * Text to weighted terms.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Index;

/**
 * Turns a post into its top weighted terms: lightly stemmed words and two-word phrases, boosted in
 * the title and headings (gate G1 design). Stopwords and punctuation break phrases. English only.
 */
final class Tokenizer {

	/**
	 * Terms kept per post. Measured in gates G1 and G2; tune against the G2 fixture.
	 */
	public const MAX_TERMS = 120;

	private const TITLE_BOOST   = 5.0;
	private const HEADING_BOOST = 2.0;
	private const PHRASE_BOOST  = 1.5;

	/**
	 * A phrase seen once in the body is noise: phrases need this weight (two occurrences) unless
	 * they appear in the title or a heading.
	 */
	private const MIN_PHRASE_WEIGHT = 3.0;

	private const STOPWORDS = 'a about above after again against all also although am among an and any are as at be because been before being below between both but by can could did do does doing down during each either else even ever every few for from further had has have having he her here hers herself him himself his how however i if in into is it its itself just least less like made make many may me might more most much must my myself neither no nor not now of off often on once one only or other others our ours ourselves out over own per perhaps rather same she should since so some such than that the their theirs them themselves then there these they this those though through thus to too under until up upon us used using very via was we were what when where whether which while who whom whose why will with within without would yet you your yours yourself yourselves called known include includes including became become becomes first second third two three four five six seven eight nine ten new old well use uses another around several various usually typically generally commonly mainly especially';

	/**
	 * Stopword set, built on first use.
	 *
	 * @var array<string, true>|null
	 */
	private ?array $stopwords = null;

	/**
	 * The top weighted terms of a post. Title terms are always kept.
	 *
	 * @param string $title   Post title.
	 * @param string $content Post content (block markup).
	 * @return array<string, array{weight: float, in_title: bool}> Term => weight and title flag, strongest first.
	 */
	public function terms( string $title, string $content ): array {
		$terms = [];
		$this->add( $terms, $this->tokens( $title ), self::TITLE_BOOST, true );
		if ( preg_match_all( '/<h[1-6][^>]*>(.*?)<\/h[1-6]>/is', $content, $matches ) ) {
			$this->add( $terms, $this->tokens( implode( ' . ', $matches[1] ) ), self::HEADING_BOOST, false );
		}
		$this->add( $terms, $this->tokens( $this->plain( $content ) ), 1.0, false );

		$terms = array_filter(
			$terms,
			static fn ( array $term, string $key ): bool => $term['in_title'] || ! str_contains( $key, ' ' ) || $term['weight'] >= self::MIN_PHRASE_WEIGHT,
			ARRAY_FILTER_USE_BOTH
		);

		uasort(
			$terms,
			static fn ( array $a, array $b ): int => [ $b['in_title'], $b['weight'] ] <=> [ $a['in_title'], $a['weight'] ]
		);

		return array_slice( $terms, 0, self::MAX_TERMS, true );
	}

	/**
	 * Plain text of block markup, with block and paragraph ends as sentence breaks.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function plain( string $content ): string {
		$text = (string) preg_replace( '/<!--.*?-->/s', ' ', $content );
		$text = (string) preg_replace( '/<\/(p|h[1-6]|li|div|blockquote|td|th|figcaption)>/i', ' . ', $text );

		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Tokens of a text: lowercase and stemmed. Stopwords, short words, numbers and punctuation
	 * become null, which breaks phrases.
	 *
	 * @param string $text Plain text.
	 * @return list<string|null>
	 */
	public function tokens( string $text ): array {
		$pieces = preg_split( '/([^\p{L}\p{N}\']+)/u', mb_strtolower( $text ), -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $pieces ) {
			return [];
		}

		$tokens = [];
		foreach ( $pieces as $index => $piece ) {
			if ( 1 === $index % 2 ) {
				if ( 1 === preg_match( '/[.,;:!?()"\[\]]/', $piece ) ) {
					$tokens[] = null;
				}
				continue;
			}

			if ( '' === trim( $piece, "'" ) ) {
				continue;
			}

			$tokens[] = $this->token( $piece );
		}

		return $tokens;
	}

	/**
	 * Token of one word: lowercase and stemmed, or null for a stopword, a short word or a number.
	 *
	 * @param string $word Word as written (letters, digits and apostrophes).
	 * @return string|null
	 */
	public function token( string $word ): ?string {
		$this->stopwords ??= array_fill_keys( explode( ' ', self::STOPWORDS ), true );

		$word = trim( mb_strtolower( $word ), "'" );
		if ( '' === $word || isset( $this->stopwords[ $word ] ) || mb_strlen( $word ) < 3 || ctype_digit( $word ) ) {
			return null;
		}

		return $this->stem( $word );
	}

	/**
	 * Light English suffix stripping: plurals and possessives only.
	 *
	 * @param string $word Lowercase word.
	 * @return string
	 */
	public function stem( string $word ): string {
		if ( str_ends_with( $word, "'s" ) ) {
			$word = substr( $word, 0, -2 );
		}

		$length = strlen( $word );
		if ( $length > 4 && str_ends_with( $word, 'ies' ) ) {
			return substr( $word, 0, -3 ) . 'y';
		}
		if ( $length > 4 && 1 === preg_match( '/(sses|shes|ches|xes)$/', $word ) ) {
			return substr( $word, 0, -2 );
		}
		if ( $length > 3 && str_ends_with( $word, 's' ) && 1 !== preg_match( '/(ss|us|is|ous)$/', $word ) ) {
			return substr( $word, 0, -1 );
		}

		return $word;
	}

	/**
	 * Hash of a term as stored in the index.
	 *
	 * @param string $term Term.
	 * @return int Unsigned 32-bit.
	 */
	public function hash( string $term ): int {
		return crc32( $term );
	}

	/**
	 * Adds the words and phrases of a token list.
	 *
	 * @param array<string, array{weight: float, in_title: bool}> $terms    Accumulator.
	 * @param list<string|null>                                   $tokens   Tokens.
	 * @param float                                               $boost    Weight per occurrence.
	 * @param bool                                                $in_title Whether these are title tokens.
	 * @return void
	 */
	private function add( array &$terms, array $tokens, float $boost, bool $in_title ): void {
		$previous = null;
		foreach ( $tokens as $token ) {
			if ( null === $token ) {
				$previous = null;
				continue;
			}

			$this->bump( $terms, $token, $boost, $in_title );
			if ( null !== $previous ) {
				$this->bump( $terms, $previous . ' ' . $token, $boost * self::PHRASE_BOOST, $in_title );
			}
			$previous = $token;
		}
	}

	/**
	 * Adds weight to one term.
	 *
	 * @param array<string, array{weight: float, in_title: bool}> $terms    Accumulator.
	 * @param string                                              $term     Term.
	 * @param float                                               $weight   Weight to add.
	 * @param bool                                                $in_title Whether this occurrence is in the title.
	 * @return void
	 */
	private function bump( array &$terms, string $term, float $weight, bool $in_title ): void {
		$terms[ $term ] = [
			'weight'   => ( $terms[ $term ]['weight'] ?? 0.0 ) + $weight,
			'in_title' => ( $terms[ $term ]['in_title'] ?? false ) || $in_title,
		];
	}
}
