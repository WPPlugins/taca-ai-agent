<?php
/**
 * Talks to the TACA service (server to server) and keeps the connection.
 *
 * Stored in wp_options (not autoloaded):
 *  - taca_wp_connection: key (secret, never shown), widget_key, agent_name, connected_at
 *  - taca_wp_status:     the last status TACA reported (shown on the settings page)
 */

defined( 'ABSPATH' ) || exit;

class TACA_API {

	const OPTION_CONNECTION = 'taca_wp_connection';
	const OPTION_STATUS     = 'taca_wp_status';
	const PKCE_PREFIX       = 'taca_wp_pkce_';

	public static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}

	public static function random( $bytes ) {
		return self::base64url( random_bytes( $bytes ) );
	}

	/** The site's own address, as TACA compares it (same value at connect and at exchange). */
	public static function site_url() {
		return home_url( '/' );
	}

	public static function return_url() {
		return admin_url( 'options-general.php?page=taca-ai-agent' );
	}

	public static function connection() {
		$value = get_option( self::OPTION_CONNECTION );
		return is_array( $value ) && ! empty( $value['key'] ) ? $value : null;
	}

	public static function is_connected() {
		return null !== self::connection();
	}

	/**
	 * Builds the tootms.com address for "Start free trial" / "Sign in" and remembers the PKCE verifier and state for
	 * this admin user for 15 minutes. Nothing is sent to TACA until the site owner clicks one of those buttons.
	 */
	public static function connect_url( $mode ) {
		$verifier  = self::random( 48 ); // 64 characters (RFC 7636: 43–128).
		$state     = self::random( 24 );
		$challenge = self::base64url( hash( 'sha256', $verifier, true ) );
		set_transient( self::PKCE_PREFIX . get_current_user_id(), array( 'verifier' => $verifier, 'state' => $state ), 15 * MINUTE_IN_SECONDS );

		$user    = wp_get_current_user();
		$sitemap = function_exists( 'get_sitemap_url' ) ? get_sitemap_url( 'index' ) : '';
		$args    = array(
			'site'      => self::site_url(),
			'name'      => wp_strip_all_tags( get_bloginfo( 'name' ) ),
			'tagline'   => wp_strip_all_tags( get_bloginfo( 'description' ) ),
			'email'     => $user ? $user->user_email : '',
			'locale'    => get_locale(),
			'return'    => self::return_url(),
			'state'     => $state,
			'challenge' => $challenge,
			'sitemap'   => $sitemap ? $sitemap : '',
			'mode'      => 'login' === $mode ? 'login' : 'register',
		);
		return TACA_WP_SERVICE . '/connect/wordpress?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	private static function request( $method, $path, $body = null, $key = '' ) {
		$headers = array(
			'Accept'     => 'application/json',
			'User-Agent' => 'TACA-WordPress/' . TACA_WP_VERSION . '; ' . self::site_url(),
		);
		if ( $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$headers['Content-Type'] = 'application/json';
			$args['headers']         = $headers;
			$args['body']            = wp_json_encode( $body );
		}
		$response = wp_remote_request( TACA_WP_SERVICE . $path, $args );
		if ( is_wp_error( $response ) ) {
			return array( 'ok' => false, 'status' => 0, 'error' => __( 'TACA could not be reached. Please try again in a moment.', 'taca-ai-agent' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		$data   = is_array( $data ) ? $data : array();
		if ( $status >= 200 && $status < 300 ) {
			return array( 'ok' => true, 'status' => $status, 'data' => $data );
		}
		$error = isset( $data['error'] ) && is_string( $data['error'] ) ? $data['error'] : __( 'TACA could not complete the request. Please try again.', 'taca-ai-agent' );
		return array( 'ok' => false, 'status' => $status, 'error' => $error, 'code' => isset( $data['code'] ) ? (string) $data['code'] : '' );
	}

	/** Back from tootms.com with ?taca_code&taca_state: swap the one-time code (+ verifier) for the connection key. */
	public static function finish_connect( $code, $state ) {
		$key     = self::PKCE_PREFIX . get_current_user_id();
		$pending = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $pending ) || empty( $pending['state'] ) || ! hash_equals( $pending['state'], (string) $state ) ) {
			return new WP_Error( 'taca_state', __( 'This connection request has expired. Click the button again to connect.', 'taca-ai-agent' ) );
		}
		$result = self::request(
			'POST',
			'/api/plugin/wordpress/exchange',
			array(
				'code'          => (string) $code,
				'verifier'      => $pending['verifier'],
				'siteUrl'       => self::site_url(),
				'pluginVersion' => TACA_WP_VERSION,
				'wpVersion'     => get_bloginfo( 'version' ),
			)
		);
		if ( ! $result['ok'] || empty( $result['data']['connectionKey'] ) ) {
			return new WP_Error( 'taca_exchange', $result['ok'] ? __( 'TACA did not return a connection.', 'taca-ai-agent' ) : $result['error'] );
		}
		$data = $result['data'];
		update_option(
			self::OPTION_CONNECTION,
			array(
				'key'          => (string) $data['connectionKey'],
				'widget_key'   => self::clean_widget_key( isset( $data['widgetKey'] ) ? $data['widgetKey'] : '' ),
				'agent_name'   => isset( $data['agentName'] ) ? sanitize_text_field( $data['agentName'] ) : '',
				'connected_at' => time(),
			),
			false
		);
		unset( $data['connectionKey'] );
		update_option( self::OPTION_STATUS, self::clean_status( $data ), false );
		return true;
	}

	/** Asks TACA for the agent's state; keeps the widget key in step. Returns the status array or WP_Error. */
	public static function refresh_status() {
		$connection = self::connection();
		if ( ! $connection ) {
			return new WP_Error( 'taca_not_connected', '' );
		}
		$result = self::request( 'GET', '/api/plugin/wordpress/status', null, $connection['key'] );
		if ( ! $result['ok'] ) {
			if ( 401 === $result['status'] ) {
				// TACA no longer knows this key (disconnected in TACA or replaced): forget it here too.
				self::forget();
				return new WP_Error( 'taca_not_connected', $result['error'] );
			}
			return new WP_Error( 'taca_status', $result['error'] );
		}
		$status                   = self::clean_status( $result['data'] );
		$connection['widget_key'] = $status['widgetKey'];
		if ( $status['agentName'] ) {
			$connection['agent_name'] = $status['agentName'];
		}
		update_option( self::OPTION_CONNECTION, $connection, false );
		update_option( self::OPTION_STATUS, $status, false );
		return $status;
	}

	public static function disconnect() {
		$connection = self::connection();
		if ( $connection ) {
			self::request( 'POST', '/api/plugin/wordpress/disconnect', array(), $connection['key'] );
		}
		self::forget();
	}

	public static function forget() {
		delete_option( self::OPTION_CONNECTION );
		delete_option( self::OPTION_STATUS );
	}

	public static function clean_widget_key( $value ) {
		$value = (string) $value;
		return preg_match( '/^[A-Za-z0-9_-]{20,200}$/', $value ) ? $value : '';
	}

	private static function clean_url( $value ) {
		$url = esc_url_raw( (string) $value );
		return 0 === strpos( $url, TACA_WP_SERVICE . '/' ) ? $url : '';
	}

	/** Only the fields the settings page uses, each checked (data from the network is never trusted as is). */
	public static function clean_status( $data ) {
		$states = array( 'setting_up', 'trial', 'paid', 'paused', 'unavailable' );
		$state  = isset( $data['state'] ) && in_array( $data['state'], $states, true ) ? $data['state'] : 'unavailable';
		return array(
			'state'        => $state,
			'reason'       => isset( $data['reason'] ) ? sanitize_key( $data['reason'] ) : '',
			'agentName'    => isset( $data['agentName'] ) ? sanitize_text_field( $data['agentName'] ) : '',
			'planName'     => isset( $data['planName'] ) ? sanitize_text_field( $data['planName'] ) : '',
			'trialEndsAt'  => isset( $data['trialEndsAt'] ) ? sanitize_text_field( $data['trialEndsAt'] ) : '',
			'published'    => ! empty( $data['published'] ),
			'widgetKey'    => self::clean_widget_key( isset( $data['widgetKey'] ) ? $data['widgetKey'] : '' ),
			'dashboardUrl' => self::clean_url( isset( $data['dashboardUrl'] ) ? $data['dashboardUrl'] : '' ),
			'billingUrl'   => self::clean_url( isset( $data['billingUrl'] ) ? $data['billingUrl'] : '' ),
			'checkedAt'    => time(),
		);
	}
}
