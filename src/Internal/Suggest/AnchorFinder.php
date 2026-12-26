<?php
/**
 * Anchor text in the post's own words.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

namespace GoodForge\InternalLinking\Internal\Suggest;

use GoodForge\InternalLinking\Internal\Index\Tokenizer;

/**
 * Finds where a phrase occurs in a text and returns it as written there: "Christmas cakes", not the
 * stemmed "christma cake" the index stores (gate G2 finding). Words match by their tokens, so
 * plurals and possessives match; stopwords and punctuation end a phrase, as in the index.
 */
final class AnchorFinder {

	/**
	 * Creates the finder.
	 *
	 * @param Tokenizer $tokenizer Tokenizer.
	 */
	public function __construct( private readonly Tokenizer $tokenizer ) {
	}

	/**
	 * Words of the last text, cached: one request looks up many phrases in the same text.
	 *
	 * @var array{text: string, words: list<array{token: string|null, start: int, end: int, break: bool}>}|null
	 */
	private ?array $cache = null;

	/**
	 * The first phrase of the list found in the text, as written in the text.
	 *
	 * @param string       $text    Plain text.
	 * @param list<string> $phrases Phrases as token sequences separated by spaces, best first.
	 * @return string|null Original words, or null when none occurs.
	 */
	public function find( string $text, array $phrases ): ?string {
		if ( null === $this->cache || $this->cache['text'] !== $text ) {
			$this->cache = [
				'text'  => $text,
				'words' => $this->words( $text ),
			];
		}

		$words = $this->cache['words'];
		if ( [] === $words ) {
			return null;
		}

		foreach ( $phrases as $phrase ) {
			$wanted = array_values( array_filter( explode( ' ', $phrase ), static fn ( string $token ): bool => '' !== $token ) );
			$span   = $this->locate( $words, $wanted );
			if ( null !== $span ) {
				return substr( $text, $span[0], $span[1] - $span[0] );
			}
		}

		return null;
	}

	/**
	 * Words of a text with their token, byte offsets and whether a phrase break precedes them.
	 *
	 * @param string $text Plain text.
	 * @return list<array{token: string|null, start: int, end: int, break: bool}>
	 */
	private function words( string $text ): array {
		if ( ! preg_match_all( "/[\\p{L}\\p{N}']+/u", $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			return [];
		}

		$words = [];
		$end   = 0;
		foreach ( $matches[0] as [ $word, $start ] ) {
			$gap     = substr( $text, $end, $start - $end );
			$end     = $start + strlen( $word );
			$words[] = [
				'token' => $this->tokenizer->token( $word ),
				'start' => $start,
				'end'   => $end,
				'break' => 1 === preg_match( '/[.,;:!?()"\[\]]/', $gap ),
			];
		}

		return $words;
	}

	/**
	 * Byte span of the first run of words whose tokens equal the wanted ones, with no break inside.
	 *
	 * @param list<array{token: string|null, start: int, end: int, break: bool}> $words  Words.
	 * @param list<string>                                                       $wanted Tokens.
	 * @return array{0: int, 1: int}|null
	 */
	private function locate( array $words, array $wanted ): ?array {
		$length = count( $wanted );
		if ( 0 === $length ) {
			return null;
		}

		$count = count( $words );
		for ( $i = 0; $i + $length <= $count; $i++ ) {
			$match = true;
			for ( $j = 0; $j < $length; $j++ ) {
				$word = $words[ $i + $j ];
				if ( $word['token'] !== $wanted[ $j ] || ( $j > 0 && $word['break'] ) ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				return [ $words[ $i ]['start'], $words[ $i + $length - 1 ]['end'] ];
			}
		}

		return null;
	}
}
