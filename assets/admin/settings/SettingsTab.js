/**
 * WordPress dependencies
 */
import { Card, CardBody, Spinner, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * External dependencies
 */
import { SaveBar, useOptionStore } from '@goodforge/foundation';

/**
 * "Settings": the plugin's settings row, `goodforge_ila_settings`.
 *
 * @param {Object} props      Props.
 * @param {string} props.path REST path of the settings route.
 * @return {import('react').ReactElement} Tab content.
 */
export default function SettingsTab( { path } ) {
	const store = useOptionStore( path );

	if ( store.isLoading || ! store.values ) {
		return <Spinner />;
	}

	return (
		<>
			<Card>
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Keep data when the plugin is deleted',
							'goodforge-internal-linking-assistant'
						) }
						help={ __(
							'When this is on, deleting the plugin leaves the link index and its settings in the database. Your posts and their links are never changed either way.',
							'goodforge-internal-linking-assistant'
						) }
						checked={ Boolean(
							store.values.keep_data_on_uninstall
						) }
						onChange={ ( value ) =>
							store.update( 'keep_data_on_uninstall', value )
						}
					/>
				</CardBody>
			</Card>
			<SaveBar
				isDirty={ store.isDirty }
				isSaving={ store.isSaving }
				onSave={ store.save }
				onDiscard={ store.discard }
			/>
		</>
	);
}
