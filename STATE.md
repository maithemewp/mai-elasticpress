# State
Updated: 2026-12-30 by Claude (0.11.0 release)

## Now

- **0.11.0 is released** as the first tag (`0.11.0` on `main`): Requires PHP 8.2, and on older PHP the plugin turns itself off with a Dashboard notice instead of a fatal. Before the release, every production site running the plugin was on PHP 8.4 or newer.
- **From now on the plugin ships on tags.** The updater follows the newest tag, so a push to `main` without a new tag ships nothing.
- **0.10.0 was released** (approved in the fleet plan): the autosuggest route through ElasticPress (`classes/endpoint.php`), PUC 6.0, autosuggest output escaping (`src/index.js`), and the fleet pass.
- Requires PHP is 8.2, and `config.platform.php` in `composer.json` is pinned to the same value. Change both together, in one commit.
- Dev tools: Pest 3.8 on PHPUnit 11.5, brain/monkey 2.8, PHPStan 2.4 at level 5 with `phpstan-baseline.neon` (22 errors on day one), wordpress-stubs 7.1.
- The PHPUnit advisory PKSA-z3gr-8qht-p93v (CVE-2026-24765) is fixed: PHPUnit is 11.5.56 and the ignore entry is gone from `composer.json`.
- npm: `@wordpress/scripts` 38 and `@wordpress/hooks` 5. `build/` rebuilt from the new lock.
- Shared files match the fleet: `.distignore`, `.gitattributes`, `deployable.yml`, `phpstan.yml`.

## Next

- Ask Mike before any tag: it ships to every site.
- Open items in `TODO.md`: the field oracle on the autosuggest route, and whether the refused keys should be filterable.

## Blocked / waiting on

- Nothing for develop.

## Verify

- Tests run in a throwaway copy so the committed `vendor/` stays prod-only: rsync the repo minus `.git` and `node_modules` to a temp folder, `composer install`, then `vendor/bin/pest tests` on PHP 8.2 and 8.4. Last run 2026-12-08: 53 passed (123 assertions) on both.
- `composer stan` in a dev copy: no errors over the baseline.
- `php vendor/bin/deployable-guard check` prints `OK`.
- `npm ci && npm run build`, then `git diff --stat -- build` is empty.
- Route, refused with a 400: any script (`script`, `script_score`, `_script` sort, `terms_set` `minimum_should_match_script`, an `intervals` script filter), `wrapper`, `inner_hits`, `index` or `_index`, `more_like_this` or `mlt`, `regexp`, `wildcard`, `prefix`, `fuzzy`, `query_string`, `simple_query_string`, a number like `1e400`, and a body that is not a JSON object.
- Route, dropped not refused: `aggs`, `script_fields`, `suggest`, `profile`, `highlight`, other top-level keys, and sorts on other fields. With `WP_DEBUG` on, the `X-WP-DoingItWrong` header names them.
- A draft, a password-protected doc, or a post type outside the searchable list never comes back.

## Gotchas

- `vendor/` is committed as a `--no-dev` tree through the `.gitignore` allowlist. Build it with `composer install --no-dev` and `composer dump-autoload --no-dev` before committing vendor changes. `vendor/composer/installed.php` is not tracked.
- Pest has no default test path without a `phpunit.xml`, so `composer test` runs `pest tests`.
- `npm audit` shows 10 dev-only advisories (glob, js-yaml, katex, minimatch, smol-toml). wp-scripts 37 pins them through markdownlint-cli and npm-packlist. `npm audit --omit=dev` is clean.
- `npm run lint:js` reports 12 Prettier errors in `src/index.js`. Formatting only, not in CI.
- The plugin declares `Requires Plugins: elasticpress`, so WordPress won't activate it on a site without ElasticPress.
- The route body is decoded to objects, not arrays, so `"match_all":{}` goes back out as `{}`. Arrays would turn it into `[]`, which Elasticsearch rejects.
- The returned `_source` only has `post_title`, `permalink`, `post_date`, `thumbnail`, and `terms.ep_custom_result`. A site with a custom `ep.Autosuggest.itemHTML` that reads other fields needs the `maiep_autosuggest_rules` filter.
- Known residual risk: a query or `post_filter` can still filter on any indexed field of a public post. The fix (a field allowlist for queries) is in `TODO.md`.
- WordPress's HTTP API carries the search request, so `WP_HTTP_BLOCK_EXTERNAL` applies. Searches use the default 5 second timeout. The ElasticPress.io hosted case is untested.
