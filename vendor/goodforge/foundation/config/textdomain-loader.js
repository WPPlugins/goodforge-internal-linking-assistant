/**
 * Webpack loader that rewrites the foundation's placeholder text domain to the plugin's slug (ADR 0015).
 *
 * Only quoted string literals are replaced, so code that merely mentions the name is untouched.
 *
 * @param {string} source Module source.
 * @return {string} Rewritten source.
 */
module.exports = function textDomainLoader( source ) {
	const { from, to } = this.getOptions();

	return source
		.split( `'${ from }'` )
		.join( `'${ to }'` )
		.split( `"${ from }"` )
		.join( `"${ to }"` );
};
