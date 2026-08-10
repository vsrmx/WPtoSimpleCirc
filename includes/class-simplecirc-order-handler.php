<?php
/**
 * WooCommerce Order Handler
 *
 * Listens for orders that move to "processing" and syncs them to SimpleCirc.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_Order_Handler {

	public function __construct() {
		// Fire when an order transitions to "processing" (payment confirmed)
		add_action( 'woocommerce_order_status_processing', array( $this, 'handle_completed_order' ), 10, 1 );
	}

	/**
	 * Main handler — called when an order moves to processing.
	 */
	public function handle_completed_order( $order_id ) {
		// Avoid processing the same order twice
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

		$simplecirc_items = $this->get_simplecirc_items( $order );

		if ( empty( $simplecirc_items ) ) {
			return;
		}

		$api = new SimpleCirc_API();

		// ------------------------------------------------------------------
		// 1. Find or create the subscriber
		// ------------------------------------------------------------------
		$email      = $order->get_billing_email();
		$first_name = $order->get_shipping_first_name() ?: $order->get_billing_first_name();
		$last_name  = $order->get_shipping_last_name()  ?: $order->get_billing_last_name();
		$company    = $order->get_shipping_company()    ?: $order->get_billing_company();
		$address_1  = $order->get_shipping_address_1()  ?: $order->get_billing_address_1();
		$address_2  = $order->get_shipping_address_2()  ?: $order->get_billing_address_2();
		$city       = $order->get_shipping_city()       ?: $order->get_billing_city();
		$state      = $order->get_shipping_state()      ?: $order->get_billing_state();
		$postcode   = $order->get_shipping_postcode()   ?: $order->get_billing_postcode();
		$country    = $this->get_country_name(
			$order->get_shipping_country() ?: $order->get_billing_country()
		);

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
		$meta_value = get_post_meta( $order_id, '_simplecirc_auto_renew', true );
		$auto_renew = ( $meta_value === '' ) ? 1 : (int) $meta_value;

		foreach ( $simplecirc_items as $item ) {
			$amount_paid      = (float) $item['total'];
			$amount_due       = (float) $item['subtotal'];
			$tax_amount       = (float) $item['tax'];
			$promo_code       = $this->get_order_coupon( $order );
			$postage_id       = $this->get_postage_id( $item['type'], $order->get_shipping_country() ?: $order->get_billing_country() );
			$issues_purchased = (int) $item['issues'];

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
		// 3. Mark as synced & store the account ID
		// ------------------------------------------------------------------
		update_post_meta( $order_id, '_simplecirc_synced', true );
		update_post_meta( $order_id, '_simplecirc_account_id', $account_id );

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
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Return order items mapped to SimpleCirc, with type and issue count.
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
				if ( $product->get_meta( '_simplecirc_enabled' ) !== 'yes' ) {
					continue;
				}
				$type = 'print';
			}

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
	 * On the USA/Canada/RoW store, US and CA use uscan IDs; everything else uses RoW.
	 */
	private function get_postage_id( $type, $billing_country = '' ) {
		$region = get_option( 'simplecirc_region', 'us_can_row' );

		if ( $region === 'us_can_row' && in_array( strtoupper( $billing_country ), array( 'US', 'CA' ), true ) ) {
			$map = array(
				'print'         => get_option( 'simplecirc_postage_uscan_print', '' ),
				'digital'       => get_option( 'simplecirc_postage_uscan_digital', '' ),
				'print_digital' => get_option( 'simplecirc_postage_uscan_print_digital', '' ),
			);
		} else {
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
	 */
	private function get_country_name( $code ) {
		$countries = WC()->countries ? WC()->countries->get_countries() : array();
		return isset( $countries[ $code ] ) ? $countries[ $code ] : $code;
	}

	/**
	 * Schedule a single retry attempt after 5 minutes.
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
		if ( get_option( 'simplecirc_logging_enabled', 'yes' ) !== 'yes' ) {
			return;
		}
		$logger = wc_get_logger();
		$logger->info( $message, array( 'source' => 'simplecirc' ) );
	}
}

// Retry hook (called by WP-Cron)
add_action( 'simplecirc_retry_order', function( $order_id ) {
	$handler = new SimpleCirc_Order_Handler();
	$handler->handle_completed_order( $order_id );
} );
