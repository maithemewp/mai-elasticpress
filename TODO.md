# TODO

- [ ] Tighten the autosuggest route (`POST mai-elasticpress/v1/autosuggest/`) to the query shape ElasticPress Autosuggest actually sends, with a cap on `size`. Check that shape first (the `ep_autosuggest_query_args` filter and the body built by ElasticPress's `generate_search_query()`). Today the route forwards any request body to the post index unchanged.
