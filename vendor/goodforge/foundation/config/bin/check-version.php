<?php
/**
 * Checks that the plugin version is identical everywhere it is declared (ADR 0017).
 *
 * Compares the `Version:` plugin header, the `define( '<PLUGIN>_VERSION', 'x.y.z' )` constant
 * in the main plugin file and the `Stable tag:` line of readme.txt. With an expected version
 * (for example the git tag, a leading `v` is ignored) all three must equal it, otherwise all
 * three must equal each other.
 *
 * Usage: php check-version.php <main-plugin-file> <readme.txt> [expected-version]
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- CLI build script, runs outside WordPress.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$goodforge_plugin_file = $argv[1] ?? '';
$goodforge_readme_file = $argv[2] ?? '';
$goodforge_expected    = ltrim( trim( $argv[3] ?? '' ), 'vV' );

if ( ! is_readable( $goodforge_plugin_file ) || ! is_readable( $goodforge_readme_file ) ) {
	fwrite( STDERR, "Usage: php check-version.php <main-plugin-file> <readme.txt> [expected-version]\n" );
	exit( 1 );
}

$goodforge_plugin_source = (string) file_get_contents( $goodforge_plugin_file );
$goodforge_readme_source = (string) file_get_contents( $goodforge_readme_file );

$goodforge_versions = [
	'Plugin header "Version"' => 1 === preg_match( '/^[ \t\/*#@]*Version:[ \t]*(\S+)[ \t]*$/mi', $goodforge_plugin_source, $goodforge_match ) ? $goodforge_match[1] : null,
	'Version constant'        => 1 === preg_match( '/define\(\s*[\'"][A-Z0-9_]+_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]\s*\)/', $goodforge_plugin_source, $goodforge_match ) ? $goodforge_match[1] : null,
	'readme.txt "Stable tag"' => 1 === preg_match( '/^[ \t]*Stable tag:[ \t]*(\S+)[ \t]*$/mi', $goodforge_readme_source, $goodforge_match ) ? $goodforge_match[1] : null,
];

$goodforge_failed = false;

foreach ( $goodforge_versions as $goodforge_label => $goodforge_version ) {
	if ( null === $goodforge_version ) {
		fwrite( STDERR, "ERROR: {$goodforge_label} was not found.\n" );
		$goodforge_failed = true;
		continue;
	}

	fwrite( STDOUT, "{$goodforge_label}: {$goodforge_version}\n" );
}

if ( $goodforge_failed ) {
	exit( 1 );
}

$goodforge_reference = '' !== $goodforge_expected ? $goodforge_expected : (string) reset( $goodforge_versions );
$goodforge_source    = '' !== $goodforge_expected ? 'the expected version' : 'each other';

foreach ( $goodforge_versions as $goodforge_label => $goodforge_version ) {
	if ( $goodforge_version !== $goodforge_reference ) {
		fwrite( STDERR, "ERROR: version mismatch. {$goodforge_label} is {$goodforge_version}, but all versions must match {$goodforge_source} ({$goodforge_reference}).\n" );
		$goodforge_failed = true;
	}
}

if ( $goodforge_failed ) {
	exit( 1 );
}

fwrite( STDOUT, "OK: all versions are {$goodforge_reference}.\n" );
