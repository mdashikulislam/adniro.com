<?php

return [

	/*
	 * Minimum number of live (verified & unarchived) listings a category or
	 * location results page must have to be indexable by search engines.
	 * Pages below this threshold get "noindex,follow" and are excluded from
	 * the XML sitemaps. They are re-included automatically once they fill up.
	 */
	'min_listings_to_index' => (int)env('SEO_MIN_LISTINGS_TO_INDEX', 3),

	/*
	 * Which listings are offered to search engines (App\Services\ListingIndexing\IndexingRules).
	 * A listing page is indexable, and listed in the XML sitemaps, when its description has at
	 * least this many characters of text (web addresses not counted) and at most this many links.
	 * The other listings stay on the site with "noindex,follow".
	 * On 2026-12-08 these limits kept 1,936 of the 3,969 live listings in the sitemaps.
	 * Set the minimum to 0 to offer every listing again.
	 */
	'listing_min_text_chars' => (int)env('SEO_LISTING_MIN_TEXT_CHARS', 600),
	'listing_max_links'      => (int)env('SEO_LISTING_MAX_LINKS', 2),

	/*
	 * Public URL of a seller's listings page. It has no country segment: the page lists
	 * the seller's live listings from every country.
	 * It is deliberately kept out of "config/routes.php": the first segment of every route
	 * of that file becomes a banned prefix for the listings' slugs (regexSimilarRoutesPrefixes()),
	 * which would change the URL of every listing whose title starts with "user".
	 */
	'user_route' => 'user/{username}',

];
