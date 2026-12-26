/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { store as blockEditorStore } from '@wordpress/block-editor';
import {
	Button,
	ExternalLink,
	Flex,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Internal dependencies
 */
import { findOccurrence, linkedContent } from './insertLink';
import useSuggestions from './useSuggestions';

/**
 * "Copy link" for one suggestion, the fallback when its anchor isn't in an editable paragraph.
 *
 * @param {Object} props     Props.
 * @param {string} props.url Target URL.
 * @return {import('react').ReactElement} Button.
 */
function CopyLink( { url } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( url, () => {
		setCopied( true );
		setTimeout( () => setCopied( false ), 2000 );
	} );

	return (
		<Button ref={ ref } variant="secondary" size="small">
			{ copied
				? __( 'Copied', 'goodforge-internal-linking-assistant' )
				: __( 'Copy link', 'goodforge-internal-linking-assistant' ) }
		</Button>
	);
}

/**
 * The suggestions list inside the sidebar.
 *
 * @param {Object} props                 Props.
 * @param {string} props.suggestionsPath REST path of the suggestions route.
 * @param {string} props.insertedPath    REST path that counts inserted suggestions (for the review request).
 * @param {string} props.indexUrl        Link Health tab URL, empty when the user can't build the index.
 * @return {import('react').ReactElement} Panel.
 */
export default function SuggestionsPanel( {
	suggestionsPath,
	insertedPath,
	indexUrl,
} ) {
	const { suggestions, error, isLoading, refresh, dismiss } =
		useSuggestions( suggestionsPath );
	const [ notFound, setNotFound ] = useState( [] );
	const getBlocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks,
		[]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const { createSuccessNotice } = useDispatch( noticesStore );

	/**
	 * Links the first unlinked occurrence of the suggestion's anchor (F2c). The change goes through
	 * the block editor like any edit, so Undo reverts it.
	 *
	 * @param {Object} suggestion Suggestion from the route.
	 */
	const insert = ( suggestion ) => {
		const occurrence = findOccurrence( getBlocks(), suggestion.anchor );
		if ( ! occurrence ) {
			setNotFound( ( ids ) => [ ...ids, suggestion.id ] );
			return;
		}

		updateBlockAttributes( occurrence.clientId, {
			content: linkedContent( occurrence, suggestion.url ),
		} );
		dismiss( suggestion.id );
		if ( insertedPath ) {
			// Only counts toward the review request: a failure changes nothing for the user.
			apiFetch( { path: insertedPath, method: 'POST' } ).catch(
				() => {}
			);
		}
		createSuccessNotice(
			sprintf(
				/* translators: 1: linked words, 2: title of the linked post. */
				__(
					'Linked “%1$s” to %2$s.',
					'goodforge-internal-linking-assistant'
				),
				suggestion.anchor,
				suggestion.title
			),
			{ type: 'snackbar' }
		);
	};

	let body;
	if ( isLoading ) {
		body = <Spinner />;
	} else if ( error?.code === 'goodforge_ila_index_not_built' ) {
		body = (
			<Notice status="info" isDismissible={ false }>
				{ __(
					'Suggestions need the link index. Build it once under Tools > Link Health.',
					'goodforge-internal-linking-assistant'
				) }
				{ indexUrl && (
					<>
						{ ' ' }
						<ExternalLink href={ indexUrl }>
							{ __(
								'Open Link Health',
								'goodforge-internal-linking-assistant'
							) }
						</ExternalLink>
					</>
				) }
			</Notice>
		);
	} else if ( error ) {
		body = (
			<Notice status="error" isDismissible={ false }>
				{ error.message }
			</Notice>
		);
	} else if ( suggestions.length === 0 ) {
		body = (
			<p>
				{ __(
					'No suggestions yet. Write a few paragraphs, then refresh.',
					'goodforge-internal-linking-assistant'
				) }
			</p>
		);
	} else {
		body = (
			<ol className="goodforge-ila-suggestions">
				{ suggestions.map( ( suggestion ) => (
					<li
						key={ suggestion.id }
						className="goodforge-ila-suggestions__item"
					>
						<ExternalLink href={ suggestion.url }>
							{ suggestion.title }
						</ExternalLink>
						{ suggestion.anchor && (
							<p className="goodforge-ila-suggestions__anchor">
								{ sprintf(
									/* translators: %s: words in the post to turn into the link. */
									__(
										'Link from: “%s”',
										'goodforge-internal-linking-assistant'
									),
									suggestion.anchor
								) }
							</p>
						) }
						{ suggestion.matched.length > 0 && (
							<p className="goodforge-ila-suggestions__matched">
								{ sprintf(
									/* translators: %s: comma-separated phrases both posts share. */
									__(
										'Shared: %s',
										'goodforge-internal-linking-assistant'
									),
									suggestion.matched.join( ', ' )
								) }
							</p>
						) }
						{ notFound.includes( suggestion.id ) && (
							<p className="goodforge-ila-suggestions__not-found">
								{ __(
									'These words aren’t in a paragraph or list item that can be linked. Select other words and add the link, or copy it.',
									'goodforge-internal-linking-assistant'
								) }
							</p>
						) }
						<Flex justify="flex-start" gap={ 2 }>
							{ suggestion.anchor &&
								! notFound.includes( suggestion.id ) && (
									<Button
										variant="primary"
										size="small"
										onClick={ () => insert( suggestion ) }
									>
										{ __(
											'Insert link',
											'goodforge-internal-linking-assistant'
										) }
									</Button>
								) }
							<CopyLink url={ suggestion.url } />
						</Flex>
					</li>
				) ) }
			</ol>
		);
	}

	return (
		<>
			<Button
				variant="secondary"
				onClick={ refresh }
				disabled={ isLoading }
				className="goodforge-ila-suggestions__refresh"
			>
				{ __( 'Refresh', 'goodforge-internal-linking-assistant' ) }
			</Button>
			{ body }
		</>
	);
}
