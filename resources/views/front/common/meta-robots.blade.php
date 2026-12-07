@php
	// Categories' Listings Pages
	$noIndexCategoriesPermalinkPages ??= false;
	$noIndexCategoriesQueryStringPages ??= false;
	
	// Cities' Listings Pages
	$noIndexCitiesPermalinkPages ??= false;
	$noIndexCitiesQueryStringPages ??= false;
	
	// Users' Listings Pages
	$noIndexUsersByIdPages ??= false;
	$noIndexUsersByUsernamePages ??= false;
	
	// Tags' Listings Pages
	$noIndexTagsPages ??= false;
	
	// Filters (and Orders) on Listings Pages (Except Pagination)
	$noIndexFiltersOnEntriesPages ??= false;
	
	// "No result" Pages (Empty Searches Results Pages)
	$noIndexNoResultPages ??= false;

	// Thin Pages (Fewer live listings than the indexing threshold)
	$noIndexLowContentPages ??= false;

	// A listing with too little text of its own, or too many links (adniro: App\Services\ListingIndexing\IndexingRules)
	$noIndexThinListingPage ??= false;

	// Listings Report Pages
	$noIndexListingsReportPages ??= false;

	// Blog Search Results Pages
	$noIndexBlogSearchPages ??= false;

	// All Website Pages
	$noIndexAllPages = (config('settings.seo.no_index_all'));
@endphp
@if (
		$noIndexAllPages
		|| $noIndexCategoriesPermalinkPages
		|| $noIndexCategoriesQueryStringPages
		|| $noIndexCitiesPermalinkPages
		|| $noIndexCitiesQueryStringPages
		|| $noIndexUsersByIdPages
		|| $noIndexUsersByUsernamePages
		|| $noIndexTagsPages
		|| $noIndexListingsReportPages
	)
	<meta name="robots" content="noindex,nofollow">
	<meta name="googlebot" content="noindex">
@elseif ($noIndexLowContentPages || $noIndexThinListingPage || $noIndexNoResultPages || $noIndexBlogSearchPages || $noIndexFiltersOnEntriesPages || \App\Helpers\Common\AdPlacement::noIndexThisPage())
	{{-- Thin/empty/filtered results pages, forms and private pages: keep them crawlable (their links followed) but out of the index --}}
	<meta name="robots" content="noindex,follow">
	<meta name="googlebot" content="noindex">
@endif
