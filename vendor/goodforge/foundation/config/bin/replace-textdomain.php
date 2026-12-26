<?php
/**
 * Rewrites the foundation's placeholder text domain in Strauss output (ADR 0015).
 *
 * Usage: php replace-textdomain.php <directory> <text-domain>
 *
 * @package GoodForge\Foundation
 */

declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- CLI build script, runs outside WordPress.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$goodforge_directory   = $argv[1] ?? '';
$goodforge_text_domain = $argv[2] ?? '';

if ( '' === $goodforge_directory || ! is_dir( $goodforge_directory ) || 1 !== preg_match( '/^[a-z0-9-]+$/', $goodforge_text_domain ) ) {
	fwrite( STDERR, "Usage: php replace-textdomain.php <directory> <text-domain>\n" );
	exit( 1 );
}

$goodforge_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $goodforge_directory, FilesystemIterator::SKIP_DOTS ) );
$goodforge_count = 0;

foreach ( $goodforge_files as $goodforge_file ) {
	if ( ! $goodforge_file instanceof SplFileInfo || 'php' !== $goodforge_file->getExtension() ) {
		continue;
	}

	$goodforge_path     = $goodforge_file->getPathname();
	$goodforge_source   = (string) file_get_contents( $goodforge_path );
	$goodforge_replaced = str_replace(
		[ "'goodforge-foundation'", '"goodforge-foundation"' ],
		[ "'{$goodforge_text_domain}'", "\"{$goodforge_text_domain}\"" ],
		$goodforge_source
	);

	if ( $goodforge_replaced !== $goodforge_source ) {
		file_put_contents( $goodforge_path, $goodforge_replaced );
		++$goodforge_count;
	}
}

fwrite( STDOUT, "Text domain set to {$goodforge_text_domain} in {$goodforge_count} file(s).\n" );
