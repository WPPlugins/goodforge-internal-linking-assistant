/**
 * WordPress dependencies
 */
import { applyFormat, create, toHTMLString } from '@wordpress/rich-text';

/**
 * Blocks whose `content` attribute is rich text the plugin may link inside (plan 4.4). Everything
 * else, including headings and blocks that keep their text in comment attributes, is never touched.
 */
export const SUPPORTED_BLOCKS = [ 'core/paragraph', 'core/list-item' ];

const WORD_CHARACTER = /[\p{L}\p{N}]/u;

/**
 * HTML of a block's `content` attribute: a string in older WordPress, a RichTextData object since 6.5.
 *
 * @param {string|Object|undefined} content Attribute value.
 * @return {string|null} HTML, or null when the attribute isn't rich text.
 */
function contentHtml( content ) {
	if ( typeof content === 'string' ) {
		return content;
	}
	if ( content && typeof content.toHTMLString === 'function' ) {
		return content.toHTMLString();
	}
	return null;
}

/**
 * Whether the character at an index is outside the text or not a letter or digit.
 *
 * @param {string} text  Text.
 * @param {number} index Index.
 * @return {boolean} Whether a word ends here.
 */
function isBoundary( text, index ) {
	return (
		index < 0 ||
		index >= text.length ||
		! WORD_CHARACTER.test( text[ index ] )
	);
}

/**
 * Whether any character of a range already carries a link.
 *
 * @param {Object} value Rich text value.
 * @param {number} start Start index.
 * @param {number} end   End index (exclusive).
 * @return {boolean} Whether the range is (partly) linked.
 */
function isLinked( value, start, end ) {
	for ( let index = start; index < end; index++ ) {
		if (
			( value.formats[ index ] ?? [] ).some(
				( format ) => format.type === 'core/link'
			)
		) {
			return true;
		}
	}
	return false;
}

/**
 * First whole-word, unlinked occurrence of the anchor in a rich text value.
 *
 * @param {Object} value  Rich text value.
 * @param {string} anchor Anchor text, as written in the post.
 * @return {number} Start index, or -1.
 */
function findInValue( value, anchor ) {
	let from = 0;
	for (;;) {
		const start = value.text.indexOf( anchor, from );
		if ( start === -1 ) {
			return -1;
		}
		const end = start + anchor.length;
		if (
			isBoundary( value.text, start - 1 ) &&
			isBoundary( value.text, end ) &&
			! isLinked( value, start, end )
		) {
			return start;
		}
		from = start + 1;
	}
}

/**
 * First place in the post, in document order, where the anchor can be linked: a whole-word,
 * unlinked occurrence inside a supported block, including blocks nested in quotes, groups or columns.
 *
 * @param {Array<Object>} blocks Blocks from the block editor store.
 * @param {string}        anchor Anchor text.
 * @return {{clientId: string, value: Object, start: number, end: number}|null} Occurrence, or null.
 */
export function findOccurrence( blocks, anchor ) {
	if ( ! anchor ) {
		return null;
	}

	for ( const block of blocks ) {
		if ( SUPPORTED_BLOCKS.includes( block.name ) ) {
			const html = contentHtml( block.attributes?.content );
			if ( html !== null ) {
				const value = create( { html } );
				const start = findInValue( value, anchor );
				if ( start !== -1 ) {
					return {
						clientId: block.clientId,
						value,
						start,
						end: start + anchor.length,
					};
				}
			}
		}

		if ( block.innerBlocks?.length ) {
			const nested = findOccurrence( block.innerBlocks, anchor );
			if ( nested ) {
				return nested;
			}
		}
	}

	return null;
}

/**
 * The block's new content with the occurrence wrapped in a link, through the editor's own link
 * format: the same result as selecting the words and adding a link by hand.
 *
 * @param {{value: Object, start: number, end: number}} occurrence From findOccurrence().
 * @param {string}                                      url        Link target.
 * @return {string} HTML for the block's `content` attribute.
 */
export function linkedContent( occurrence, url ) {
	const value = applyFormat(
		occurrence.value,
		{ type: 'core/link', attributes: { url } },
		occurrence.start,
		occurrence.end
	);

	return toHTMLString( { value } );
}
