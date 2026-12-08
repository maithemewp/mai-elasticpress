# Mai Elasticpress
Make sure Elasticpress Proxy modal styling matches Mai Theme.

## Display related posts
Using Mai Post Grid, under the Entries tab, set "Get Entries By" setting to "Related (Elasticpress)".

## Configure Autosuggest
Add the following url as the endpoint in the Autosuggest settings.
```
https://yourdomain.com/wp-json/mai-elasticpress/v1/autosuggest/
```

The endpoint is public, so it only runs the kind of search ElasticPress Autosuggest sends:

- Top-level keys other than `from`, `size`, `post_filter`, `query`, and `sort` are dropped.
- Sorting works on `_score` and `post_date` only. Other sort fields are dropped.
- Each result returns `post_title`, `permalink`, `post_date`, `thumbnail`, and `terms.ep_custom_result`.
- Results are capped at 20, or the site's posts per page if that is higher.
- Results only include published, searchable posts without a password.
- Searches with scripts, lookups into other documents or indexes, or the `regexp`, `wildcard`, `prefix`, `fuzzy`, `query_string`, and `simple_query_string` query types are refused.

Change the allowed keys, sort fields, result cap, or returned fields with the `maiep_autosuggest_rules` filter:

```php
add_filter( 'maiep_autosuggest_rules', function( $rules ) {
	$rules['source'][] = 'post_excerpt';
	$rules['max_size'] = 30;

	return $rules;
} );
```
