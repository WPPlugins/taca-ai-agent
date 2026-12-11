<?php
/**
 * Puts the TACA chat on the website's pages (not in wp-admin). No call to TACA is made while pages load: the
 * agent's public widget key is saved when the settings page or the daily check asks TACA for the state.
 */

defined( 'ABSPATH' ) || exit;

class TACA_Widget {

	const OPTION_ENABLED = 'taca_wp_widget_enabled';
	const HANDLE         = 'taca-widget';

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );
	}

	private static function widget_key() {
		$connection = TACA_API::connection();
		if ( ! $connection || 'no' === get_option( self::OPTION_ENABLED, 'yes' ) ) {
			return '';
		}
		$status = get_option( TACA_API::OPTION_STATUS );
		if ( is_array( $status ) && isset( $status['state'] ) && ! in_array( $status['state'], array( 'trial', 'paid' ), true ) ) {
			return ''; // paused / unavailable: TACA would not answer, so no chat bubble.
		}
		return TACA_API::clean_widget_key( isset( $connection['widget_key'] ) ? $connection['widget_key'] : '' );
	}

	public static function enqueue() {
		if ( ! self::widget_key() ) {
			return;
		}
		// The TACA chat script (the service this plugin connects to — see "External services" in readme.txt).
		wp_enqueue_script( self::HANDLE, TACA_WP_SERVICE . '/api/widget.js', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the service versions its own script.
	}

	public static function tag( $tag, $handle ) {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		$key = self::widget_key();
		if ( ! $key ) {
			return '';
		}
		return str_replace( ' src=', ' data-agent-key="' . esc_attr( $key ) . '" defer src=', $tag );
	}
}
