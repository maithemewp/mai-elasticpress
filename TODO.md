# TODO

- [x] Tighten the autosuggest route (`POST mai-elasticpress/v1/autosuggest/`) to the query shape ElasticPress Autosuggest sends, with a cap on `size`. Done in `classes/endpoint.php` (`build_body()`), adjustable with the `maiep_autosuggest_rules` filter.
- [ ] Close the field oracle on the autosuggest route. A query or `post_filter` can still filter on any indexed field of a public post (meta, author login, and so on), so a caller can work out values that `_source` leaves out by trying them one at a time. An allowlist of the fields a query may reference would close it. It must cover field names used as keys in query clauses and the `fields` lists in `multi_match`. (`query_string` and `simple_query_string`, which take field names inside the query text, are now refused.)
- [ ] Decide whether the route's refused keys (`FORBIDDEN_KEYS` in `classes/endpoint.php`) should be filterable, for a site whose `ep.Autosuggest.query` JS filter adds a query type on that list.
