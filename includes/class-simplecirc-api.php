<?php
/**
 * SimpleCirc API Wrapper
 *
 * Handles all HTTP communication with the SimpleCirc API v1.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SimpleCirc_API {

	const API_BASE = 'https://simplecirc.com/api/v1.2/';

	private $api_token;

	public function __construct( $api_token = null ) {
		$this->api_token = $api_token ?: get_option( 'simplecirc_api_token', '' );
	}

	// -------------------------------------------------------------------------
	// Subscribers
	// -------------------------------------------------------------------------

	/**
	 * Look up a subscriber by email address.
	 *
	 * Returns the subscriber array on success, or null if not found.
	 */
	public function get_subscriber_by_email( $email ) {
		$response = $this->request( 'GET', 'subscribers', array( 'email' => rawurlencode( $email ), 'limit' => 1 ) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$subscribers = isset( $response['subscribers'] ) ? $response['subscribers'] : array();

		foreach ( $subscribers as $subscriber ) {
			if ( strtolower( $subscriber['email'] ) === strtolower( $email ) ) {
				return $subscriber;
			}
		}

		return null;
	}

	/**
	 * Create a new subscriber.
	 */
	public function create_subscriber( $data ) {
		return $this->request( 'POST', 'subscribers', array(), $data );
	}

	// -------------------------------------------------------------------------
	// Subscriptions
	// -------------------------------------------------------------------------

	/**
	 * Create (or renew) a subscription for a subscriber.
	 * SimpleCirc automatically renews if one already exists.
	 */
	public function create_subscription( $account_id, $data ) {
		return $this->request( 'POST', "subscribers/{$account_id}/subscriptions", array(), $data );
	}

	// -------------------------------------------------------------------------
	// Core HTTP helper
	// -------------------------------------------------------------------------

	/**
	 * Make an authenticated request to the SimpleCirc API.
	 *
	 * @param string $method   HTTP verb (GET|POST).
	 * @param string $endpoint Path relative to API_BASE.
	 * @param array  $query    Query-string parameters (for GET).
	 * @param array  $body     Body data (for POST).
	 *
	 * @return array|WP_Error Decoded JSON array, or WP_Error on failure.
	 */
	private function request( $method, $endpoint, $query = array(), $body = array() ) {
		if ( empty( $this->api_token ) ) {
			return new WP_Error( 'simplecirc_no_token', __( 'SimpleCirc API token is not configured.', 'wc-simplecirc' ) );
		}

		$url = self::API_BASE . ltrim( $endpoint, '/' );

		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->api_token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);

		if ( 'POST' === $method && ! empty( $body ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$raw = wp_remote_request( $url, $args );

		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$code = wp_remote_retrieve_response_code( $raw );
		$body = wp_remote_retrieve_body( $raw );
		$json = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $json['error'] ) ? $json['error'] : "HTTP {$code}: {$body}";
			return new WP_Error( 'simplecirc_api_error', $message, array( 'status' => $code, 'body' => $body ) );
		}

		return $json;
	}
}
