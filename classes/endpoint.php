<?php

// Prevent direct file access.
defined( 'ABSPATH' ) || die;

use ElasticPress\Elasticsearch;
use ElasticPress\Indexables;

/**
 * Setup the class.
 *
 * Original code from:
 * @link https://github.com/grossherr/elasticpress-autosuggest-endpoint/
 * @link https://gist.github.com/tamara-m/6b8bdb61aa9cf9b2a59a63ffa9e0d4f7
 */
class Mai_Elasticpress_Autosuggest_Endpoint {

	/**
	 * Construct the class.
	 */
	function __construct() {
		$this->hooks();
	}

	/**
	 * Add hooks.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	function hooks() {
		add_action( 'rest_api_init',   [ $this, 'register_endpoint' ] );
		add_action( 'wp_print_styles', [ $this, 'dequeue' ], 999 );
	}

	/**
	 * Register Elasticpress Autosuggest Endpoint.
	 * You have to specify via Elasticpress settings or `EP_AUTOSUGGEST_ENDPOINT` constant like this:
	 * @link https://yourdomain.com/wp-json/mai-elasticpress/v1/autosuggest/
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	function register_endpoint() {
		register_rest_route( 'mai-elasticpress/v1', '/autosuggest/', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'callback' ],
			'permission_callback' => '__return_true',
		]);
	}

	/**
	 * Elasticpress Autosuggest Endpoint Callback.
	 *
	 * Sends the request body to the post index's _search endpoint through
	 * ElasticPress, so the request uses ElasticPress's host, auth headers, and
	 * filters. Returns the full Elasticsearch search response.
	 *
	 * The raw body is forwarded as is. Decoding and re-encoding it would turn
	 * empty objects like `"match_all":{}` into `[]`, which Elasticsearch rejects.
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $data
	 *
	 * @return array|WP_Error
	 */
	function callback( WP_REST_Request $data ) {
		$path = Indexables::factory()->get( 'post' )->get_index_name() . '/_search';
		$body = $data->get_json_params() ? $data->get_body() : '{}';

		$response = Elasticsearch::factory()->remote_request(
			$path,
			[
				'body'    => $body,
				'method'  => 'POST',
				'headers' => [
					'Content-Type' => 'application/json',
				],
			],
			[],
			'mai_autosuggest'
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_unreachable', __( 'The search server could not be reached.', 'mai-elasticpress' ), [ 'status' => 502 ] );
		}

		$code   = (int) wp_remote_retrieve_response_code( $response );
		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code > 299 || ! is_array( $result ) ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_failed', __( 'The search request failed.', 'mai-elasticpress' ), [ 'status' => 400 === $code ? 400 : 502 ] );
		}

		return $result;
	}

	/**
	 * Dequeue styles.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	function dequeue() {
		wp_dequeue_style( 'elasticpress-autosuggest' );
	}
}
