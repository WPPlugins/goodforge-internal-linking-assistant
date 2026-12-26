/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * "Health": what is wrong with the index and the facts a support request needs (F1e). The same
 * report is in Tools > Site Health > Info.
 *
 * @param {Object} props            Props.
 * @param {string} props.path       REST path of the health route.
 * @param {string} props.refreshKey Changes when the build changes state, to load the report again.
 * @return {import('react').ReactElement} Card.
 */
export default function HealthCard( { path, refreshKey } ) {
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		let current = true;

		apiFetch( { path } )
			.then( ( response ) => {
				if ( current ) {
					setReport( response );
					setError( '' );
				}
			} )
			.catch( ( failure ) => {
				if ( current ) {
					setError( failure?.message ?? String( failure ) );
				}
			} );

		return () => {
			current = false;
		};
	}, [ path, refreshKey ] );

	let body;
	if ( error ) {
		body = (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	} else if ( ! report ) {
		body = <Spinner />;
	} else {
		body = (
			<>
				{ report.problems.length === 0 ? (
					<p>
						{ __(
							'No problems found.',
							'goodforge-internal-linking-assistant'
						) }
					</p>
				) : (
					report.problems.map( ( problem ) => (
						<Notice
							key={ problem.code }
							status="warning"
							isDismissible={ false }
						>
							{ problem.message }
						</Notice>
					) )
				) }
				<table className="widefat striped goodforge-ila-health__facts">
					<tbody>
						{ report.facts.map( ( fact ) => (
							<tr key={ fact.label }>
								<th scope="row">{ fact.label }</th>
								<td>{ fact.value }</td>
							</tr>
						) ) }
					</tbody>
				</table>
				<p>
					<ExternalLink href="site-health.php?tab=debug">
						{ __(
							'Copy this report for a support request in Tools > Site Health > Info',
							'goodforge-internal-linking-assistant'
						) }
					</ExternalLink>
				</p>
			</>
		);
	}

	return (
		<Card className="goodforge-ila-health">
			<CardHeader>
				<h2>
					{ __( 'Health', 'goodforge-internal-linking-assistant' ) }
				</h2>
			</CardHeader>
			<CardBody>{ body }</CardBody>
		</Card>
	);
}
