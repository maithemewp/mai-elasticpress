<?php

/**
 * Asserts build_body() refused the raw body with a 400.
 */
function maiep_expect_refused( string $raw, string $code = 'mai_elasticpress_autosuggest_forbidden' ): void {
	$result = maiep_build( $raw );

	expect( $result )->toBeInstanceOf( WP_Error::class );
	expect( $result->get_error_code() )->toBe( $code );
	expect( $result->get_error_data() )->toBe( [ 'status' => 400 ] );
}

test( 'refuses scripts anywhere in the query', function ( string $raw ) {
	maiep_expect_refused( $raw );
} )->with( [
	'script query'                 => '{"query":{"bool":{"should":[{"bool":{"filter":[{"script":{"script":"true"}}]}}]}}}',
	'function_score script_score'  => '{"query":{"function_score":{"functions":[{"script_score":{"script":"1"}}]}}}',
	'terms_set script'             => '{"query":{"terms_set":{"tags":{"terms":["a"],"minimum_should_match_script":{"source":"params.num_terms"}}}}}',
	'intervals filter script'      => '{"query":{"intervals":{"t":{"match":{"query":"a","filter":{"script":{"source":"true"}}}}}}}',
	'sort _script'                 => '{"sort":[{"_script":{"type":"number","script":"1"}}]}',
	'upper case key'               => '{"query":{"Script":{"script":"true"}}}',
] );

test( 'refuses keys that read other documents or indexes', function ( string $raw ) {
	maiep_expect_refused( $raw );
} )->with( [
	'nested _index'         => '{"query":{"bool":{"must":[{"terms":{"t":{"_index":"other","id":"1","path":"x"}}}]}}}',
	'terms lookup index'    => '{"query":{"terms":{"t":{"index":"other","id":"1","path":"x"}}}}',
	'wrapper'               => '{"query":{"wrapper":{"query":"eyJtYXRjaF9hbGwiOnt9fQ=="}}}',
	'inner_hits'            => '{"query":{"nested":{"path":"x","query":{"match_all":{}},"inner_hits":{}}}}',
	'more_like_this by _id' => '{"query":{"more_like_this":{"fields":["t"],"like":[{"_id":"1"}]}}}',
	'mlt'                   => '{"query":{"mlt":{"fields":["t"],"like":"x"}}}',
] );

test( 'refuses query types Autosuggest never sends', function ( string $raw ) {
	maiep_expect_refused( $raw );
} )->with( [
	'regexp'              => '{"query":{"regexp":{"t":"a.*"}}}',
	'wildcard'            => '{"query":{"wildcard":{"t":"a*"}}}',
	'prefix'              => '{"query":{"prefix":{"t":"a"}}}',
	'fuzzy'               => '{"query":{"fuzzy":{"t":"a"}}}',
	'query_string'        => '{"query":{"query_string":{"query":"a"}}}',
	'simple_query_string' => '{"query":{"simple_query_string":{"query":"a"}}}',
] );

test( 'allows field names and settings that only contain the banned words', function () {
	$body = maiep_build( '{"query":{"bool":{"must":[{"match":{"meta.description.value":{"query":"a","fuzziness":"auto","prefix_length":1}}}]}}}' );

	expect( $body )->toBeArray();
	expect( $body['query']['bool']['must'][0]['bool']['must'][0]['match'] )->toHaveKey( 'meta.description.value' );
} );

test( 'refuses numbers that are not finite', function ( string $raw ) {
	maiep_expect_refused( $raw );
} )->with( [
	'top-level size' => '{"size":1e400}',
	'nested weight'  => '{"query":{"function_score":{"query":{"match_all":{}},"functions":[{"weight":1e400}]}}}',
	'negative'       => '{"query":{"range":{"n":{"gte":-1e400}}}}',
] );

test( 'refuses bodies that are not a JSON object', function ( string $raw ) {
	maiep_expect_refused( $raw, 'mai_elasticpress_autosuggest_invalid' );
} )->with( [
	'empty'         => '',
	'array'         => '[1,2]',
	'string'        => '"a"',
	'invalid'       => '{"query":',
	'query string'  => '{"query":"a"}',
	'filter number' => '{"post_filter":5}',
] );

test( 'caps size and from', function ( string $raw, int $size, int $from ) {
	$body = maiep_build( $raw );

	expect( $body['size'] )->toBe( $size );
	expect( $body['from'] )->toBe( $from );
} )->with( [
	'huge size'          => [ '{"size":10000}', 20, 0 ],
	'huge size and from' => [ '{"size":10000,"from":500}', 20, 0 ],
	'from past the cap'  => [ '{"size":5,"from":100}', 5, 15 ],
	'negative'           => [ '{"size":-3,"from":-1}', 0, 0 ],
	'missing'            => [ '{}', 10, 0 ],
	'autosuggest size'   => [ '{"size":16,"from":0}', 16, 0 ],
] );

test( 'drops sort entries on fields that are not allowed', function () {
	$body = maiep_build( '{"sort":[{"meta.secret.raw":"asc"},{"post_author.login.raw":{"order":"asc"}},"_score",{"post_date":{"order":"desc"}},["bad"]]}' );

	expect( $body['sort'] )->toBe( [ '_score', [ 'post_date' => [ 'order' => 'desc' ] ] ] );
} );

test( 'removes sort when no entry is allowed', function () {
	expect( maiep_build( '{"sort":{"meta.secret.raw":"asc"}}' ) )->not->toHaveKey( 'sort' );
} );

test( 'drops top-level keys that are not allowed and fixes _source', function () {
	$body = maiep_build( '{"aggs":{"a":{"terms":{"field":"x"}}},"highlight":{},"script_fields":{},"_source":["post_content"],"suggest":{},"query":{"match_all":{}}}' );

	expect( array_keys( $body ) )->toEqualCanonicalizing( [ 'query', 'size', 'from', '_source' ] );
	expect( $body['_source'] )->toBe( [ 'post_title', 'permalink', 'post_date', 'thumbnail', 'terms.ep_custom_result' ] );
} );

test( 'keeps empty objects as objects', function () {
	$raw = ( maiep_endpoint() )->build_body( '{"query":{"match_all":{}},"post_filter":{"bool":{}}}' );

	expect( $raw )->toContain( '"match_all":{}' );
	expect( $raw )->toContain( '"post_filter":{"bool":{}}' );
	expect( $raw )->not->toContain( '[]' );
} );

test( 'wraps the query in the post status, post type, and password filters', function () {
	$body = maiep_build( '{"query":{"match":{"post_title":"a"}}}', maiep_endpoint( [ 'post', 'attachment' ], [ 'publish', 'inherit' ] ) );

	expect( $body['query']['bool'] )->toBe( [
		'must'     => [ [ 'match' => [ 'post_title' => 'a' ] ] ],
		'filter'   => [
			[ 'terms' => [ 'post_status' => [ 'publish', 'inherit' ] ] ],
			[ 'terms' => [ 'post_type.raw' => [ 'post', 'attachment' ] ] ],
		],
		'must_not' => [ [ 'exists' => [ 'field' => 'post_password' ] ] ],
	] );
} );

test( 'uses match_all when there is no query', function () {
	$raw = ( maiep_endpoint() )->build_body( '{}' );

	expect( $raw )->toContain( '"must":[{"match_all":{}}]' );
} );

test( 'refuses with a 500 when there are no post types or statuses', function ( array $types, array $statuses ) {
	$result = maiep_build( '{}', maiep_endpoint( $types, $statuses ) );

	expect( $result )->toBeInstanceOf( WP_Error::class );
	expect( $result->get_error_code() )->toBe( 'mai_elasticpress_autosuggest_misconfigured' );
	expect( $result->get_error_data() )->toBe( [ 'status' => 500 ] );
} )->with( [
	'no post types' => [ [], [ 'publish' ] ],
	'no statuses'   => [ [ 'post' ], [] ],
] );
