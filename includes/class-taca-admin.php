<?php
/**
 * Settings → TACA: connect, see the agent's state, choose a plan, show/hide the chat, disconnect.
 */

defined( 'ABSPATH' ) || exit;

class TACA_Admin {

	const SLUG           = 'taca-ai-agent';
	const OPTION_ENABLED = 'taca_wp_widget_enabled';
	const NOTICE_PREFIX  = 'taca_wp_notice_';

	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_taca_wp_start', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_taca_wp_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_post_taca_wp_widget', array( __CLASS__, 'handle_widget' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TACA_WP_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function refresh_status() {
		return TACA_API::refresh_status();
	}

	public static function menu() {
		self::$hook = add_options_page(
			__( 'TACA AI Agent', 'taca-ai-agent' ),
			__( 'TACA', 'taca-ai-agent' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
		add_action( 'load-' . self::$hook, array( __CLASS__, 'on_load' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( TACA_API::return_url() ) . '">' . esc_html__( 'Settings', 'taca-ai-agent' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'taca-wp-admin', plugins_url( 'assets/admin.css', TACA_WP_FILE ), array(), TACA_WP_VERSION );
		wp_enqueue_script( 'taca-wp-admin', plugins_url( 'assets/admin.js', TACA_WP_FILE ), array(), TACA_WP_VERSION, true );
	}

	private static function url( $args = array() ) {
		return add_query_arg( $args, TACA_API::return_url() );
	}

	private static function notice( $type, $text ) {
		set_transient( self::NOTICE_PREFIX . get_current_user_id(), array( 'type' => $type, 'text' => $text ), MINUTE_IN_SECONDS );
	}

	/** Coming back from tootms.com, or opening the page: finish connecting / refresh the state. */
	public static function on_load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the PKCE state checked in finish_connect() protects this step.
		if ( isset( $_GET['taca_code'], $_GET['taca_state'] ) ) {
			$code   = sanitize_text_field( wp_unslash( $_GET['taca_code'] ) );
			$state  = sanitize_text_field( wp_unslash( $_GET['taca_state'] ) );
			$result = TACA_API::finish_connect( $code, $state );
			if ( is_wp_error( $result ) ) {
				self::notice( 'error', $result->get_error_message() );
			} else {
				update_option( self::OPTION_ENABLED, 'yes', false );
				self::notice( 'success', __( 'Your website is connected to TACA.', 'taca-ai-agent' ) );
			}
			// The one-time code leaves the address bar and the browser history.
			wp_safe_redirect( self::url() );
			exit;
		}
		// phpcs:enable
		if ( TACA_API::is_connected() ) {
			$result = TACA_API::refresh_status();
			if ( is_wp_error( $result ) && 'taca_not_connected' === $result->get_error_code() && $result->get_error_message() ) {
				self::notice( 'warning', $result->get_error_message() );
			}
		}
	}

	public static function start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'taca-ai-agent' ) );
		}
		check_admin_referer( 'taca_wp_start' );
		$mode = isset( $_POST['mode'] ) && 'login' === sanitize_key( wp_unslash( $_POST['mode'] ) ) ? 'login' : 'register';
		// An address on TACA's own service only (TACA_WP_SERVICE is a constant, never taken from the request).
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_service_host' ) );
		wp_safe_redirect( TACA_API::connect_url( $mode ) );
		exit;
	}

	public static function allow_service_host( $hosts ) {
		$host = wp_parse_url( TACA_WP_SERVICE, PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'taca-ai-agent' ) );
		}
		check_admin_referer( 'taca_wp_disconnect' );
		TACA_API::disconnect();
		self::notice( 'success', __( 'Disconnected. The chat is no longer on your website. Your TACA account and agent are kept.', 'taca-ai-agent' ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function handle_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'taca-ai-agent' ) );
		}
		check_admin_referer( 'taca_wp_widget' );
		$enabled = isset( $_POST['enabled'] ) && 'yes' === sanitize_key( wp_unslash( $_POST['enabled'] ) ) ? 'yes' : 'no';
		update_option( self::OPTION_ENABLED, $enabled, false );
		self::notice( 'success', 'yes' === $enabled ? __( 'The chat is shown on your website.', 'taca-ai-agent' ) : __( 'The chat is hidden from your website.', 'taca-ai-agent' ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function button_form( $action, $label, $class = 'button button-primary', $fields = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="taca-inline-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		wp_nonce_field( $action );
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button>';
		echo '</form>';
	}

	private static function trial_date( $iso ) {
		$time = $iso ? strtotime( $iso ) : false;
		return $time ? wp_date( get_option( 'date_format' ), $time ) : '';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$notice = get_transient( self::NOTICE_PREFIX . get_current_user_id() );
		delete_transient( self::NOTICE_PREFIX . get_current_user_id() );

		echo '<div class="wrap taca-wrap">';
		echo '<h1>' . esc_html__( 'TACA AI Agent', 'taca-ai-agent' ) . '</h1>';
		if ( is_array( $notice ) && ! empty( $notice['text'] ) ) {
			$type = in_array( $notice['type'], array( 'success', 'error', 'warning' ), true ) ? $notice['type'] : 'info';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p dir="auto">' . esc_html( $notice['text'] ) . '</p></div>';
		}

		if ( ! TACA_API::is_connected() ) {
			self::render_not_connected();
		} else {
			self::render_connected();
		}
		echo '</div>';
	}

	private static function render_not_connected() {
		echo '<div class="taca-card taca-hero">';
		echo '<h2 dir="auto">' . esc_html__( 'An AI agent that answers your visitors, day and night', 'taca-ai-agent' ) . '</h2>';
		echo '<p dir="auto">' . esc_html__( 'TACA learns from your website and answers visitors in Arabic, English and more. Serious enquiries are passed to you.', 'taca-ai-agent' ) . '</p>';
		echo '<ul class="taca-perks"><li dir="auto">' . esc_html__( '7-day free trial', 'taca-ai-agent' ) . '</li><li dir="auto">' . esc_html__( 'No card needed', 'taca-ai-agent' ) . '</li><li dir="auto">' . esc_html__( 'Ready in about a minute', 'taca-ai-agent' ) . '</li></ul>';
		echo '<div class="taca-actions">';
		self::button_form( 'taca_wp_start', __( 'Start free 7-day trial', 'taca-ai-agent' ), 'button button-primary button-hero', array( 'mode' => 'register' ) );
		self::button_form( 'taca_wp_start', __( 'Sign in to TACA', 'taca-ai-agent' ), 'button button-secondary button-hero', array( 'mode' => 'login' ) );
		echo '</div>';
		echo '<p dir="auto" class="description">';
		echo esc_html__( 'You will continue on tootms.com to create your account or sign in, then come back here. Your site address, name, tagline, language, sitemap address and your email (to fill in the form) are sent to TACA when you click.', 'taca-ai-agent' );
		echo ' <a href="https://tootms.com/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy', 'taca-ai-agent' ) . '</a> · <a href="https://tootms.com/terms" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms', 'taca-ai-agent' ) . '</a>';
		echo '</p></div>';
		echo '<p dir="auto" class="taca-agencies">' . esc_html__( 'Building websites for clients?', 'taca-ai-agent' ) . ' <a href="https://tootms.com/resellers" target="_blank" rel="noopener noreferrer">' . esc_html__( 'TACA for agencies', 'taca-ai-agent' ) . '</a></p>';
	}

	private static function render_connected() {
		$status     = get_option( TACA_API::OPTION_STATUS );
		$status     = is_array( $status ) ? $status : array( 'state' => 'unavailable' );
		$connection = TACA_API::connection();
		$state      = isset( $status['state'] ) ? $status['state'] : 'unavailable';
		$name       = ! empty( $status['agentName'] ) ? $status['agentName'] : ( isset( $connection['agent_name'] ) ? $connection['agent_name'] : '' );
		$enabled    = 'no' !== get_option( TACA_Widget::OPTION_ENABLED, 'yes' );

		echo '<div class="taca-card" data-taca-state="' . esc_attr( $state ) . '">';
		/* translators: %s: the agent's name */
		echo '<h2 dir="auto">' . esc_html( sprintf( __( 'Agent: %s', 'taca-ai-agent' ), $name ) ) . '</h2>';

		switch ( $state ) {
			case 'setting_up':
				echo '<p dir="auto" class="taca-status taca-status--info">' . esc_html__( 'Setting up your agent… This takes about a minute. This page refreshes by itself.', 'taca-ai-agent' ) . '</p>';
				break;
			case 'trial':
				$date = self::trial_date( isset( $status['trialEndsAt'] ) ? $status['trialEndsAt'] : '' );
				/* translators: %s: date the free trial ends */
				echo '<p dir="auto" class="taca-status taca-status--ok">' . esc_html( $date ? sprintf( __( 'Free trial · ends %s', 'taca-ai-agent' ), $date ) : __( 'Free trial', 'taca-ai-agent' ) ) . '</p>';
				break;
			case 'paid':
				/* translators: %s: plan name, e.g. Advanced */
				echo '<p dir="auto" class="taca-status taca-status--ok">' . esc_html( sprintf( __( '%s plan · active', 'taca-ai-agent' ), $status['planName'] ? $status['planName'] : __( 'Paid', 'taca-ai-agent' ) ) ) . '</p>';
				break;
			case 'paused':
				$text = 'trial_ended' === $status['reason'] ? __( 'Your free trial has ended, so your agent is paused. Choose a plan to switch it back on.', 'taca-ai-agent' ) : __( 'Your agent is paused. Choose a plan to switch it back on.', 'taca-ai-agent' );
				echo '<p dir="auto" class="taca-status taca-status--warn">' . esc_html( $text ) . '</p>';
				break;
			default:
				echo '<p dir="auto" class="taca-status taca-status--warn">' . esc_html__( 'TACA cannot find this agent any more. Disconnect, then connect again.', 'taca-ai-agent' ) . '</p>';
		}

		if ( in_array( $state, array( 'trial', 'paid' ), true ) ) {
			if ( empty( $status['published'] ) ) {
				echo '<p dir="auto">' . esc_html__( 'Your agent is not published, so the chat is not on your website. Publish it in your TACA dashboard.', 'taca-ai-agent' ) . '</p>';
			} elseif ( $enabled ) {
				echo '<p dir="auto">' . esc_html__( 'The chat is on every page of your website.', 'taca-ai-agent' ) . ' <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View your site', 'taca-ai-agent' ) . '</a></p>';
			} else {
				echo '<p dir="auto">' . esc_html__( 'The chat is hidden from your website.', 'taca-ai-agent' ) . '</p>';
			}
		}

		echo '<div class="taca-actions">';
		if ( in_array( $state, array( 'trial', 'paused' ), true ) && ! empty( $status['billingUrl'] ) ) {
			echo '<a class="button button-primary" href="' . esc_url( $status['billingUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Choose a plan', 'taca-ai-agent' ) . '</a>';
		}
		if ( ! empty( $status['dashboardUrl'] ) ) {
			echo '<a class="button" href="' . esc_url( $status['dashboardUrl'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Teach your agent in TACA', 'taca-ai-agent' ) . '</a>';
		}
		echo '</div>';
		echo '<p dir="auto" class="description">' . esc_html__( 'Add your prices, opening hours and common questions in TACA so the agent answers better.', 'taca-ai-agent' ) . '</p>';
		echo '</div>';

		echo '<div class="taca-card taca-card--small">';
		echo '<h3 dir="auto">' . esc_html__( 'Chat on your website', 'taca-ai-agent' ) . '</h3>';
		if ( $enabled ) {
			self::button_form( 'taca_wp_widget', __( 'Hide the chat', 'taca-ai-agent' ), 'button', array( 'enabled' => 'no' ) );
		} else {
			self::button_form( 'taca_wp_widget', __( 'Show the chat', 'taca-ai-agent' ), 'button button-primary', array( 'enabled' => 'yes' ) );
		}
		echo '<h3 dir="auto">' . esc_html__( 'Connection', 'taca-ai-agent' ) . '</h3>';
		echo '<p dir="auto">' . esc_html__( 'Disconnecting removes the chat from this website. Your TACA account, agent and conversations are kept.', 'taca-ai-agent' ) . '</p>';
		self::button_form( 'taca_wp_disconnect', __( 'Disconnect', 'taca-ai-agent' ), 'button button-link-delete' );
		echo '</div>';
	}
}
