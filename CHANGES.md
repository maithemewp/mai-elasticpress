# Changelog

## 0.11.0 (12/30/26)
* Changed: Requires PHP 8.2 or newer.
* Changed: [Developers] Updated @wordpress/hooks to 5.4.1.
* Fixed: On PHP older than 8.2 the plugin now turns itself off with a notice in the Dashboard, instead of taking the whole site down.

## 0.10.0 (12/8/26)
* Added: `maiep_autosuggest_rules` filter to change the allowed keys, sort fields, result cap, and returned fields.
* Changed: The autosuggest endpoint sends its search through ElasticPress instead of a bundled Elasticsearch client. It now uses ElasticPress's host, login details, and request filters, so it works with servers that need a username and password.
* Changed: The public autosuggest endpoint only passes on the parts of a search that ElasticPress Autosuggest sends. Other top-level options are dropped, scripts and lookups into other indexes are refused, and the number of results is capped at 20 or the site's posts per page, whichever is higher.
* Changed: Autosuggest results only include published, searchable posts without a password, whatever the request asks for.
* Changed: Autosuggest only sorts by score or post date, and each result only returns its ID, score, and the allowed fields. Sorting on other fields used to show their values in the response.
* Changed: The autosuggest endpoint refuses searches with scripts anywhere in them, `more_like_this`, and the `regexp`, `wildcard`, `prefix`, `fuzzy`, `query_string`, and `simple_query_string` query types, none of which ElasticPress Autosuggest uses. It also refuses numbers too large to send on, like `1e400`.
* Changed: Autosuggest failures that point at an outage or a setup problem now show in ElasticPress's query log, and failed searches write the reason to the debug log when `WP_DEBUG_LOG` is on.
* Changed: Removed the bundled Elasticsearch PHP client and its dependencies, which makes the plugin about 2.2 MB smaller.
* Changed: Requires PHP 8.1 or newer.
* Changed: Updated the plugin updater to version 6.0.
* Fixed: Autosuggest suggestions escape post titles, links, and image text, so a title with HTML in it shows as text instead of running in visitors' browsers. Links that are not http or https are dropped.
* Fixed: Autosuggest returned no results when the ElasticPress host setting ended with a slash.
* Fixed: A failed search returns an error response instead of a fatal error.
* Fixed: Searches with an empty object, like `"match_all": {}`, no longer fail.

## 0.9.1 (3/27/26)
* Fixed: Fatal error during EP sync when merging taxonomy objects with strings in `ep_sync_taxonomies` filter.

## 0.9.0 (3/27/26)
* Changed: Auto-detect non-public taxonomies with `show_ui` on indexed post types for EP sync, replacing hardcoded `mai_display`/`favorite_cat` list.
* Changed: Deduplicate synced taxonomies to avoid conflicts with sites that add them explicitly.
* Changed: Added `Requires Plugins: elasticpress` header.
* Changed: Bumped `Requires at least` to 6.5.
* Changed: Updated composer dependencies.

## 0.8.3 (12/5/24)
* Changed: Updated the updater.

## 0.8.2 (1/30/24)
* Changed: Update plugin header to require PHP 8.

## 0.8.1 (1/22/24)
* Fixed: Autosuggest CSS tweaks.

## 0.8.0 (12/21/23)
* Added: Enable Elasticpress for all Mai Post Grid queries.
* Added: Compatibility with Autosuggest feature, including a custom endpoint.

## 0.7.3 (11/28/23)
* Fixed: PHP error with misspelled property name in foreach loop.

## 0.7.2 (11/27/23)
* Changed: Update the updater.

## 0.7.1 (10/27/23)
* Fixed: Compatibility with Mai Publisher for search results sidebar.

## 0.7.0 (9/11/23)
* Added: Compatibility with WP_Query's that use Mai Display Taxonomy or Mai Favorites (Category) taxonomies in the query.

## 0.6.1 (1/2/23)
* Fixed: Check if search results sidebar has content before swapping/showing.

## 0.6.0 (11/8/22)
* Changed: Disable max query terms filter since that wasn't the reason related posts weren't working correctly.
* Changed: Hide order by and order settings in Mai Post Grid if querying for related posts.
* Fixed: Related posts now work as intended.

## 0.5.0 (10/7/22)
* Changed: Bumped max query terms for related posts from 12 to 2000.
* Fixed: Mai_Engine class check running before Mai Engine is actually running.
* Fixed: Feature check breaks when a feature is off or non-existent.

## 0.4.0 (10/3/22)
* Added: Mobile widget area for filters.

## 0.3.0 (10/3/22)
* Added: New custom search results sidebar

## 0.2.4 (9/28/22)
* Fixed: Updater not working correctly.

## 0.2.3 (9/21/22)
* Changed: Use landscape image size for instant results.

## 0.2.2 (9/21/22)
* Fixed: Mispelled variable returned when featured not active.

## 0.2.1 (9/21/22)
* Fixed: Minor CSS tweaks for instant results modal.

## 0.2.0
* Added: Uses ES for comment queries.

## 0.1.0
Initial release.
