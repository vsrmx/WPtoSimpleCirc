<?php
/**
 * WooCommerce Block Checkout Integration
 *
 * Registers the SimpleCirc auto-renew checkbox with the WooCommerce
 * block-based checkout via the StoreAPI extension schema, and saves
 * the customer's choice to order meta on checkout.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_Block_Checkout {

	const NAMESPACE = 'wc-simplecirc';

	public function __construct() {
		// Register the StoreAPI schema extension so WC accepts our data
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_extension' ) );

		// Enqueue the block checkout JS
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_scripts' ) );

		// Save extension data to order meta when block checkout completes
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'save_auto_renew' ), 10, 2 );
	}

	/**
	 * Register the extension schema with the WooCommerce StoreAPI.
	 * This tells WC to accept and validate our namespace + fields.
	 */
	public function register_extension() {
		if ( ! class_exists( '\Automattic\WooCommerce\StoreApi\StoreApi' ) ) {
			return;
		}

		\Automattic\WooCommerce\StoreApi\StoreApi::container()
			->get( \Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema::class )
			->register_endpoint_data( array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'schema_callback' => function() {
					return array(
						'auto_renew' => array(
							'description' => __( 'Whether the subscription should auto-renew.', 'wc-simplecirc' ),
							'type'        => 'integer',
							'context'     => array( 'view', 'edit' ),
							'enum'        => array( 0, 1 ),
						),
					);
				},
				'sanitize_callback' => function( $fields ) {
					return array(
						'auto_renew' => isset( $fields['auto_renew'] ) ? (int) $fields['auto_renew'] : 1,
					);
				},
			) );
	}

	/**
	 * Enqueue the block checkout JS only on the frontend checkout page.
	 */
	public function enqueue_scripts() {
		// Only load on frontend, not in the editor or admin
		if ( is_admin() ) {
			return;
		}

		// Only enqueue if the checkout block is present on this page
		if ( ! has_block( 'woocommerce/checkout' ) ) {
			return;
		}

		// Only enqueue if the cart contains a SimpleCirc product
		if ( ! $this->cart_has_simplecirc_product() ) {
			return;
		}

		wp_enqueue_script(
			'wc-simplecirc-block-checkout',
			WC_SIMPLECIRC_URL . 'assets/block-checkout.js',
			array( 'wp-element', 'wp-plugins', 'wc-blocks-checkout' ),
			WC_SIMPLECIRC_VERSION,
			true
		);
	}

	/**
	 * Save the auto_renew value from the block checkout extension data
	 * to order meta so the order handler can read it at sync time.
	 *
	 * @param \WC_Order        $order
	 * @param \WP_REST_Request $request
	 */
	public function save_auto_renew( $order, $request ) {
		$extensions = $request->get_param( 'extensions' );

		if ( ! isset( $extensions[ self::NAMESPACE ]['auto_renew'] ) ) {
			// Default to on if not present
			$order->update_meta_data( '_simplecirc_auto_renew', 1 );
			$order->save_meta_data();
			return;
		}

		$auto_renew = (int) $extensions[ self::NAMESPACE ]['auto_renew'];
		$order->update_meta_data( '_simplecirc_auto_renew', $auto_renew );
		$order->save_meta_data();
	}

	/**
	 * Check whether the current cart contains at least one SimpleCirc product.
	 */
	private function cart_has_simplecirc_product() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
			if ( ! $product ) {
				continue;
			}
			if ( $product->get_meta( '_simplecirc_type' ) || $product->get_meta( '_simplecirc_enabled' ) === 'yes' ) {
				return true;
			}
		}

		return false;
	}
}
