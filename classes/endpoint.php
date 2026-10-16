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
		add_action( 'rest_api_init',                     [ $this, 'register_endpoint' ] );
		add_action( 'wp_print_styles',                   [ $this, 'dequeue' ], 999 );
		add_filter( 'ep_query_logger_allowed_log_types', [ $this, 'add_log_type' ] );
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
	 * auth headers, and filters. Returns the search response trimmed to what
	 * the autosuggest scripts read. See trim_response().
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

		// Never send an empty or non-string body. Elasticsearch would run it as match_all.
		if ( ! is_string( $body ) || '' === $body ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_invalid', __( 'The request body is not a valid search.', 'mai-elasticpress' ), [ 'status' => 400 ] );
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
			$this->debug_log( sprintf( 'Search request failed: %s', $response->get_error_message() ) );

			return new WP_Error( 'mai_elasticpress_autosuggest_unreachable', __( 'The search server could not be reached.', 'mai-elasticpress' ), [ 'status' => 502 ] );
		}

		$code   = (int) wp_remote_retrieve_response_code( $response );
		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code > 299 || ! is_array( $result ) || ! is_array( $result['hits']['hits'] ?? null ) ) {
			$reason = is_array( $result ) ? (string) ( $result['error']['root_cause'][0]['reason'] ?? '' ) : '';

			$this->debug_log( sprintf( 'Search returned HTTP %d%s', $code, '' !== $reason ? ': ' . $reason : ' without search hits' ) );

			return new WP_Error( 'mai_elasticpress_autosuggest_failed', __( 'The search request failed.', 'mai-elasticpress' ), [ 'status' => 400 === $code ? 400 : 502 ] );
		}

		return $this->trim_response( $result );
	}

	/**
	 * Trims the search response to what the autosuggest scripts read.
	 *
	 * The scripts check `_shards.successful` and read `hits.hits[]._source`.
	 * The response keeps `took`, `timed_out`, the `_shards` counts, and `hits`
	 * with `total`, `max_score`, and per hit `_id`, `_score`, and `_source`, so
	 * values from `sort`, `fields`, `highlight`, shard failures, and the like
	 * never reach the caller.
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

		$trimmed = array_intersect_key( $result, array_flip( [ 'took', 'timed_out' ] ) );

		// Shard failure reasons can quote the query or document values, so keep only the counts.
		$trimmed['_shards'] = array_intersect_key( (array) ( $result['_shards'] ?? [] ), array_flip( [ 'total', 'successful', 'skipped', 'failed' ] ) );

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
	 * Refuses (400) a body that is not a JSON object, a `query` or
	 * `post_filter` that is not an object, anything has_forbidden_key() finds,
	 * and a body that cannot be encoded again. Drops top-level keys that are
	 * not in the rules and sort entries on other fields, caps `size` and
	 * `from`, sets `_source` to the allowed fields, and wraps the query so it
	 * only matches published, searchable posts without a password.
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

		$dropped_keys = array_values( array_diff( array_keys( get_object_vars( $request ) ), $rules['keys'] ) );
		$dropped_sort = [];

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
			$sort = $this->filter_sort( $body->sort, $rules['sort'], $dropped_sort );

			if ( $sort ) {
				$body->sort = $sort;
			} else {
				unset( $body->sort );
			}
		}

		$this->notice_dropped( $dropped_keys, $dropped_sort );

		$statuses   = $this->get_post_statuses();
		$post_types = $this->get_post_types();

		if ( ! $statuses || ! $post_types ) {
			$this->debug_log( sprintf( 'No %s to search. Check the ep_term_suggest_post_status and ep_term_suggest_post_type filters.', ! $statuses ? 'post statuses' : 'post types' ) );

			return new WP_Error( 'mai_elasticpress_autosuggest_misconfigured', __( 'Search is not set up on this site.', 'mai-elasticpress' ), [ 'status' => 500 ] );
		}

		$body->_source = $rules['source'];

		$body->query = (object) [
			'bool' => (object) [
				'must'     => [ $body->query ?? (object) [ 'match_all' => new stdClass() ] ],
				'filter'   => [
					(object) [ 'terms' => (object) [ 'post_status' => $statuses ] ],
					(object) [ 'terms' => (object) [ 'post_type.raw' => $post_types ] ],
				],
				'must_not' => [
					(object) [ 'exists' => (object) [ 'field' => 'post_password' ] ],
				],
			],
		];

		$encoded = wp_json_encode( $body, JSON_PRESERVE_ZERO_FRACTION );

		if ( ! is_string( $encoded ) || '' === $encoded ) {
			return new WP_Error( 'mai_elasticpress_autosuggest_invalid', __( 'The request body is not a valid search.', 'mai-elasticpress' ), [ 'status' => 400 ] );
		}

		return $encoded;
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
	 * @param string[] $dropped Filled with the fields of dropped entries.
	 *
	 * @return array
	 */
	function filter_sort( $sort, array $allowed, array &$dropped = [] ): array {
		$kept = [];

		foreach ( is_array( $sort ) ? $sort : [ $sort ] as $entry ) {
			if ( is_string( $entry ) ) {
				$field = $entry;
			} elseif ( $entry instanceof stdClass && 1 === count( get_object_vars( $entry ) ) ) {
				$field = (string) array_key_first( get_object_vars( $entry ) );
			} else {
				$dropped[] = '(invalid entry)';
				continue;
			}

			if ( in_array( $field, $allowed, true ) ) {
				$kept[] = $entry;
			} else {
				$dropped[] = $field;
			}
		}

		return $kept;
	}

	/**
	 * Keys this route refuses anywhere in a request.
	 *
	 * - `wrapper` hides a query inside base64.
	 * - `inner_hits` returns fields outside `_source`.
	 * - `index` and `_index` let a query read documents from other indexes
	 *   (terms lookup, indexed shapes, percolate).
	 * - `more_like_this` and `mlt` can point at any document by `_id`,
	 *   including unpublished ones.
	 * - `regexp`, `wildcard`, `prefix`, `fuzzy`, `query_string`, and
	 *   `simple_query_string` are query types ElasticPress Autosuggest never
	 *   sends. They are costly to run, and good for guessing values letter by
	 *   letter. The `fuzziness` setting Autosuggest uses inside `multi_match`
	 *   is a different key and stays allowed.
	 *
	 * @since TBD
	 *
	 * @var string[]
	 */
	const FORBIDDEN_KEYS = [
		'wrapper',
		'inner_hits',
		'index',
		'_index',
		'more_like_this',
		'mlt',
		'regexp',
		'wildcard',
		'prefix',
		'fuzzy',
		'query_string',
		'simple_query_string',
	];

	/**
	 * Checks a decoded request for keys and values this route never allows.
	 *
	 * Refuses any script: a key that is `script` or has `script` as a whole
	 * word between underscores, such as `script_score`, `_script`, or
	 * `minimum_should_match_script`. Field names like `meta.description`
	 * still pass. Also refuses every key in FORBIDDEN_KEYS, and numbers that
	 * are not finite (like 1e400), which cannot be encoded again.
	 *
	 * @since TBD
	 *
	 * @param mixed $value Decoded JSON value.
	 *
	 * @return bool
	 */
	function has_forbidden_key( $value ): bool {
		if ( is_float( $value ) ) {
			return ! is_finite( $value );
		}

		if ( ! is_array( $value ) && ! $value instanceof stdClass ) {
			return false;
		}

		foreach ( $value as $key => $child ) {
			if ( is_string( $key ) ) {
				$name = strtolower( $key );

				if ( preg_match( '/(^|_)script(_|$)/', $name ) || in_array( $name, self::FORBIDDEN_KEYS, true ) ) {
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

		/** This filter is documented in elasticpress/includes/classes/Feature/Autosuggest/Autosuggest.php */
		return array_values( (array) apply_filters( 'ep_term_suggest_post_status', array_values( $statuses ) ) );
	}

	/**
	 * Gets the post types autosuggest may return.
	 *
	 * Matches what ElasticPress Autosuggest itself asks for: the search
	 * feature's searchable post types (which leave out attachments unless a
	 * feature like Documents adds them back), then `ep_term_suggest_post_type`.
	 *
	 * @since TBD
	 *
	 * @return string[]
	 */
	function get_post_types(): array {
		$search     = Features::factory()->get_registered_feature( 'search' );
		$post_types = $search ? (array) $search->get_searchable_post_types() : [];

		/** This filter is documented in elasticpress/includes/classes/Feature/Autosuggest/Autosuggest.php */
		return array_values( (array) apply_filters( 'ep_term_suggest_post_type', array_values( $post_types ) ) );
	}

	/**
	 * Lets ElasticPress's query log record failed autosuggest requests.
	 *
	 * Requests use the `mai_autosuggest` type, which ElasticPress does not log
	 * by default. Only outages are logged, so junk sent to this public route
	 * does not fill the log. See should_log_request().
	 *
	 * @since TBD
	 *
	 * @param array $types Callables indexed by request type.
	 *
	 * @return array
	 */
	function add_log_type( $types ) {
		$types                    = (array) $types;
		$types['mai_autosuggest'] = [ $this, 'should_log_request' ];

		return $types;
	}

	/**
	 * Checks whether ElasticPress should log an autosuggest request.
	 *
	 * Logs requests that never got a response, server errors, and the codes
	 * that point at a setup problem: 401, 403, 404, and 429. A 400 is usually
	 * a bad query from the caller, so it is not logged.
	 *
	 * @since TBD
	 *
	 * @param array $query The request ElasticPress passes to its query logger.
	 *
	 * @return bool
	 */
	function should_log_request( $query ): bool {
		$request = $query['request'] ?? null;

		if ( is_wp_error( $request ) ) {
			return true;
		}

		$code = (int) wp_remote_retrieve_response_code( $request );

		return $code >= 500 || in_array( $code, [ 401, 403, 404, 429 ], true );
	}

	/**
	 * Warns developers once per request when parts of a request were dropped.
	 *
	 * Only runs when WP_DEBUG is on.
	 *
	 * @since TBD
	 *
	 * @param string[] $keys Dropped top-level keys.
	 * @param string[] $sort Dropped sort fields.
	 *
	 * @return void
	 */
	function notice_dropped( array $keys, array $sort ): void {
		static $done = false;

		if ( $done || ( ! $keys && ! $sort ) || ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$done  = true;
		$parts = [];

		if ( $keys ) {
			$parts[] = sprintf( 'Dropped request keys: %s.', implode( ', ', $keys ) );
		}

		if ( $sort ) {
			$parts[] = sprintf( 'Dropped sort fields: %s.', implode( ', ', $sort ) );
		}

		$parts[] = 'Change what the autosuggest route allows with the maiep_autosuggest_rules filter.';

		_doing_it_wrong( __METHOD__, esc_html( implode( ' ', $parts ) ), '' );
	}

	/**
	 * Writes a line to the debug log when WP_DEBUG_LOG is on.
	 *
	 * @since TBD
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	function debug_log( string $message ): void {
		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'Mai Elasticpress autosuggest: ' . $message );
		}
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
