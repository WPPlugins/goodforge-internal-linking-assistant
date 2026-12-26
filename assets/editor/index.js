/**
 * WordPress dependencies
 */
import { PanelBody } from '@wordpress/components';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/editor';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

/**
 * Internal dependencies
 */
import SuggestionsPanel from './SuggestionsPanel';
import './editor.scss';

const SIDEBAR = 'goodforge-ila-suggestions';

/**
 * Boot data printed by EditorAssets: `suggestionsPath`, `insertedPath` and `indexUrl`.
 *
 * @type {{suggestionsPath?: string, insertedPath?: string, indexUrl?: string}}
 */
const config = window.goodforgeIlaEditor ?? {};

/**
 * The "Internal links" sidebar (F2a, F2e): a normal editor panel, opened from the toolbar pin or the
 * "More" menu. Nothing opens by itself.
 *
 * @return {import('react').ReactElement} Sidebar.
 */
function InternalLinksSidebar() {
	const title = __(
		'Internal links',
		'goodforge-internal-linking-assistant'
	);

	return (
		<>
			<PluginSidebarMoreMenuItem target={ SIDEBAR } icon="admin-links">
				{ title }
			</PluginSidebarMoreMenuItem>
			<PluginSidebar name={ SIDEBAR } title={ title } icon="admin-links">
				<PanelBody>
					<SuggestionsPanel
						suggestionsPath={ config.suggestionsPath ?? '' }
						insertedPath={ config.insertedPath ?? '' }
						indexUrl={ config.indexUrl ?? '' }
					/>
				</PanelBody>
			</PluginSidebar>
		</>
	);
}

if ( config.suggestionsPath ) {
	registerPlugin( 'goodforge-ila', { render: InternalLinksSidebar } );
}
