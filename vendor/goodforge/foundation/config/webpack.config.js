/**
 * Shared webpack configuration for GoodForge plugins (ADR 0008, 0015).
 *
 * Usage in a plugin's webpack.config.js:
 *
 *     module.exports = require( './vendor/goodforge/foundation/config/webpack.config.js' )( {
 *         root: __dirname,
 *         textDomain: 'plugin-slug',
 *         entries: { admin: './assets/admin/index.js' },
 *     } );
 *
 * It extends the `@wordpress/scripts` default config with:
 * - the `@goodforge/foundation` alias, which points at the foundation's JS source so each
 *   plugin bundles its own copy of the admin shell;
 * - a loader that rewrites the `goodforge-foundation` text domain to the plugin's slug.
 */
const fs = require( 'fs' );
const path = require( 'path' );

const FOUNDATION_TEXT_DOMAIN = 'goodforge-foundation';

/**
 * Builds the webpack config for one plugin.
 *
 * @param {Object}                 options            Options.
 * @param {string}                 options.root       Absolute path of the plugin root.
 * @param {string}                 options.textDomain Plugin text domain (its slug).
 * @param {Object<string, string>} options.entries    Entry name to source file, relative to the root.
 * @return {Object} Webpack configuration.
 */
module.exports = ( { root, textDomain, entries } ) => {
	// Resolve @wordpress/scripts from the plugin, not from this file: the foundation
	// may be a symlink to a folder without node_modules.
	const defaultConfig = require(
		require.resolve( '@wordpress/scripts/config/webpack.config', {
			paths: [ root ],
		} )
	);

	const foundationJs = path.join(
		root,
		'vendor',
		'goodforge',
		'foundation',
		'js'
	);
	const foundationJsReal = fs.existsSync( foundationJs )
		? fs.realpathSync( foundationJs )
		: foundationJs;

	return {
		...defaultConfig,
		entry: Object.fromEntries(
			Object.entries( entries ).map( ( [ name, file ] ) => [
				name,
				path.resolve( root, file ),
			] )
		),
		output: {
			...defaultConfig.output,
			path: path.join( root, 'build' ),
		},
		resolve: {
			...defaultConfig.resolve,
			alias: {
				...( defaultConfig.resolve?.alias ?? {} ),
				'@goodforge/foundation': foundationJsReal,
			},
		},
		module: {
			...defaultConfig.module,
			rules: [
				{
					test: /\.js$/,
					include: [ foundationJsReal ],
					enforce: 'pre',
					use: [
						{
							loader: path.join(
								__dirname,
								'textdomain-loader.js'
							),
							options: {
								from: FOUNDATION_TEXT_DOMAIN,
								to: textDomain,
							},
						},
					],
				},
				...defaultConfig.module.rules,
			],
		},
	};
};
