<?php
/**
 * Removes the plugin settings when the plugin is deleted in the admin.
 * Requests and reviews stay in the database: they are your data, delete them in the admin if you need to.
 *
 * @package QuietForms
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'qft_settings' );
delete_transient( 'qft_found_chats' );
delete_transient( 'qft_flood_alert' );
