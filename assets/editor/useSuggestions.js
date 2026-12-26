/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useCallback, useEffect, useState } from '@wordpress/element';

/**
 * Suggestions for the post being edited, from its current (possibly unsaved) title and content.
 * Loads once when the sidebar opens and again on refresh(), never on every keystroke.
 *
 * @param {string} path REST path of the suggestions route.
 * @return {{suggestions: Array<Object>, error: Object|null, isLoading: boolean, refresh: () => Promise<void>, dismiss: (id: number) => void}} State.
 */
export default function useSuggestions( path ) {
	const [ suggestions, setSuggestions ] = useState( [] );
	const [ error, setError ] = useState( null );
	const [ isLoading, setIsLoading ] = useState( false );

	const { postId, getTitle, getContent } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postId: editor.getCurrentPostId(),
			getTitle: () => editor.getEditedPostAttribute( 'title' ) ?? '',
			getContent: () => editor.getEditedPostContent(),
		};
	}, [] );

	const refresh = useCallback( async () => {
		if ( ! postId ) {
			return;
		}
		setIsLoading( true );
		try {
			const response = await apiFetch( {
				path,
				method: 'POST',
				data: {
					post_id: postId,
					title: getTitle(),
					content: getContent(),
				},
			} );
			setSuggestions( response.suggestions ?? [] );
			setError( null );
		} catch ( failure ) {
			setSuggestions( [] );
			setError( {
				code: failure?.code ?? '',
				message: failure?.message ?? String( failure ),
			} );
		} finally {
			setIsLoading( false );
		}
	}, [ path, postId, getTitle, getContent ] );

	useEffect( () => {
		refresh();
		// Load once when the sidebar opens; later loads come from the Refresh button.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ postId ] );

	// Removes one suggestion locally, for example once it's linked. A full refresh right after an
	// edit could still read the content from before it.
	const dismiss = useCallback(
		( id ) =>
			setSuggestions( ( list ) =>
				list.filter( ( suggestion ) => suggestion.id !== id )
			),
		[]
	);

	return { suggestions, error, isLoading, refresh, dismiss };
}
