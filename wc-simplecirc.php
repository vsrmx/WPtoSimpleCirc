<?php
/**
 * Plugin Name: WooCommerce SimpleCirc Integration
 * Plugin URI:  https://pvwmag.com
 * Description: Automatically creates subscribers in SimpleCirc when a WooCommerce order is completed.
 * Version:     1.1.0
 * Author:      Performance VW
 * License:     GPL-2.0+
 * Text Domain: wc-simplecirc
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WC_SIMPLECIRC_VERSION', '1.1.0' );
define( 'WC_SIMPLECIRC_PATH', plugin_dir_path( __FILE__ ) );
define( 'WC_SIMPLECIRC_URL', plugin_dir_url( __FILE__ ) );

// Load sub-files
require_once WC_SIMPLECIRC_PATH . 'includes/class-simplecirc-api.php';
require_once WC_SIMPLECIRC_PATH . 'includes/class-simplecirc-order-handler.php';
require_once WC_SIMPLECIRC_PATH . 'includes/class-simplecirc-block-checkout.php';
require_once WC_SIMPLECIRC_PATH . 'admin/class-simplecirc-admin.php';

// AJAX handler for the test connection button — registered here so it is
// always available on admin-ajax.php requests, regardless of which page triggered it.
add_action( 'wp_ajax_simplecirc_test_connection', function () {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_send_json( array( 'success' => false, 'message' => 'Permission denied.' ) );
	}

	$token = get_option( 'simplecirc_api_token', '' );
	if ( empty( $token ) ) {
		wp_send_json( array( 'success' => false, 'message' => 'No API token configured. Please save your API token first.' ) );
	}

	$api    = new SimpleCirc_API();
	$result = $api->get_subscriber_by_email( 'test-connection-probe-' . time() . '@example.com' );

	if ( is_wp_error( $result ) ) {
		wp_send_json( array( 'success' => false, 'message' => 'API error: ' . $result->get_error_message() . ' | Body: ' . wp_json_encode( $result->get_error_data() ) ) );
	}

	wp_send_json( array( 'success' => true, 'message' => 'Connected to SimpleCirc successfully.' ) );
} );

/**
 * Main plugin class.
 */
class WC_SimpleCirc {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	public function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		new SimpleCirc_Admin();
		new SimpleCirc_Order_Handler();
		new SimpleCirc_Block_Checkout();
	}

	public function woocommerce_missing_notice() {
		echo '<div class="notice notice-error"><p><strong>WooCommerce SimpleCirc Integration</strong> requires WooCommerce to be installed and active.</p></div>';
	}
}

WC_SimpleCirc::get_instance();
