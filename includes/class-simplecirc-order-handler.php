<?php
/**
 * WooCommerce Order Handler
 *
 * Listens for completed orders that contain a SimpleCirc-linked product,
 * then creates the subscriber + subscription in SimpleCirc.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_Order_Handler {

	public function __construct() {
		// Fire when an order transitions to "processing" (payment confirmed)
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_completed_order' ), 10, 1 );

		// Auto-renew opt-out checkbox on checkout
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_auto_renew_checkbox' ) );
		add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'save_auto_renew_preference' ) );
	}

	/**
	 * Main handler — called when an order is completed.
	 */
	public function handle_completed_order( $order_id ) {
		// Avoid processing the same order twice (both hooks can fire).
		if ( get_post_meta( $order_id, '_simplecirc_synced', true ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$publication_id = get_option( 'simplecirc_publication_id', '' );

		if ( empty( $publication_id ) ) {
			$this->log( "Order #{$order_id}: SimpleCirc publication ID is not configured. Skipping." );
			return;
		}

		// Check whether any item in this order is mapped to SimpleCirc.
		$simplecirc_items = $this->get_simplecirc_items( $order );

		if ( empty( $simplecirc_items ) ) {
			// Nothing to sync for this order.
			return;
		}

		$api = new SimpleCirc_API();

		// ------------------------------------------------------------------
		// 1. Find or create the subscriber
		// ------------------------------------------------------------------
		$email      = $order->get_billing_email();
		$first_name = $order->get_billing_first_name();
		$last_name  = $order->get_billing_last_name();
		$company    = $order->get_billing_company();
		$address_1  = $order->get_billing_address_1();
		$address_2  = $order->get_billing_address_2();
		$city       = $order->get_billing_city();
		$state      = $order->get_billing_state();
		$postcode   = $order->get_billing_postcode();
		$country    = $this->get_country_name( $order->get_billing_country() );

		$existing = $api->get_subscriber_by_email( $email );

		if ( is_wp_error( $existing ) ) {
			$this->log( "Order #{$order_id}: Error looking up subscriber – " . $existing->get_error_message() );
			$this->schedule_retry( $order_id );
			return;
		}

		if ( $existing ) {
			$account_id = $existing['account_id'];
			$this->log( "Order #{$order_id}: Found existing SimpleCirc subscriber {$account_id} for {$email}." );
		} else {
			// Create a brand-new subscriber.
			$subscriber_data = array(
				'name'      => trim( $first_name . ' ' . $last_name ),
				'email'     => $email,
				'company'   => $company,
				'address_1' => $address_1,
				'address_2' => $address_2,
				'city'      => $city,
				'state'     => $state,
				'zipcode'   => $postcode,
				'country'   => $country,
			);

			$result = $api->create_subscriber( $subscriber_data );

			if ( is_wp_error( $result ) ) {
				$this->log( "Order #{$order_id}: Error creating subscriber – " . $result->get_error_message() );
				$this->schedule_retry( $order_id );
				return;
			}

			$account_id = $result['subscriber']['account_id'];
			$this->log( "Order #{$order_id}: Created SimpleCirc subscriber {$account_id} for {$email}." );
		}

		// ------------------------------------------------------------------
		// 2. Create a subscription for each qualifying item
		// ------------------------------------------------------------------

		// Read the customer's auto-renew preference saved at checkout.
		// Default is on (1); only off if they explicitly unchecked the box.
		$auto_renew = (int) get_post_meta( $order_id, '_simplecirc_auto_renew', true );
		if ( get_post_meta( $order_id, '_simplecirc_auto_renew', true ) === '' ) {
			$auto_renew = 1; // Default on for orders placed before this feature existed
		}

		foreach ( $simplecirc_items as $item ) {
			$amount_paid       = (float) $item['total'];
			$amount_due        = (float) $item['subtotal'];
			$tax_amount        = (float) $item['tax'];
			$promo_code        = $this->get_order_coupon( $order );
			$postage_id        = $this->get_postage_id( $item['type'], $order->get_billing_country() );
			$issues_purchased  = (int) $item['issues'];

			$subscription_data = array(
				'publication_id'   => $publication_id,
				'issues_purchased' => $issues_purchased,
				'copies'           => 1,
				'postage_id'       => $postage_id,
				'promo_code'       => $promo_code,
				'amount_paid'      => $amount_paid,
				'amount_due'       => $amount_due,
				'tax_amount'       => $tax_amount,
				'currency'         => get_woocommerce_currency(),
				'auto_renew'       => $auto_renew,
			);

			$sub_result = $api->create_subscription( $account_id, $subscription_data );

			if ( is_wp_error( $sub_result ) ) {
				$this->log( "Order #{$order_id}: Error creating subscription for item '{$item['name']}' – " . $sub_result->get_error_message() );
				$this->schedule_retry( $order_id );
				return;
			}

			$this->log( "Order #{$order_id}: Subscription created/renewed in SimpleCirc for item '{$item['name']}' ({$issues_purchased} issues, auto_renew={$auto_renew})." );
		}

		// ------------------------------------------------------------------
		// 3. Mark as synced & store the account ID for reference
		// ------------------------------------------------------------------
		update_post_meta( $order_id, '_simplecirc_synced', true );
		update_post_meta( $order_id, '_simplecirc_account_id', $account_id );

		// Add a private order note.
		$auto_renew_label = $auto_renew ? __( 'auto-renew ON', 'wc-simplecirc' ) : __( 'auto-renew OFF', 'wc-simplecirc' );
		$order->add_order_note(
			sprintf(
				__( 'SimpleCirc: subscriber synced (account ID: %1$s, %2$s).', 'wc-simplecirc' ),
				$account_id,
				$auto_renew_label
			),
			false,
			true
		);
	}

	// -------------------------------------------------------------------------
	// Auto-renew checkout field
	// -------------------------------------------------------------------------

	/**
	 * Render the auto-renew opt-out checkbox just above the Place Order button.
	 * Only shown when the cart contains at least one SimpleCirc product.
	 */
	public function render_auto_renew_checkbox() {
		if ( ! $this->cart_has_simplecirc_product() ) {
			return;
		}
		?>
		<div class="simplecirc-auto-renew" style="margin-bottom:15px;">
			<label for="simplecirc_auto_renew">
				<input type="checkbox" id="simplecirc_auto_renew" name="simplecirc_auto_renew" value="1" checked="checked" />
				<?php esc_html_e( 'Automatically renew my subscription', 'wc-simplecirc' ); ?>
			</label>
			<p class="description" style="margin:4px 0 0 22px;font-size:0.85em;color:#666;">
				<?php esc_html_e( 'Your subscription will be renewed automatically when it expires. You can cancel at any time.', 'wc-simplecirc' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save the auto-renew preference to order meta at checkout.
	 * 1 = auto-renew on (default), 0 = customer opted out.
	 */
	public function save_auto_renew_preference( $order_id ) {
		$auto_renew = isset( $_POST['simplecirc_auto_renew'] ) ? 1 : 0;
		update_post_meta( $order_id, '_simplecirc_auto_renew', $auto_renew );
	}

	/**
	 * Check whether the current cart contains at least one SimpleCirc product.
	 */
	private function cart_has_simplecirc_product() {
		if ( ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product = $cart_item['data'];
			if ( ! $product ) {
				continue;
			}
			$type = $product->get_meta( '_simplecirc_type' );
			if ( ! empty( $type ) ) {
				return true;
			}
			// Legacy fallback
			if ( $product->get_meta( '_simplecirc_enabled' ) === 'yes' ) {
				return true;
			}
		}
		return false;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Return the order items that are mapped to SimpleCirc.
	 * A product is a SimpleCirc subscription when "_simplecirc_type" is set to
	 * print, digital, or print_digital.
	 * Issue count is read from "_simplecirc_duration" (12 or 3).
	 */
	private function get_simplecirc_items( $order ) {
		$items = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			$product = $item->get_product();
			if ( ! $product ) {
				continue;
			}

			$type = $product->get_meta( '_simplecirc_type' );
			if ( empty( $type ) ) {
				// Fall back to legacy _simplecirc_enabled flag
				if ( $product->get_meta( '_simplecirc_enabled' ) !== 'yes' ) {
					continue;
				}
				$type = 'print'; // Sensible default for legacy products
			}

			// Duration: 12 issues (1 year) or 3 issues (3 months). Default 12.
			$duration = (int) $product->get_meta( '_simplecirc_duration' );
			if ( ! in_array( $duration, array( 3, 12 ), true ) ) {
				$duration = 12;
			}

			$items[] = array(
				'name'     => $item->get_name(),
				'type'     => $type,
				'issues'   => $duration,
				'total'    => $item->get_total(),
				'subtotal' => $item->get_subtotal(),
				'tax'      => $item->get_total_tax(),
			);
		}

		return $items;
	}

	/**
	 * Resolve the correct postage ID for a given subscription type and billing country.
	 *
	 * For UK and EU stores there is one set of postage IDs.
	 * For the USA/Canada/RoW store, US and CA use the uscan postage IDs;
	 * every other country uses the standard (Rest of World) postage IDs.
	 */
	private function get_postage_id( $type, $billing_country = '' ) {
		$region = get_option( 'simplecirc_region', 'us_can_row' );

		// On the USA/Canada/RoW store, split by country.
		if ( $region === 'us_can_row' ) {
			$us_can_countries = array( 'US', 'CA' );
			if ( in_array( strtoupper( $billing_country ), $us_can_countries, true ) ) {
				$map = array(
					'print'         => get_option( 'simplecirc_postage_uscan_print', '' ),
					'digital'       => get_option( 'simplecirc_postage_uscan_digital', '' ),
					'print_digital' => get_option( 'simplecirc_postage_uscan_print_digital', '' ),
				);
			} else {
				// Rest of World
				$map = array(
					'print'         => get_option( 'simplecirc_postage_print', '' ),
					'digital'       => get_option( 'simplecirc_postage_digital', '' ),
					'print_digital' => get_option( 'simplecirc_postage_print_digital', '' ),
				);
			}
		} else {
			// UK or EU — single set of postage IDs.
			$map = array(
				'print'         => get_option( 'simplecirc_postage_print', '' ),
				'digital'       => get_option( 'simplecirc_postage_digital', '' ),
				'print_digital' => get_option( 'simplecirc_postage_print_digital', '' ),
			);
		}

		return isset( $map[ $type ] ) ? $map[ $type ] : $map['print'];
	}

	/**
	 * Get the first coupon code used in the order (if any).
	 */
	private function get_order_coupon( $order ) {
		$coupons = $order->get_coupon_codes();
		return ! empty( $coupons ) ? strtoupper( $coupons[0] ) : '';
	}

	/**
	 * Convert a two-letter ISO country code to a full country name.
	 * Falls back to the code itself if WooCommerce can't resolve it.
	 */
	private function get_country_name( $code ) {
		$countries = WC()->countries ? WC()->countries->get_countries() : array();
		return isset( $countries[ $code ] ) ? $countries[ $code ] : $code;
	}

	/**
	 * Schedule a single retry attempt after 5 minutes if the API call failed.
	 */
	private function schedule_retry( $order_id ) {
		if ( ! wp_next_scheduled( 'simplecirc_retry_order', array( $order_id ) ) ) {
			wp_schedule_single_event( time() + 300, 'simplecirc_retry_order', array( $order_id ) );
			$this->log( "Order #{$order_id}: Retry scheduled in 5 minutes." );
		}
	}

	/**
	 * Write a message to the WooCommerce log.
	 */
	private function log( $message ) {
		$logger = wc_get_logger();
		$logger->info( $message, array( 'source' => 'simplecirc' ) );
	}
}

// Retry hook (called by WP-Cron).
add_action( 'simplecirc_retry_order', function( $order_id ) {
	$handler = new SimpleCirc_Order_Handler();
	$handler->handle_completed_order( $order_id );
} );
