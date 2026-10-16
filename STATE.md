# State
Updated: 2026-10-16 by Claude

## Now

- The autosuggest route (`POST mai-elasticpress/v1/autosuggest/`, in `classes/endpoint.php`) sends its search through ElasticPress's `Elasticsearch::factory()->remote_request()` instead of the Elasticsearch PHP client. The client and its dependencies are gone from composer and the committed `vendor/`.
- Committed on `develop` only. Not pushed, not tagged, no version bump. The change is listed under `## Unreleased` in `CHANGES.md`.

## Next

- Tighten the autosuggest route to the query shape ElasticPress Autosuggest sends, with a `size` cap. See `TODO.md`.
- Release when Mike asks. Ask before any push or tag.

## Blocked / waiting on

- Nothing.

## Verify

- `php vendor/bin/deployable-guard check` prints `OK`.
- On a local site with ElasticPress pointed at a throwaway Elasticsearch 7.17 in Docker, POST a body to the route and compare with the same body sent straight to `<index>/_search`. Hits should match exactly.
- A password-protected cluster (`xpack.security.enabled=true`) should return results when ElasticPress has credentials (`ES_SHIELD`), and a 502 error response without them.

## Gotchas

- `vendor/` is committed as a `--no-dev` tree through the `.gitignore` allowlist. Build it with `composer install --no-dev` before committing vendor changes, then run `composer install` and `git checkout -- vendor/composer/` to get dev tools back.
- The route forwards the raw request body. Decoding and re-encoding it turns `{}` into `[]`, which Elasticsearch rejects.
- WordPress's HTTP API now carries the request, so `WP_HTTP_BLOCK_EXTERNAL` applies. ElasticPress itself has the same limit, so this only matters if ElasticPress is also broken.
- Searches use the WordPress default HTTP timeout (5 seconds), the same as ElasticPress's own `query()`.
- The ElasticPress.io hosted case is untested. It uses the same `format_request_headers()` path as a self-hosted cluster with credentials.
