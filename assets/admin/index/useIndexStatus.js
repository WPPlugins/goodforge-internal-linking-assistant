/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';

/**
 * Milliseconds between status polls while a build runs. Each poll also keeps a stalled build
 * moving on the server (gate G1).
 */
const POLL_INTERVAL = 2000;

/**
 * Loads the index build status, polls it while a build runs, and sends build actions.
 *
 * @param {string} path REST path of the index route, for example `/goodforge/v1/ila/index`.
 * @return {{status: Object|null, error: string, isBusy: boolean, run: (action: string) => Promise<void>}} Status and actions.
 */
export default function useIndexStatus( path ) {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ isBusy, setIsBusy ] = useState( false );
	const timer = useRef( null );

	const load = useCallback( async () => {
		try {
			setStatus( await apiFetch( { path } ) );
			setError( '' );
		} catch ( failure ) {
			setError( failure?.message ?? String( failure ) );
		}
	}, [ path ] );

	const run = useCallback(
		async ( action ) => {
			setIsBusy( true );
			try {
				setStatus(
					await apiFetch( { path, method: 'POST', data: { action } } )
				);
				setError( '' );
			} catch ( failure ) {
				setError( failure?.message ?? String( failure ) );
			} finally {
				setIsBusy( false );
			}
		},
		[ path ]
	);

	useEffect( () => {
		load();
	}, [ load ] );

	useEffect( () => {
		if ( status?.status !== 'running' ) {
			return undefined;
		}
		timer.current = setTimeout( load, POLL_INTERVAL );
		return () => clearTimeout( timer.current );
	}, [ status, load ] );

	return { status, error, isBusy, run };
}
