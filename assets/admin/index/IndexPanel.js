/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Flex,
	Notice,
	Spinner,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import HealthCard from './HealthCard';
import useIndexStatus from './useIndexStatus';

/**
 * "Indexed X of Y posts" line.
 *
 * @param {Object} status Status from the index route.
 * @return {string} Text.
 */
function progressText( status ) {
	return sprintf(
		/* translators: 1: posts indexed so far, 2: posts to index, 3: percent. */
		__(
			'Indexed %1$d of %2$d posts and pages (%3$d%%).',
			'goodforge-internal-linking-assistant'
		),
		status.done,
		status.total,
		status.percent
	);
}

/**
 * The index build: status, progress, and Build, Pause and Resume, with the Health card below it.
 *
 * @param {Object}  props             Props.
 * @param {string}  props.path        REST path of the index route.
 * @param {string}  props.healthPath  REST path of the health route.
 * @param {boolean} props.tablesReady Whether both index tables exist.
 * @return {import('react').ReactElement} Panel.
 */
export default function IndexPanel( { path, healthPath, tablesReady } ) {
	const { status, error, isBusy, run } = useIndexStatus( path );

	let body;
	if ( ! tablesReady ) {
		body = (
			<Notice status="error" isDismissible={ false }>
				{ __(
					'The index tables are missing. Deactivate and reactivate the plugin to create them.',
					'goodforge-internal-linking-assistant'
				) }
			</Notice>
		);
	} else if ( ! status ) {
		body = <Spinner />;
	} else if ( status.status === 'running' || status.status === 'paused' ) {
		body = (
			<>
				<progress
					className="goodforge-ila-progress"
					max={ 100 }
					value={ status.percent }
					aria-label={ __(
						'Index build progress',
						'goodforge-internal-linking-assistant'
					) }
				/>
				<p>
					{ status.status === 'paused'
						? __(
								'Paused.',
								'goodforge-internal-linking-assistant'
							) + ' '
						: '' }
					{ progressText( status ) }
				</p>
				<Flex justify="flex-start">
					{ status.status === 'running' ? (
						<Button
							variant="secondary"
							isBusy={ isBusy }
							disabled={ isBusy }
							onClick={ () => run( 'pause' ) }
						>
							{ __(
								'Pause',
								'goodforge-internal-linking-assistant'
							) }
						</Button>
					) : (
						<>
							<Button
								variant="primary"
								isBusy={ isBusy }
								disabled={ isBusy }
								onClick={ () => run( 'resume' ) }
							>
								{ __(
									'Resume',
									'goodforge-internal-linking-assistant'
								) }
							</Button>
							<Button
								variant="tertiary"
								disabled={ isBusy }
								onClick={ () => run( 'start' ) }
							>
								{ __(
									'Start over',
									'goodforge-internal-linking-assistant'
								) }
							</Button>
						</>
					) }
				</Flex>
			</>
		);
	} else {
		body = (
			<>
				<p>
					{ status.status === 'complete'
						? sprintf(
								/* translators: 1: number of posts and pages, 2: date and time. */
								__(
									'The index is complete: %1$d posts and pages, built %2$s.',
									'goodforge-internal-linking-assistant'
								),
								status.done,
								dateI18n(
									getSettings().formats.datetime,
									status.finished * 1000
								)
							)
						: __(
								'The index hasn’t been built yet. Building it reads your published posts and pages in small batches in the background; you can leave this page.',
								'goodforge-internal-linking-assistant'
							) }
				</p>
				<Button
					variant={
						status.status === 'complete' ? 'secondary' : 'primary'
					}
					isBusy={ isBusy }
					disabled={ isBusy }
					onClick={ () => run( 'start' ) }
				>
					{ status.status === 'complete'
						? __(
								'Rebuild index',
								'goodforge-internal-linking-assistant'
							)
						: __(
								'Build index',
								'goodforge-internal-linking-assistant'
							) }
				</Button>
			</>
		);
	}

	return (
		<>
			<Card>
				<CardHeader>
					<h2>
						{ __(
							'Index',
							'goodforge-internal-linking-assistant'
						) }
					</h2>
				</CardHeader>
				<CardBody>
					{ error && (
						<Notice status="error" isDismissible={ false }>
							{ error }
						</Notice>
					) }
					{ body }
				</CardBody>
			</Card>
			{ healthPath && (
				<HealthCard
					path={ healthPath }
					refreshKey={ `${ status?.status }-${ status?.finished }` }
				/>
			) }
		</>
	);
}
