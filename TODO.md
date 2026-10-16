# TODO

- [x] Tighten the autosuggest route (`POST mai-elasticpress/v1/autosuggest/`) to the query shape ElasticPress Autosuggest sends, with a cap on `size`. Done in `classes/endpoint.php` (`build_body()`), adjustable with the `maiep_autosuggest_rules` filter.
