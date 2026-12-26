/**
 * Shared ESLint flat config for GoodForge plugins (ADR 0016).
 *
 * Usage in a plugin's eslint.config.cjs:
 *
 *     module.exports = require( './vendor/goodforge/foundation/config/eslint-config.cjs' )( { root: __dirname } );
 *
 * Extends the `@wordpress/scripts` default with:
 * - `@wordpress/*` imports treated as WordPress-provided script externals (not npm dependencies);
 * - `@goodforge/foundation` treated as the internal webpack alias for the shared admin shell.
 *
 * The foundation lints its own JS with this same config, from its own repository.
 *
 * @param {Object} options      Options.
 * @param {string} options.root Absolute path of the plugin root.
 * @return {Array<Object>} ESLint flat config.
 */
module.exports = ( { root } ) => {
	const defaultConfig = require(
		require.resolve( '@wordpress/scripts/config/eslint.config.cjs', {
			paths: [ root ],
		} )
	);

	return [
		...defaultConfig,
		{
			settings: {
				'import/internal-regex': '^@(wordpress|goodforge)/',
			},
			rules: {
				'import/no-unresolved': [
					'error',
					{ ignore: [ '^@wordpress/', '^@goodforge/foundation' ] },
				],
			},
		},
	];
};
