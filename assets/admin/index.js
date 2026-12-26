/**
 * WordPress dependencies
 */
import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * External dependencies
 */
import { AdminShell, readConfig } from '@goodforge/foundation';
import '@goodforge/foundation/admin-shell.scss';

/**
 * Internal dependencies
 */
import IndexPanel from './index/IndexPanel';
import LinksTab from './links/LinksTab';
import OrphansTab from './orphans/OrphansTab';
import SettingsTab from './settings/SettingsTab';
import './admin.scss';

const MOUNT_ID = 'goodforge-ila-admin-root';

/**
 * Plugin app inside the Link Health page.
 *
 * @param {Object} props        Props.
 * @param {Object} props.config Boot data from IndexTab: `tablesReady`, `publishedCount`, `indexPath`, `orphansPath`, `linksPath`, `settingsPath` and `healthPath` (REST paths), `postTypes` and `categories` (report filters).
 * @return {import('react').ReactElement} App.
 */
function App( { config } ) {
	return (
		<AdminShell
			title={ __(
				'Internal links',
				'goodforge-internal-linking-assistant'
			) }
			tabs={ [
				{
					name: 'index',
					title: __(
						'Index',
						'goodforge-internal-linking-assistant'
					),
					render: () => (
						<IndexPanel
							path={ config.indexPath }
							healthPath={ config.healthPath }
							tablesReady={ Boolean( config.tablesReady ) }
						/>
					),
				},
				{
					name: 'orphans',
					title: __(
						'Orphan pages',
						'goodforge-internal-linking-assistant'
					),
					render: () => (
						<OrphansTab
							path={ config.orphansPath }
							postTypes={ config.postTypes ?? [] }
							categories={ config.categories ?? [] }
						/>
					),
				},
				{
					name: 'links',
					title: __(
						'Links',
						'goodforge-internal-linking-assistant'
					),
					render: () => <LinksTab path={ config.linksPath } />,
				},
				{
					name: 'settings',
					title: __(
						'Settings',
						'goodforge-internal-linking-assistant'
					),
					render: () => <SettingsTab path={ config.settingsPath } />,
				},
			] }
		/>
	);
}

const root = document.getElementById( MOUNT_ID );

if ( root ) {
	createRoot( root ).render( <App config={ readConfig( root ) } /> );
}
