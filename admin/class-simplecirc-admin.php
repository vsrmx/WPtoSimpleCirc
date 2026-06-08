<?php
/**
 * Admin UI
 *
 * - Settings page under WooCommerce > SimpleCirc
 * - Product-level meta box to mark a product as a SimpleCirc subscription
 *   and specify how many issues it represents
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_Admin {

	public function __construct() {
		// Settings page
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_settings_page' ) );

		// Product meta box
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'render_product_fields' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_fields' ) );

		// Admin order column & detail
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'render_order_simplecirc_info' ) );

		// Manual sync button
		add_action( 'woocommerce_order_action_simplecirc_sync', array( $this, 'manual_sync_action' ) );
		add_filter( 'woocommerce_order_actions', array( $this, 'add_order_action' ) );
	}

	// -------------------------------------------------------------------------
	// Settings page
	// -------------------------------------------------------------------------

	public function add_settings_page( $pages ) {
		require_once WC_SIMPLECIRC_PATH . 'admin/class-simplecirc-settings.php';
		$pages[] = new SimpleCirc_Settings();
		return $pages;
	}

	// -------------------------------------------------------------------------
	// Product fields
	// -------------------------------------------------------------------------

	/**
	 * Add SimpleCirc fields to the General tab of a product.
	 */
	public function render_product_fields() {
		echo '<div class="options_group simplecirc-product-options">';
		echo '<h4 style="padding-left:12px;margin-bottom:0;">' . esc_html__( 'SimpleCirc Subscription', 'wc-simplecirc' ) . '</h4>';

		woocommerce_wp_select( array(
			'id'          => '_simplecirc_type',
			'label'       => __( 'Subscription type', 'wc-simplecirc' ),
			'description' => __( 'Set to Print, Digital, or Print + Digital to sync this product with SimpleCirc. Leave as "Not a SimpleCirc product" to skip.', 'wc-simplecirc' ),
			'desc_tip'    => true,
			'options'     => array(
				''              => __( '— Not a SimpleCirc product —', 'wc-simplecirc' ),
				'print'         => __( 'Print', 'wc-simplecirc' ),
				'digital'       => __( 'Digital', 'wc-simplecirc' ),
				'print_digital' => __( 'Print + Digital', 'wc-simplecirc' ),
			),
		) );

		woocommerce_wp_select( array(
			'id'          => '_simplecirc_duration',
			'label'       => __( 'Subscription duration', 'wc-simplecirc' ),
			'description' => __( 'How many issues this subscription covers. 12 issues = 1 year, 3 issues = 3 months.', 'wc-simplecirc' ),
			'desc_tip'    => true,
			'options'     => array(
				'12' => __( '12 issues (1 year)', 'wc-simplecirc' ),
				'3'  => __( '3 issues (3 months)', 'wc-simplecirc' ),
			),
		) );

		echo '</div>';
	}

	/**
	 * Save the product fields.
	 */
	public function save_product_fields( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		$valid_types = array( '', 'print', 'digital', 'print_digital' );
		$type = isset( $_POST['_simplecirc_type'] ) ? sanitize_text_field( $_POST['_simplecirc_type'] ) : '';
		if ( ! in_array( $type, $valid_types, true ) ) {
			$type = '';
		}
		$product->update_meta_data( '_simplecirc_type', $type );

		// Keep _simplecirc_enabled in sync for backwards compatibility
		$product->update_meta_data( '_simplecirc_enabled', ! empty( $type ) ? 'yes' : 'no' );

		$valid_durations = array( '12', '3' );
		$duration = isset( $_POST['_simplecirc_duration'] ) ? sanitize_text_field( $_POST['_simplecirc_duration'] ) : '12';
		if ( ! in_array( $duration, $valid_durations, true ) ) {
			$duration = '12';
		}
		$product->update_meta_data( '_simplecirc_duration', $duration );

		$product->save_meta_data();
	}

	// -------------------------------------------------------------------------
	// Order page: show SimpleCirc account ID if synced
	// -------------------------------------------------------------------------

	public function render_order_simplecirc_info( $order ) {
		$synced     = get_post_meta( $order->get_id(), '_simplecirc_synced', true );
		$account_id = get_post_meta( $order->get_id(), '_simplecirc_account_id', true );
		$auto_renew = get_post_meta( $order->get_id(), '_simplecirc_auto_renew', true );

		if ( $synced && $account_id ) {
			$renew_label = ( $auto_renew === '' || (int) $auto_renew === 1 )
				? '<span style="color:green;">&#10003; On</span>'
				: '<span style="color:#999;">&#10007; Off</span>';

			echo '<div class="simplecirc-order-info" style="margin-top:10px;padding:8px 12px;background:#f0f6ff;border-left:4px solid #2271b1;">';
			echo '<strong>' . esc_html__( 'SimpleCirc', 'wc-simplecirc' ) . ':</strong> ';
			echo esc_html__( 'Synced — Account ID:', 'wc-simplecirc' ) . ' <code>' . esc_html( $account_id ) . '</code>';
			echo ' &nbsp;|&nbsp; ' . esc_html__( 'Auto-renew:', 'wc-simplecirc' ) . ' ' . $renew_label;
			echo '</div>';
		}
	}

	// -------------------------------------------------------------------------
	// Manual sync order action
	// -------------------------------------------------------------------------

	public function add_order_action( $actions ) {
		$actions['simplecirc_sync'] = __( 'Sync to SimpleCirc', 'wc-simplecirc' );
		return $actions;
	}

	public function manual_sync_action( $order ) {
		// Reset synced flag so the handler will process it again.
		delete_post_meta( $order->get_id(), '_simplecirc_synced' );
		delete_post_meta( $order->get_id(), '_simplecirc_account_id' );

		$handler = new SimpleCirc_Order_Handler();
		$handler->handle_completed_order( $order->get_id() );
	}
}
