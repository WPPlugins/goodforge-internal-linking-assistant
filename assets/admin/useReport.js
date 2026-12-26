/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { useEffect, useState } from '@wordpress/element';

/**
 * Loads one page of a report route whenever its query changes. Used by the Orphan pages and Links tabs.
 *
 * @param {string}                        path  REST path of the report route.
 * @param {Object<string, string|number>} query Query arguments, for example `{ page: 2, per_page: 20 }`.
 * @return {{items: Array<Object>, total: number, index: string, error: string, isLoading: boolean}} Report state.
 */
export default function useReport( path, query ) {
	const [ state, setState ] = useState( {
		items: [],
		total: 0,
		index: '',
		error: '',
		isLoading: true,
	} );
	// Compared as a string: callers pass a new object on every render.
	const key = JSON.stringify( query );

	useEffect( () => {
		let current = true;
		setState( ( previous ) => ( { ...previous, isLoading: true } ) );

		apiFetch( { path: addQueryArgs( path, JSON.parse( key ) ) } )
			.then( ( response ) => {
				if ( current ) {
					setState( {
						items: response.items ?? [],
						total: response.total ?? 0,
						index: response.index ?? '',
						error: '',
						isLoading: false,
					} );
				}
			} )
			.catch( ( failure ) => {
				if ( current ) {
					setState( {
						items: [],
						total: 0,
						index: '',
						error: failure?.message ?? String( failure ),
						isLoading: false,
					} );
				}
			} );

		return () => {
			current = false;
		};
	}, [ path, key ] );

	return state;
}
