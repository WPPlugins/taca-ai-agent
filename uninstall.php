<?php
/**
 * Removing the plugin: tell TACA this site is disconnected (the account and agent are kept), then remove everything
 * the plugin stored. Nothing is left in the database.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( ! defined( 'TACA_WP_SERVICE' ) ) {
	define( 'TACA_WP_SERVICE', 'https://tootms.com' );
}

$taca_connection = get_option( 'taca_wp_connection' );
if ( is_array( $taca_connection ) && ! empty( $taca_connection['key'] ) ) {
	wp_remote_post(
		TACA_WP_SERVICE . '/api/plugin/wordpress/disconnect',
		array(
			'timeout'  => 5,
			'blocking' => false,
			'headers'  => array(
				'Authorization' => 'Bearer ' . $taca_connection['key'],
				'Content-Type'  => 'application/json',
			),
			'body'     => '{}',
		)
	);
}

delete_option( 'taca_wp_connection' );
delete_option( 'taca_wp_status' );
delete_option( 'taca_wp_widget_enabled' );
wp_clear_scheduled_hook( 'taca_wp_daily_status' );
