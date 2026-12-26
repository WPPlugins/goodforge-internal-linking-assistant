<?php
/**
 * Removes the plugin's data on deletion, unless the "keep data" setting is on (ADR 0011).
 *
 * Drops the index tables, deletes every goodforge_ila_* option and transient and the review request
 * answers in user meta, and cancels the plugin's scheduled actions. Post content is never changed: links inserted with the plugin are
 * ordinary links and stay in place.
 *
 * @package GoodForge\InternalLinking
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! is_readable( __DIR__ . '/vendor-prefixed/autoload.php' ) || ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	return;
}

require_once __DIR__ . '/vendor-prefixed/autoload.php';
require_once __DIR__ . '/vendor/autoload.php';

$goodforge_ila_settings = get_option( 'goodforge_ila_settings', [] );
$goodforge_ila_keep     = is_array( $goodforge_ila_settings ) && ! empty( $goodforge_ila_settings['keep_data_on_uninstall'] );
$goodforge_ila_context  = \GoodForge\InternalLinking\Bootstrap::context( __DIR__ . '/goodforge-internal-linking-assistant.php', '0.0.0' );

( new \GoodForge\InternalLinking\Vendor\GoodForge\Foundation\Lifecycle\Uninstaller( $goodforge_ila_context ) )->uninstall(
	$goodforge_ila_keep,
	( new \GoodForge\InternalLinking\Internal\Index\IndexSchema( $goodforge_ila_context ) )->suffixes(),
	// Review request answers (foundation ReviewRequest::meta_keys()).
	[ $goodforge_ila_context->prefixed( 'review_request' ), $goodforge_ila_context->prefixed( 'review_request_later' ) ]
);
