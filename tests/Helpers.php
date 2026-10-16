<?php
/**
 * Test helpers. Loads the endpoint class without WordPress or ElasticPress.
 */

use Brain\Monkey\Functions;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Just enough of WP_Error for the endpoint's return values.
	 */
	class WP_Error {
		public function __construct( public string $code = '', public string $message = '', public $data = '' ) {}

		public function get_error_code(): string {
			return $this->code;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

require_once dirname( __DIR__ ) . '/classes/endpoint.php';

/**
 * Stubs the WordPress functions the pure endpoint methods call.
 */
function maiep_stub_wp_helpers(): void {
	Functions\when( '__' )->returnArg( 1 );
	Functions\when( 'esc_html' )->returnArg( 1 );
	Functions\when( 'apply_filters' )->returnArg( 2 );
	Functions\when( 'get_option' )->justReturn( 10 );
	Functions\when( 'is_wp_error' )->alias( fn ( $thing ) => $thing instanceof WP_Error );
	Functions\when( 'wp_json_encode' )->alias( fn ( $data, $options = 0, $depth = 512 ) => json_encode( $data, $options, $depth ) );
	Functions\when( '_doing_it_wrong' )->justReturn( null );
}

/**
 * Builds an endpoint that skips its hooks and uses fixed post types and statuses.
 */
function maiep_endpoint( array $post_types = [ 'post', 'page' ], array $statuses = [ 'publish' ] ): Mai_Elasticpress_Autosuggest_Endpoint {
	return new class( $post_types, $statuses ) extends Mai_Elasticpress_Autosuggest_Endpoint {
		public function __construct( private array $types, private array $stati ) {}

		function get_post_types(): array {
			return $this->types;
		}

		function get_post_statuses(): array {
			return $this->stati;
		}
	};
}

/**
 * Runs build_body() and decodes the result to arrays, or returns the WP_Error.
 */
function maiep_build( string $raw, ?Mai_Elasticpress_Autosuggest_Endpoint $endpoint = null ) {
	$body = ( $endpoint ?? maiep_endpoint() )->build_body( $raw );

	return $body instanceof WP_Error ? $body : json_decode( $body, true );
}
