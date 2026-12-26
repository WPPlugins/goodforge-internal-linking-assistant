<?php
/**
 * Installs the plugin against the local ../foundation checkout (ADR 0018).
 *
 * Run from a plugin root: php ../foundation/config/bin/link-foundation.php
 *
 * Writes composer.local.json (the plugin's composer.json plus a path repository with a
 * symlink to ../foundation) and runs Composer with COMPOSER=composer.local.json. The lock
 * file becomes composer.local.lock, so composer.json and composer.lock are never touched.
 * Both local files are git-ignored. `composer install` restores the tagged foundation.
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.PHP.DiscouragedPHPFunctions -- CLI dev script, runs outside WordPress.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$goodforge_root       = (string) getcwd();
$goodforge_foundation = dirname( __DIR__, 2 );
$goodforge_manifest   = $goodforge_root . '/composer.json';

if ( ! is_readable( $goodforge_manifest ) ) {
	fwrite( STDERR, "Run this from a plugin root that has a composer.json.\n" );
	exit( 1 );
}

// The version Composer should see: the newest heading in the foundation's CHANGELOG.md.
$goodforge_changelog = (string) file_get_contents( $goodforge_foundation . '/CHANGELOG.md' );
if ( 1 !== preg_match( '/^## \[(\d+\.\d+\.\d+)\]/m', $goodforge_changelog, $goodforge_match ) ) {
	fwrite( STDERR, "No version heading found in the foundation's CHANGELOG.md.\n" );
	exit( 1 );
}

$goodforge_config = json_decode( (string) file_get_contents( $goodforge_manifest ), true, 512, JSON_THROW_ON_ERROR );

// The local checkout replaces the GitHub repository entirely, so the plugin can be linked
// even before the foundation has a pushed commit or tag.
$goodforge_other_repositories = array_values(
	array_filter(
		$goodforge_config['repositories'] ?? [],
		static fn ( array $repository ): bool => ! str_contains( (string) ( $repository['url'] ?? '' ), 'goodforge/foundation' )
	)
);

$goodforge_config['repositories'] = array_merge(
	[
		[
			'type'    => 'path',
			'url'     => '../foundation',
			'options' => [
				'symlink'  => true,
				'versions' => [ 'goodforge/foundation' => $goodforge_match[1] ],
			],
		],
	],
	$goodforge_other_repositories
);

file_put_contents(
	$goodforge_root . '/composer.local.json',
	json_encode( $goodforge_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n"
);

fwrite( STDOUT, "Linking goodforge/foundation {$goodforge_match[1]} from ../foundation\n" );

putenv( 'COMPOSER=composer.local.json' );
passthru( 'composer update --no-interaction', $goodforge_status );

exit( (int) $goodforge_status );
