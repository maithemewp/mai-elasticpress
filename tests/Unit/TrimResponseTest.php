<?php

test( 'trims the response to what the autosuggest scripts read', function () {
	$result = [
		'took'         => 5,
		'timed_out'    => false,
		'_shards'      => [
			'total'      => 5,
			'successful' => 4,
			'skipped'    => 0,
			'failed'     => 1,
			'failures'   => [ [ 'reason' => [ 'reason' => 'value from a document' ] ] ],
		],
		'hits'         => [
			'total'     => [ 'value' => 1, 'relation' => 'eq' ],
			'max_score' => 1.5,
			'hits'      => [
				[
					'_index'          => 'site-post-1',
					'_type'           => '_doc',
					'_id'             => '12',
					'_score'          => 1.5,
					'_source'         => [ 'post_title' => 'A' ],
					'sort'            => [ 'secret-meta-value' ],
					'fields'          => [ 'x' => [ 1 ] ],
					'highlight'       => [ 'post_content' => [ 'x' ] ],
					'matched_queries' => [ 'q' ],
					'_explanation'    => [],
					'inner_hits'      => [],
					'_nested'         => [],
					'_ignored'        => [ 'x' ],
				],
			],
		],
		'aggregations' => [ 'a' => [] ],
		'suggest'      => [ 's' => [] ],
		'profile'      => [],
	];

	expect( maiep_endpoint()->trim_response( $result ) )->toBe( [
		'took'      => 5,
		'timed_out' => false,
		'_shards'   => [ 'total' => 5, 'successful' => 4, 'skipped' => 0, 'failed' => 1 ],
		'hits'      => [
			'total'     => [ 'value' => 1, 'relation' => 'eq' ],
			'max_score' => 1.5,
			'hits'      => [
				[ '_id' => '12', '_score' => 1.5, '_source' => [ 'post_title' => 'A' ] ],
			],
		],
	] );
} );
