# State
Updated: 2026-10-16 by Claude

## Now

- The autosuggest route (`POST mai-elasticpress/v1/autosuggest/`, in `classes/endpoint.php`) sends its search through ElasticPress's `Elasticsearch::factory()->remote_request()`. The Elasticsearch PHP client is gone from composer and the committed `vendor/`.
- The route is public and carries the site's ElasticPress credentials, so `build_body()` vets every request. It keeps only `from`, `size`, `post_filter`, `query`, and `sort`. It refuses what `has_forbidden_key()` finds, caps `size` and `from`, keeps only `_score` and `post_date` sorts, fixes `_source`, and wraps the query in a filter for published, searchable posts without a password. `trim_response()` cuts the response down to what the autosuggest scripts read.
- `maiep_autosuggest_rules` filters the allowed keys, sort fields, size cap (default 20, or posts per page if higher), and returned fields.
- Outages (no response, 5xx, 401, 403, 404, 429) go to ElasticPress's query log through `ep_query_logger_allowed_log_types`. Failed searches go to the debug log when `WP_DEBUG_LOG` is on.
- Committed on `develop` only. Not pushed, not tagged, no version bump. Listed under `## Unreleased` in `CHANGES.md`.

## Next

- Release when Mike asks. Ask before any push or tag.
- Open items are in `TODO.md`: the field oracle, and whether the refused keys should be filterable.

## Blocked / waiting on

- Nothing.

## Verify

- `composer dump-autoload && composer test`, then `git checkout -- vendor/composer/`. Last run: 53 tests, 123 assertions.
- `php vendor/bin/deployable-guard check` prints `OK`.
- On a local site with ElasticPress pointed at a throwaway Elasticsearch 7.17 in Docker, send ElasticPress's own autosuggest body (from `generate_search_query()`, with the decay `origin` pinned). Hit IDs, scores, order, and `_source` should match the previous code.
- These should get a 400: any script (`script`, `script_score`, `_script` sort, `terms_set` `minimum_should_match_script`, an `intervals` script filter), `wrapper`, `inner_hits`, `index` or `_index` (terms lookup), `more_like_this` or `mlt`, `regexp`, `wildcard`, `prefix`, `fuzzy`, `query_string`, `simple_query_string`, a number like `1e400`, and a body that is not a JSON object.
- These should be dropped, not refused: `aggs`, `script_fields`, `suggest`, `profile`, `highlight`, other top-level keys, and sorts on other fields. With `WP_DEBUG` on, the response has an `X-WP-DoingItWrong` header naming them.
- A draft, a password-protected doc, or a post type outside the searchable list should never come back. An attachment should come back when `ep_searchable_post_types` adds it, as ElasticPress's Documents feature does.

## Gotchas

- `vendor/` is committed as a `--no-dev` tree through the `.gitignore` allowlist. Build it with `composer install --no-dev` before committing vendor changes, then run `composer install` and `git checkout -- vendor/composer/` to get dev tools back. The tests need a dev autoloader, so run `composer dump-autoload` first and restore `vendor/composer/` after.
- The body is decoded to objects, not arrays, so `"match_all":{}` goes back out as `{}`. Arrays would turn it into `[]`, which Elasticsearch rejects.
- The returned `_source` only has `post_title`, `permalink`, `post_date`, `thumbnail`, and `terms.ep_custom_result`. A site with a custom `ep.Autosuggest.itemHTML` that reads other fields needs the filter.
- Known residual risk: a query or `post_filter` can still filter on any indexed field of a public post, so a caller can infer values that `_source` leaves out by trial. Password fields are excluded by the wrapper. The fix (a field allowlist for queries) is in `TODO.md`.
- WordPress's REST API turns `_doing_it_wrong` into an `X-WP-DoingItWrong` header and does not log it.
- WordPress's HTTP API carries the request, so `WP_HTTP_BLOCK_EXTERNAL` applies, the same as for ElasticPress itself. Searches use the default 5 second timeout.
- The ElasticPress.io hosted case is untested.
