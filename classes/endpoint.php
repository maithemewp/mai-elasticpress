<?php

// Prevent direct file access.
defined( 'ABSPATH' ) || die;

use ElasticPress\Elasticsearch;
use ElasticPress\Features;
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
	 * Checks the request body, then sends it to the post index's _search
	 * endpoint through ElasticPress, so the request uses ElasticPress's host,
	 * auth headers, and filters. Returns the full Elasticsearch search response.
	 *
	 * This route is public and the request carries the site's credentials, so
	 * only the parts of a query that ElasticPress Autosuggest sends get through.
	 * See build_body().
	 *
	 * @since 0.8.0
	 *
	 * @param WP_REST_Request $data
	 *
	 * @return array|WP_Error
	 */
	function callback( WP_REST_Request $data ) {
		$body = $this->build_body( $data->get_body() );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$path = Indexables::factory()->get( 'post' )->get_index_name() . '/_search';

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

		return $this->trim_response( $result );
	}

	/**
	 * Trims the search response to what the autosuggest scripts read.
	 *
	 * The scripts check `_shards.successful` and read `hits.hits[]._source`.
	 * Each hit keeps `_id`, `_score`, and `_source`, so values from `sort`,
	 * `fields`, `highlight`, and the like never reach the caller.
	 *
	 * @since TBD
	 *
	 * @param array $result The decoded Elasticsearch response.
	 *
	 * @return array
	 */
	function trim_response( array $result ): array {
		$hits = [];

		foreach ( (array) ( $result['hits']['hits'] ?? [] ) as $hit ) {
			$hits[] = array_intersect_key( (array) $hit, array_flip( [ '_id', '_score', '_source' ] ) );
		}

		$trimmed = array_intersect_key( $result, array_flip( [ 'took', 'timed_out', '_shards' ] ) );

		$trimmed['hits'] = [
			'total'     => $result['hits']['total'] ?? 0,
			'max_score' => $result['hits']['max_score'] ?? null,
			'hits'      => $hits,
		];

		return $trimmed;
	}

	/**
	 * Gets the rules for what a request may ask for.
	 *
	 * ElasticPress Autosuggest sends `from`, `size`, `post_filter`, `query`, and
	 * `sort`, and its size is the site's posts per page setting. It sorts by
	 * `_score`, or by `post_date` when a site orders by date. Its script
	 * reads `post_title`, `permalink`, and `terms.ep_custom_result` from each
	 * hit, and this plugin's script also reads `post_date` and `thumbnail`.
	 *
	 * @since TBD
	 *
	 * @return array
	 */
	function get_rules(): array {
		$rules = [
			'keys'     => [ 'from', 'size', 'post_filter', 'query', 'sort' ],
			'max_size' => max( 20, (int) get_option( 'posts_per_page' ) ),
			'source'   => [ 'post_title', 'permalink', 'post_date', 'thumbnail', 'terms.ep_custom_result' ],
			'sort'     => [ '_score', 'post_date' ],
		];

		/**
		 * Filters what the public autosuggest route lets a request ask for.
		 *
		 * @since TBD
		 *
		 * @param array $rules {
		 *     @type string[] $keys     Top-level request keys to keep. Everything else is dropped.
		 *     @type int      $max_size Most hits a request can get, counting `from`.
		 *     @type string[] $source   Fields returned for each hit.
		 *     @type string[] $sort     Fields a request may sort on. Other sort entries are dropped.
		 * }
		 */
		$rules = (array) apply_filters( 'maiep_autosuggest_rules', $rules );

		return [
			'keys'     => array_values( array_map( 'strval', (array) ( $rules['keys'] ?? [] ) ) ),
			'max_size' => max( 0, (int) ( $rules['max_size'] ?? 20 ) ),
			'source'   => array_values( array_map( 'strval', (array) ( $rules['source'] ?? [] ) ) ),
			'sort'     => array_values( array_map( 'strval', (array) ( $rules['sort'] ?? [] ) ) ),
		];
	}

	/**
	 * Builds the request body sent to Elasticsearch.
	 *
	 * Refuses a body that is not a JSON object, or that uses scripts or reads
	 * from other indexes anywhere in it. Drops top-level keys that are not in
	 * the rules, caps `size` and `from`, sets `_source` to the allowed fields,
	 * and wraps the query so it only matches published, searchable posts
	 * without a password.
	 *
	 * The body is decoded to objects, not arrays, so empty objects like
	 * `"match_all":{}` are sent back as `{}` and not `[]`.
	 *
	 * @since TBD
	 *
	 * @param string $raw The raw request body.
	 *
	 * @return string|WP_Error
	 */
	function build_body( string $raw ) {
		$request = json_decode( $raw, false, 64 );

		if ( ! $request instanceof stdClass ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_invalid', __( 'The request body must be a JSON object.', 'mai-elasticpress' ), [ 'status' => 400 ] );
		}

		$rules = $this->get_rules();
		$body  = new stdClass();

		foreach ( $rules['keys'] as $key ) {
			if ( property_exists( $request, $key ) ) {
				$body->$key = $request->$key;
			}
		}

		foreach ( [ 'query', 'post_filter' ] as $key ) {
			if ( property_exists( $body, $key ) && ! $body->$key instanceof stdClass ) {
				return new WP_Error( 'mai_elasticpress_autosuggest_invalid', __( 'The request body is not a valid search.', 'mai-elasticpress' ), [ 'status' => 400 ] );
			}
		}

		if ( $this->has_forbidden_key( $body ) ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_forbidden', __( 'The request uses a search feature this route does not allow.', 'mai-elasticpress' ), [ 'status' => 400 ] );
		}

		$size       = property_exists( $body, 'size' ) && is_numeric( $body->size ) ? (int) $body->size : 10;
		$from       = property_exists( $body, 'from' ) && is_numeric( $body->from ) ? (int) $body->from : 0;
		$body->size = min( max( 0, $size ), $rules['max_size'] );
		$body->from = min( max( 0, $from ), $rules['max_size'] - $body->size );

		if ( property_exists( $body, 'sort' ) ) {
			$sort = $this->filter_sort( $body->sort, $rules['sort'] );

			if ( $sort ) {
				$body->sort = $sort;
			} else {
				unset( $body->sort );
			}
		}

		$body->_source = $rules['source'];

		$body->query = (object) [
			'bool' => (object) [
				'must'     => [ $body->query ?? (object) [ 'match_all' => new stdClass() ] ],
				'filter'   => [
					(object) [ 'terms' => (object) [ 'post_status' => $this->get_post_statuses() ] ],
					(object) [ 'terms' => (object) [ 'post_type.raw' => $this->get_post_types() ] ],
				],
				'must_not' => [
					(object) [ 'exists' => (object) [ 'field' => 'post_password' ] ],
				],
			],
		];

		return wp_json_encode( $body, JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Keeps only the sort entries on allowed fields.
	 *
	 * Each hit's `sort` values echo the sorted field, so sorting on any other
	 * field would show values that `_source` leaves out.
	 *
	 * @since TBD
	 *
	 * @param mixed    $sort    Decoded `sort` value: a field name, an object, or a list of either.
	 * @param string[] $allowed Fields that may be sorted on.
	 *
	 * @return array
	 */
	function filter_sort( $sort, array $allowed ): array {
		$kept = [];

		foreach ( is_array( $sort ) ? $sort : [ $sort ] as $entry ) {
			if ( is_string( $entry ) ) {
				$field = $entry;
			} elseif ( $entry instanceof stdClass && 1 === count( get_object_vars( $entry ) ) ) {
				$field = (string) array_key_first( get_object_vars( $entry ) );
			} else {
				continue;
			}

			if ( in_array( $field, $allowed, true ) ) {
				$kept[] = $entry;
			}
		}

		return $kept;
	}

	/**
	 * Checks a decoded request for keys this route never allows.
	 *
	 * Blocks scripts (any key starting with `script` or `_script`), the
	 * `wrapper` query that hides a query inside base64, `inner_hits`, which
	 * returns fields outside `_source`, and `index` or `_index`, which let a
	 * query read documents from other indexes.
	 *
	 * @since TBD
	 *
	 * @param mixed $value Decoded JSON value.
	 *
	 * @return bool
	 */
	function has_forbidden_key( $value ): bool {
		if ( ! is_array( $value ) && ! $value instanceof stdClass ) {
			return false;
		}

		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) ) {
				$name = strtolower( $key );

				if ( preg_match( '/^_?script/', $name ) || in_array( $name, [ 'wrapper', 'inner_hits', 'index', '_index' ], true ) ) {
					return true;
				}
			}

			if ( $this->has_forbidden_key( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Gets the post statuses autosuggest may return.
	 *
	 * Matches what ElasticPress Autosuggest itself asks for.
	 *
	 * @since TBD
	 *
	 * @return string[]
	 */
	function get_post_statuses(): array {
		$statuses = get_post_stati(
			[
				'public'              => true,
				'exclude_from_search' => false,
			]
		);

		/** This filter is documented in ElasticPress's Autosuggest feature. */
		return array_values( (array) apply_filters( 'ep_term_suggest_post_status', array_values( $statuses ) ) );
	}

	/**
	 * Gets the post types autosuggest may return.
	 *
	 * Matches what ElasticPress Autosuggest itself asks for: the search
	 * feature's searchable post types.
	 *
	 * @since TBD
	 *
	 * @return string[]
	 */
	function get_post_types(): array {
		$search     = Features::factory()->get_registered_feature( 'search' );
		$post_types = $search ? $search->get_searchable_post_types() : get_post_types( [ 'exclude_from_search' => false ] );

		unset( $post_types['attachment'] );

		/** This filter is documented in ElasticPress's Autosuggest feature. */
		return array_values( (array) apply_filters( 'ep_term_suggest_post_type', array_values( $post_types ) ) );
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
