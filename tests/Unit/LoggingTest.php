<?php

use Brain\Monkey\Functions;

test( 'adds the autosuggest type to the ElasticPress query log', function () {
	$types = maiep_endpoint()->add_log_type( [ 'query' => 'is_string' ] );

	expect( $types )->toHaveKeys( [ 'query', 'mai_autosuggest' ] );
	expect( $types['mai_autosuggest'] )->toBeCallable();
} );

test( 'logs only outages and setup errors', function ( $request, bool $logged ) {
	$request = 'wp_error' === $request ? new WP_Error( 'http_request_failed' ) : $request;

	Functions\when( 'wp_remote_retrieve_response_code' )->alias( fn ( $r ) => $r['response']['code'] ?? '' );

	expect( maiep_endpoint()->should_log_request( [ 'request' => $request ] ) )->toBe( $logged );
} )->with( [
	'no response' => [ 'wp_error', true ],
	'500'         => [ [ 'response' => [ 'code' => 500 ] ], true ],
	'503'         => [ [ 'response' => [ 'code' => 503 ] ], true ],
	'401'         => [ [ 'response' => [ 'code' => 401 ] ], true ],
	'403'         => [ [ 'response' => [ 'code' => 403 ] ], true ],
	'404'         => [ [ 'response' => [ 'code' => 404 ] ], true ],
	'429'         => [ [ 'response' => [ 'code' => 429 ] ], true ],
	'400'         => [ [ 'response' => [ 'code' => 400 ] ], false ],
	'200'         => [ [ 'response' => [ 'code' => 200 ] ], false ],
] );
