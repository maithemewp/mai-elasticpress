# State
Updated: 2026-10-16 by Claude

## Now

- The autosuggest route (`POST mai-elasticpress/v1/autosuggest/`, in `classes/endpoint.php`) sends its search through ElasticPress's `Elasticsearch::factory()->remote_request()`. The Elasticsearch PHP client is gone from composer and the committed `vendor/`.
- The route is public and now carries the site's ElasticPress credentials, so `build_body()` vets every request: JSON object only, top-level keys limited to what Autosuggest sends (`from`, `size`, `post_filter`, `query`, `sort`), scripts and other-index lookups refused, `size` and `from` capped, `_source` fixed, and the query wrapped in a filter for published, searchable posts without a password.
- `maiep_autosuggest_rules` filters the allowed keys, the sort fields, the size cap (default 20, or posts per page if higher), and the returned fields.
- Committed on `develop` only. Not pushed, not tagged, no version bump. Listed under `## Unreleased` in `CHANGES.md`.

## Next

- Release when Mike asks. Ask before any push or tag.

## Blocked / waiting on

- Nothing.

## Verify

- `php vendor/bin/deployable-guard check` prints `OK`.
- On a local site with ElasticPress pointed at a throwaway Elasticsearch 7.17 in Docker, send ElasticPress's own autosuggest body (from `generate_search_query()`, with the decay `origin` pinned) to the route. Hit IDs, scores, and order should match the same body sent straight to `<index>/_search`.
- Bodies with `script_score`, a `_script` sort, `wrapper`, `inner_hits`, or a terms lookup should get a 400. `aggs`, `script_fields`, `suggest`, and `profile` should be dropped. A draft or password-protected doc should never come back.

## Gotchas

- `vendor/` is committed as a `--no-dev` tree through the `.gitignore` allowlist. Build it with `composer install --no-dev` before committing vendor changes, then run `composer install` and `git checkout -- vendor/composer/` to get dev tools back.
- The body is decoded to objects, not arrays, so `"match_all":{}` goes back out as `{}`. Arrays would turn it into `[]`, which Elasticsearch rejects.
- The returned `_source` only has `post_title`, `permalink`, `post_date`, `thumbnail`, and `terms.ep_custom_result`. A site with a custom `ep.Autosuggest.itemHTML` that reads other fields needs the filter.
- Known residual risk: a query or `post_filter` can still filter on any indexed field of a public post, so a caller can infer values that `_source` leaves out by trial. Password fields are excluded by the wrapper. The fix (a field allowlist for queries) is in `TODO.md`.
- Sort is limited to `_score` and `post_date`, and the response is trimmed to `took`, `timed_out`, `_shards`, and `hits` (`total`, `max_score`, and per hit `_id`, `_score`, `_source`). Each hit's `sort` array would otherwise echo the sorted field's value.
- WordPress's HTTP API carries the request, so `WP_HTTP_BLOCK_EXTERNAL` applies, the same as for ElasticPress itself. Searches use the default 5 second timeout.
- The ElasticPress.io hosted case is untested.
