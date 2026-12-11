<?php
/**
 * Plugin Name:       TACA AI Agent
 * Plugin URI:        https://tootms.com
 * Description:       Add a TACA AI agent to your website. It answers your visitors in Arabic, English and more, day and night, using your own website's content. Requires a TACA account (7-day free trial, no card).
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            TOOT Solutions
 * Author URI:        https://tootsolutions.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       taca-ai-agent
 * Domain Path:       /languages
 *
 * P0.70 W2 (owner, 10 Dec 2026). The plugin is always fully working: it never counts trial days, never locks a
 * setting and never asks for a licence key. The free trial and the paid plan are decided by TACA's servers; the
 * plugin only shows what TACA reports (WordPress.org guideline 5: no trialware).
 */

defined( 'ABSPATH' ) || exit;

define( 'TACA_WP_VERSION', '1.0.0' );
define( 'TACA_WP_FILE', __FILE__ );
if ( ! defined( 'TACA_WP_SERVICE' ) ) {
	// The TACA service. Can be set in wp-config.php for testing; the plugin never takes it from a request.
	define( 'TACA_WP_SERVICE', 'https://tootms.com' );
}

require_once __DIR__ . '/includes/class-taca-api.php';
require_once __DIR__ . '/includes/class-taca-admin.php';
require_once __DIR__ . '/includes/class-taca-widget.php';

// Bundled translations (Arabic). Translations from translate.wordpress.org take over once the plugin is listed there.
add_action( 'init', 'taca_wp_load_textdomain' );
function taca_wp_load_textdomain() {
	load_plugin_textdomain( 'taca-ai-agent', false, dirname( plugin_basename( TACA_WP_FILE ) ) . '/languages' );
}

add_action( 'plugins_loaded', array( 'TACA_Admin', 'init' ) );
add_action( 'plugins_loaded', array( 'TACA_Widget', 'init' ) );

// Once a day: refresh the agent's state (so a newly published agent shows on the site without opening the admin page).
add_action( 'taca_wp_daily_status', array( 'TACA_Admin', 'refresh_status' ) );
register_activation_hook( __FILE__, 'taca_wp_activate' );
register_deactivation_hook( __FILE__, 'taca_wp_deactivate' );

function taca_wp_activate() {
	if ( ! wp_next_scheduled( 'taca_wp_daily_status' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'taca_wp_daily_status' );
	}
}

function taca_wp_deactivate() {
	wp_clear_scheduled_hook( 'taca_wp_daily_status' );
}
