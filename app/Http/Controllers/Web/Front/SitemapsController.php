<?php
/*
 * LaraClassifier - Classified Ads Web Application
 * Copyright (c) BeDigit. All Rights Reserved
 *
 * Website: https://laraclassifier.com
 * Author: Mayeul Akpovi (BeDigit - https://bedigit.com)
 *
 * LICENSE
 * -------
 * This software is provided under a license agreement and may only be used or copied
 * in accordance with its terms, including the inclusion of the above copyright notice.
 * As this software is sold exclusively on CodeCanyon,
 * please review the full license details here: https://codecanyon.net/licenses/standard
 */

namespace App\Http\Controllers\Web\Front;

// Increase the server resources
$iniConfigFile = __DIR__ . '/../../../../Helpers/Common/Functions/ini.php';
if (file_exists($iniConfigFile)) {
	include_once $iniConfigFile;
}

use App\Helpers\Common\Date\TimeZoneManager;
use App\Helpers\Services\Localization\Country as CountryLocalization;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\City;
use App\Models\Page;
use App\Models\Post;
use App\Services\ListingIndexing\IndexingRules;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Watson\Sitemap\Facades\Sitemap;

class SitemapsController extends FrontController
{
	protected Carbon|string $defaultDate = '2015-10-30T20:10:00+02:00';
	protected bool $isDomainmappingAvailable = false;
	protected int $minListingsToIndex = 3;
	
	/**
	 * Google's limit of URLs per sitemap file
	 */
	public const MAX_URLS_PER_SITEMAP = 50000;
	
	public function __construct()
	{
		parent::__construct();
		
		$this->commonQueries();
		
		$this->isDomainmappingAvailable = (
			plugin_exists('domainmapping')
			&& plugin_installed_file_exists('domainmapping')
		);

		$this->minListingsToIndex = (int)config('seo.min_listings_to_index', 3);
	}

	/**
	 * Live listings counts for a country, aggregated per category (including
	 * ancestor categories), per city and per category×city combination.
	 * Built from a single grouped query and cached; used to keep pages below
	 * the indexing threshold out of the XML sitemaps.
	 *
	 * @param string $countryCode
	 * @return array{cat: array<int, int>, city: array<int, int>, catCity: array<string, int>}
	 */
	protected function getListingCounts(string $countryCode): array
	{
		return \App\Helpers\Services\ListingCounts::forCountry($countryCode);
	}
	
	/**
	 * Last time the listings of a country changed (see ListingCounts::lastModifiedForCountry())
	 *
	 * @param string $countryCode
	 * @return array{country: int, cat: array<int, int>, city: array<int, int>, catCity: array<string, int>}
	 */
	protected function getListingLastMod(string $countryCode): array
	{
		return \App\Helpers\Services\ListingCounts::lastModifiedForCountry($countryCode);
	}
	
	/**
	 * The "lastmod" date of a sitemap entry: the real last change of its content.
	 * Null (no "lastmod" tag) when that date is unknown, rather than a fake "now":
	 * search engines stop trusting "lastmod" values that change on every fetch.
	 *
	 * @param \DateTimeInterface|int|string|null ...$dates
	 * @return \Illuminate\Support\Carbon|null
	 */
	protected function lastMod(...$dates): ?Carbon
	{
		$latest = 0;
		foreach ($dates as $date) {
			if (empty($date)) {
				continue;
			}
			$time = is_int($date) ? $date : Carbon::parse($date)->getTimestamp();
			$latest = max($latest, $time);
		}
		
		return ($latest > 0) ? Carbon::createFromTimestamp($latest, config('app.timezone', 'UTC')) : null;
	}
	
	/**
	 * Last change of the static pages (CMS pages)
	 *
	 * @return int
	 */
	protected function getPagesLastMod(): int
	{
		$date = caching()->remember(Page::class, ['action' => 'get.pages.lastmod'], function () {
			return Page::query()->max('updated_at');
		});
		
		return !empty($date) ? Carbon::parse($date)->getTimestamp() : 0;
	}
	
	/**
	 * Last change of the blog posts available in the given country
	 *
	 * @param string $countryCode
	 * @return int
	 */
	protected function getBlogLastMod(string $countryCode): int
	{
		$cacheParams = ['action' => 'get.blog.lastmod', 'country' => $countryCode];
		$date = caching()->remember(BlogPost::class, $cacheParams, function () use ($countryCode) {
			return BlogPost::query()->published()->availableInCountry($countryCode)->max('updated_at');
		});
		
		return !empty($date) ? Carbon::parse($date)->getTimestamp() : 0;
	}
	
	/**
	 * Add a URL to the sitemap. Non-ASCII characters (e.g. Arabic slugs) are percent-encoded,
	 * as required in sitemaps and as in the pages' canonical URLs.
	 *
	 * @param string $url
	 * @param \DateTimeInterface|null $lastModified
	 * @param string|null $changeFrequency
	 * @param string|null $priority
	 * @return void
	 */
	protected function addUrl(string $url, ?\DateTimeInterface $lastModified = null, ?string $changeFrequency = null, ?string $priority = null): void
	{
		$url = preg_replace_callback('/[^\x21-\x7E]+/u', fn ($m) => rawurlencode($m[0]), $url);
		
		Sitemap::addTag($url, $lastModified, $changeFrequency, $priority);
	}
	
	/**
	 * Check if the given country is the app's default country
	 *
	 * @param string|null $countryCode
	 * @return bool
	 */
	protected function isDefaultCountry(?string $countryCode): bool
	{
		$defaultCountryCode = config('settings.localization.default_country_code');

		if (empty($defaultCountryCode) || empty($countryCode)) {
			return true;
		}

		return strtolower($defaultCountryCode) === strtolower($countryCode);
	}

	/**
	 * Count the published blog posts available in the given country
	 * (i.e. the global posts & the posts targeting that country)
	 *
	 * @param string|null $countryCode
	 * @return int
	 */
	protected function countBlogPosts(?string $countryCode = null): int
	{
		$countryCode = !empty($countryCode) ? $countryCode : config('country.code');

		$cacheParams = ['action' => 'count.blog.posts', 'country' => $countryCode];

		$count = caching()->remember(BlogPost::class, $cacheParams, function () use ($countryCode) {
			return BlogPost::query()->published()->availableInCountry($countryCode)->count();
		});

		return (int)$count;
	}

	/**
	 * Common Queries
	 */
	public function commonQueries(): void
	{
		// Set the Country's Locale & Default Date
		$this->applyCountrySettings();
	}
	
	// Sitemap Indexes
	
	/**
	 * @return \Illuminate\Http\Response
	 */
	public function getAllCountriesSitemapIndex(): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		foreach ($this->countries as $item) {
			// Get Country Settings
			$country = $this->getCountrySettings($item->get('code'), false);
			if (empty($country)) {
				continue;
			}
			
			$basePath = $country['icode'] . '/';
			if ($this->isDomainmappingAvailable) {
				$basePath = '';
			}
			
			$lastMod = $this->getListingLastMod($country['code']);
			$lastModDates = [$lastMod['country'], $this->getPagesLastMod()];
			if ($this->isDefaultCountry($country['code'])) {
				$lastModDates[] = $this->getBlogLastMod($country['code']);
			}
			Sitemap::addSitemap(dmUrl(collect($country), $basePath . 'sitemaps.xml'), $this->lastMod(...$lastModDates));
		}
		
		return Sitemap::index();
	}
	
	/**
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\Response
	 */
	public function getSitemapIndexByCountry(string $countryCode = null): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::index();
		}
		
		$basePath = $country['icode'] . '/';
		if ($this->isDomainmappingAvailable) {
			$basePath = '';
		}
		
		// Each child sitemap's "lastmod" is the last change of its content, so that
		// search engines only re-fetch the sitemaps that actually changed
		$listingsLastMod = $this->lastMod($this->getListingLastMod($country['code'])['country']);
		$pagesLastMod = $this->lastMod($listingsLastMod, $this->getPagesLastMod());
		
		Sitemap::addSitemap(dmUrl(collect($country), $basePath . 'sitemaps/pages.xml'), $pagesLastMod);
		
		// Only the sitemaps having at least one URL (an empty sitemap or sitemap index is invalid).
		// The (cached) listing counts tell which ones, without querying the posts table again.
		$counts = $this->getListingCounts($country['code']);
		$isIndexable = fn ($total) => $total >= $this->minListingsToIndex;
		
		if (!empty(array_filter($counts['cat'] ?? [], $isIndexable))) {
			Sitemap::addSitemap(dmUrl(collect($country), $basePath . 'sitemaps/categories.xml'), $listingsLastMod);
		}
		if (!empty(array_filter($counts['city'] ?? [], $isIndexable))) {
			Sitemap::addSitemap(dmUrl(collect($country), $basePath . 'sitemaps/cities.xml'), $listingsLastMod);
		}
		// adniro: each category's "category in a city" sitemap is listed here directly. They used to be
		// behind "sitemaps/category/location.xml", itself a sitemap index: an index inside an index
		// is not allowed by the sitemap protocol, and search engines ignored it.
		foreach ($this->categoryLocationSitemaps($country) as $sitemap) {
			Sitemap::addSitemap($sitemap['url'], $sitemap['lastmod']);
		}
		// Listings: one sitemap per listing IDs range (see ListingCounts::LISTINGS_PER_SITEMAP)
		foreach (\App\Helpers\Services\ListingCounts::listingSitemapChunks($country['code']) as $chunk => $chunkInfo) {
			Sitemap::addSitemap(
				dmUrl(collect($country), $basePath . 'sitemaps/posts-' . $chunk . '.xml'),
				$this->lastMod($chunkInfo['lastmod'] ?? null)
			);
		}
		
		// The blog is not country specific: only referenced in the default country's sitemap index
		if ($this->isDefaultCountry($country['code']) && $this->countBlogPosts($country['code']) > 0) {
			Sitemap::addSitemap(dmUrl(collect($country), $basePath . 'sitemaps/blog.xml'), $this->lastMod($this->getBlogLastMod($country['code'])));
		}

		return Sitemap::index();
	}
	
	// Sitemaps
	
	/**
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\Response
	 */
	public function getPagesSitemapByCountry(string $countryCode = null): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::render();
		}
		
		// The homepage, the HTML sitemap & the search page list the latest listings
		$listingsLastMod = $this->lastMod($this->getListingLastMod($country['code'])['country']);
		$isDefaultCountry = $this->isDefaultCountry($country['code']);
		
		// Homepage: the site's root for the default country (its "/{countryCode}" homepage is
		// canonicalized to the root), the "/{countryCode}" homepage for the other countries
		$url = $isDefaultCountry ? url('/') : url($country['icode']);
		$url = urlBuilder($url)->toString();
		$this->addUrl($url, $listingsLastMod, 'daily', '1.0');
		
		$url = urlGen()->sitemap($country['icode']);
		$url = urlBuilder($url)->toString();
		$this->addUrl($url, $listingsLastMod, 'daily', '0.5');
		
		// The search page is "noindex" below the indexing threshold
		$totalListings = array_sum($this->getListingCounts($country['code'])['city'] ?? []);
		if ($totalListings >= $this->minListingsToIndex) {
			$url = urlGen()->search([], false, $country['icode']);
			$url = urlBuilder($url)->toString();
			$this->addUrl($url, $listingsLastMod, 'daily', '0.6');
		}
		
		// The CMS pages & the contact page aren't country specific:
		// only listed once, in the default country's sitemap
		if (!$isDefaultCountry) {
			return Sitemap::render();
		}
		
		// Cache Parameters
		$cacheParams = [
			'action'  => 'get.pages',
			'locale'  => $country['locale'],
			'orderBy' => 'lft',
			'format'  => 'xml',
		];
		
		$pages = caching()->remember(Page::class, $cacheParams, function () use ($country) {
			return Page::query()->orderBy('lft')->get();
		});
		
		if ($pages->count() > 0) {
			foreach ($pages as $page) {
				$url = urlGen()->page($page);
				$this->addUrl($url, $this->lastMod($page->updated_at ?? $page->created_at ?? null), 'monthly', '0.7');
			}
		}
		
		// Same URL as the page's canonical (without the "country" query string parameter)
		$url = url(urlGen()->contact());
		// Static form: no known change date, so no "lastmod" at all
		$this->addUrl($url, null, 'monthly', '0.7');
		
		return Sitemap::render();
	}
	
	/**
	 * Blog sitemap (blog homepage, categories & posts)
	 *
	 * Note: The blog is not country specific, so its URLs don't have any country prefix.
	 *
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\Response
	 */
	public function getBlogSitemapByCountry(string $countryCode = null): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}

		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::render();
		}

		// Blog posts (the global ones & the ones targeting this country)
		$limit = self::MAX_URLS_PER_SITEMAP;
		$postsCacheParams = [
			'action'  => 'get.blog.posts',
			'country' => $country['code'],
			'limit'   => $limit,
			'format'  => 'xml',
		];
		$posts = caching()->remember(BlogPost::class, $postsCacheParams, function () use ($country, $limit) {
			return BlogPost::query()
				->published()
				->availableInCountry($country['code'])
				->orderByDesc('published_at')
				->take($limit)
				->get();
		});

		// Blog homepage & categories: last change of the posts they list
		$blogLastMod = $this->lastMod($this->getBlogLastMod($country['code']));
		$this->addUrl(urlGen()->blog(), $blogLastMod, 'daily', '0.8');

		$categories = caching()->remember(BlogCategory::class, ['action' => 'get.blog.categories', 'format' => 'xml'], function () {
			return BlogCategory::query()->orderBy('lft')->orderBy('name')->get();
		});

		$postsByCategory = $posts->groupBy('category_id');
		foreach ($categories as $category) {
			$categoryPosts = $postsByCategory->get($category->id, collect());
			$dates = $categoryPosts->map(fn ($post) => $post->updated_at ?? $post->published_at)->all();
			$url = urlGen()->blogCategory($category);
			$this->addUrl($url, $this->lastMod(...$dates), 'weekly', '0.6');
		}

		foreach ($posts as $post) {
			$lastModified = $this->lastMod($post->updated_at ?? $post->published_at ?? null);
			$this->addUrl($post->url, $lastModified, 'weekly', '0.7');
		}

		return Sitemap::render();
	}

	/**
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\Response
	 */
	public function getCategoriesSitemapByCountry(string $countryCode = null): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::render();
		}
		
		// Cache Parameters
		$cacheParams = [
			'action'  => 'get.categories',
			'with'    => 'parent',
			'locale'  => $country['locale'],
			'orderBy' => 'lft',
			'format'  => 'xml',
		];
		
		// Categories
		$cats = caching()->remember(Category::class, $cacheParams, function () use ($country) {
			return Category::query()->with(['parent'])->orderBy('lft')->get();
		});
		
		if ($cats->count() > 0) {
			$counts = $this->getListingCounts($country['code']);
			$lastMods = $this->getListingLastMod($country['code']);
			$cats = collect($cats)->keyBy('id');

			foreach ($cats as $cat) {
				// Only categories that reach the indexing threshold belong in the sitemap
				// (pages below it are served with "noindex", see CategoryController)
				if (($counts['cat'][$cat->id] ?? 0) < $this->minListingsToIndex) {
					continue;
				}
				$url = urlGen()->category($cat, $country['icode']);
				$this->addUrl($url, $this->lastMod($lastMods['cat'][$cat->id] ?? null), 'daily', '0.8');
			}
		}

		return Sitemap::render();
	}
	
	/**
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\Response
	 */
	public function getCitiesSitemapByCountry(string $countryCode = null): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::render();
		}
		
		$limit = self::MAX_URLS_PER_SITEMAP;
		
		// Only cities with at least one active listing belong in the sitemap.
		// The (cached) listing counts give us that set of city IDs up front, so we
		// query just those cities instead of scanning the whole country's city table.
		$counts = $this->getListingCounts($country['code']);
		$minListings = $this->minListingsToIndex;
		$cityIds = array_keys(array_filter($counts['city'] ?? [], fn ($total) => $total >= $minListings));
		if (empty($cityIds)) {
			return Sitemap::render();
		}
		
		$cacheId = 'sitemaps.cities.' . strtolower($country['code']) . '.' . md5(implode(',', $cityIds));
		$cities = Cache::remember($cacheId, $this->cacheExpiration, function () use ($country, $cityIds, $limit) {
			return City::query()
				->select(['id', 'country_code', 'name'])
				->inCountry($country['code'])
				->whereIn('id', $cityIds)
				->orderByDesc('population')
				->orderBy('name')
				->take($limit)
				->get();
		});
		
		$lastMods = $this->getListingLastMod($country['code']);
		foreach ($cities as $city) {
			// Same URL as the internal links (the city pages redirect any other slug to it)
			$url = urlGen()->city($city, $country['icode']);
			$this->addUrl($url, $this->lastMod($lastMods['city'][$city->id] ?? null), 'daily', '0.7');
		}
		
		return Sitemap::render();
	}
	
	/**
	 * Former single listings sitemap (newest listings only): the listings are now split
	 * into several sitemaps, all referenced by the country's sitemap index
	 *
	 * @param string|null $countryCode
	 * @return \Illuminate\Http\RedirectResponse
	 */
	public function getListingsSitemapByCountry(string $countryCode = null): \Illuminate\Http\RedirectResponse
	{
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		$basePath = $this->isDomainmappingAvailable ? '' : strtolower((string)$countryCode) . '/';
		
		return redirect()->to(dmUrl($countryCode, $basePath . 'sitemaps.xml'), 301);
	}
	
	/**
	 * Listings sitemap of a listing IDs range: from (chunk × LISTINGS_PER_SITEMAP) to
	 * ((chunk + 1) × LISTINGS_PER_SITEMAP - 1). Read through the primary key, a listing
	 * always stays in the same sitemap, and a sitemap never exceeds Google's 50,000 URLs.
	 *
	 * @param string|null $countryCode
	 * @param int|string $chunk
	 * @return \Illuminate\Http\Response
	 */
	public function getListingsChunkSitemapByCountry(?string $countryCode, int|string $chunk): Response
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		
		// Get Country Settings
		$country = $this->getCountrySettings($countryCode);
		abort_if(empty($country), 404);
		
		// Only the chunks having listings exist
		$chunk = (int)$chunk;
		$chunks = \App\Helpers\Services\ListingCounts::listingSitemapChunks($country['code']);
		abort_unless(isset($chunks[$chunk]), 404);
		
		$size = \App\Helpers\Services\ListingCounts::LISTINGS_PER_SITEMAP;
		$isDomainMapped = (bool)config('plugins.domainmapping.installed');
		
		// Only active listings: verified (& reviewed), not archived, not soft-deleted.
		// Only the columns needed to build the URLs (the slug is made from the title),
		// and the description: a listing with too little text of its own, or too many links,
		// has "noindex" on its page and is left out here (adniro: IndexingRules).
		Post::query()
			->verified()
			->unarchived()
			->whereNull('deleted_at')
			->inCountry($country['code'])
			->whereBetween('id', [$chunk * $size, (($chunk + 1) * $size) - 1])
			->select(['id', 'country_code', 'title', 'description', 'created_at', 'updated_at'])
			->orderBy('id')
			->chunk(2000, function ($posts) use ($isDomainMapped) {
				foreach ($posts as $post) {
					// The description as it was written: the model's own reading of it runs the
					// display clean-up (HTML purifier), far too slow for thousands of listings
					if (!IndexingRules::isIndexable($post->getRawOriginal('description'))) {
						continue;
					}

					// Every listing here is already active, so skip urlGen()->post():
					// its isVerifiedPost() re-check serializes the whole model per listing
					$path = urlGen()->postPathBasic(hashId($post->id), $post->slug);
					$url = $isDomainMapped ? dmUrl($post->country_code, $path) : url($path);
					$url = urlBuilder($url)->toString();
					
					// "updated_at" is the last edit of the listing (visits don't touch it)
					$this->addUrl($url, $this->lastMod($post->created_at, $post->updated_at), 'daily', '0.6');
				}
			});
		
		return Sitemap::render();
	}
	
	/**
	 * The sitemap from the cache, when it's there: checked before running any query
	 * (the sitemap package only checks it when rendering, after all the work is done)
	 *
	 * @return \Illuminate\Http\Response|null
	 */
	protected function cachedSitemap(): ?Response
	{
		return Sitemap::hasCachedView() ? Sitemap::render() : null;
	}
	
	/**
	 * Set the Country's Locale & Default Date
	 *
	 * @param string|null $locale
	 * @param string|null $timeZone
	 * @return void
	 */
	public function applyCountrySettings(string $locale = null, string $timeZone = null): void
	{
		// Set the App Language
		$locale = !empty($locale) ? $locale : config('app.locale');
		app()->setLocale($locale);
		
		if (empty($timeZone)) {
			$timeZone = TimeZoneManager::getContextualTimeZone();
		}
		
		// Date: Carbon object
		$this->defaultDate = now($timeZone);
	}
	
	/**
	 * Get Country Settings
	 *
	 * @param string|null $countryCode
	 * @param bool $canApplySettings
	 * @return array|null
	 */
	public function getCountrySettings(?string $countryCode, bool $canApplySettings = true): ?array
	{
		$tab = [];
		
		// Get Country Info
		$country = CountryLocalization::getCountryInfo($countryCode);
		if ($country->isEmpty()) {
			return null;
		}
		
		$tab['code'] = $country->get('code');
		$tab['icode'] = $country->get('icode');
		$tab['time_zone'] = $country->has('time_zone') ? $country->get('time_zone') : config('app.timezone');
		
		// Language
		$countryLang = $country->get('lang');
		$doesCountryLangExist = (
			$countryLang instanceof Collection
			&& $countryLang->isNotEmpty()
			&& $countryLang->has('code')
		);
		$tab['locale'] = $doesCountryLangExist ? $countryLang->get('code') : config('app.locale');
		
		// Set the Country's Locale & Default Date
		if ($canApplySettings) {
			$this->applyCountrySettings($tab['locale'], $tab['time_zone']);
		}
		
		return $tab;
	}
    public function getLocationsSitemapDetailsByCountry(string $countryCode = null,$citySLug = null, $cityId = null):mixed
    {
        if (empty($countryCode)) {
            $countryCode = config('country.code');
        }
        // Get Country Settings
        $country = $this->getCountrySettings($countryCode);
        if (empty($country)) {
            return Sitemap::render();
        }
        $cacheId = 'categories.' . $country['locale'] . '.all';
        $cats = cache()->remember($cacheId, $this->cacheExpiration, function () use ($country) {
            return Category::query()->with(['parent'])->orderBy('lft')->get();
        });

        if ($cats->count() > 0) {
            $cats = collect($cats)->keyBy('id');
            foreach ($cats as $cat) {
                $url = urlGen()->category($cat, $country['icode']);
                $url = $url.'/'.$citySLug.'/'.$cityId;
                $this->addUrl($url, $this->lastMod($this->getListingLastMod($country['code'])['catCity'][$cat->id . '-' . (int)$cityId] ?? null), 'daily', '0.8');
            }
        }
        return Sitemap::render();
    }
    public function getCategoriesSitemapLocationByCountry(string $countryCode = null, $catSlug, $subCatSlug = null)
    {
        if ($cachedSitemap = $this->cachedSitemap()) {
        	return $cachedSitemap;
        }
        
        $countryCode = $countryCode ?? config('country.code');
        $country = $this->getCountrySettings($countryCode);
        if (empty($country)) {
            return Sitemap::render();
        }

        $cat = $this->findCategoryBySlugs($country, $catSlug, $subCatSlug);
        if (empty($cat)) {
            return Sitemap::render();
        }

        // Only cities with at least one active listing in this category belong in the sitemap.
        // The (cached) listing counts give us that set of city IDs up front, so we
        // query just those cities instead of scanning the whole country's city table.
        $counts = $this->getListingCounts($country['code']);
        $prefix = $cat->id . '-';
        $cityIds = [];
        foreach ($counts['catCity'] ?? [] as $key => $total) {
            if ($total >= $this->minListingsToIndex && str_starts_with($key, $prefix)) {
                $cityIds[] = (int)substr($key, strlen($prefix));
            }
        }
        if (empty($cityIds)) {
            return Sitemap::render();
        }

        $cacheId = 'sitemaps.catCities.' . strtolower($country['code']) . '.' . $cat->id . '.' . md5(implode(',', $cityIds));
        $cities = Cache::remember($cacheId, $this->cacheExpiration, function () use ($country, $cityIds) {
            return City::query()
                ->select(['id', 'country_code', 'name'])
                ->inCountry($country['icode'])
                ->whereIn('id', $cityIds)
                ->orderByDesc('population')
                ->orderBy('name')
                ->take(self::MAX_URLS_PER_SITEMAP)
                ->get();
        });

        $basePath = $this->isDomainmappingAvailable ? '' : $country['icode'] . '/';
        $basePath .= 'category/' . $catSlug;
        if (!empty($subCatSlug)) {
            $basePath .= '/' . $subCatSlug;
        }
        $lastMods = $this->getListingLastMod($country['code']);
        foreach ($cities as $city) {
            $citySlug = $city->slug;
            $url = url("{$basePath}/{$citySlug}/{$city->id}");
            $this->addUrl($url, $this->lastMod($lastMods['catCity'][$cat->id . '-' . $city->id] ?? null), 'daily', '0.8');
        }
        return Sitemap::render();
    }

    /**
     * Resolve a category from its URL slugs (parent slug + optional child slug)
     *
     * @param array $country
     * @param string|null $catSlug
     * @param string|null $subCatSlug
     * @return \App\Models\Category|null
     */
    protected function findCategoryBySlugs(array $country, ?string $catSlug, ?string $subCatSlug = null): ?Category
    {
        $cacheId = 'categories.' . $country['icode'] . '.all';
        $cacheExpiration = $this->cacheExpiration ?? 3600;
        $cats = Cache::remember($cacheId, $cacheExpiration, function () {
            return Category::query()->orderBy('lft')->get();
        });

        $catSlug = trim(strtolower((string)$catSlug));
        $subCatSlug = trim(strtolower((string)$subCatSlug));

        $catsById = $cats->keyBy('id');

        return $cats->first(function ($cat) use ($catSlug, $subCatSlug, $catsById) {
            $slug = trim(strtolower((string)$cat->slug));
            if (!empty($subCatSlug)) {
                $parent = !empty($cat->parent_id) ? $catsById->get($cat->parent_id) : null;
                $parentSlug = !empty($parent) ? trim(strtolower((string)$parent->slug)) : '';

                return ($slug === $subCatSlug && $parentSlug === $catSlug);
            }

            return (empty($cat->parent_id) && $slug === $catSlug);
        });
    }
	/**
	 * Sitemap index of the "category in a city" sitemaps of a country.
	 * Kept for whoever still asks for this address: the country's sitemap index lists
	 * the same sitemaps itself (an index must not point to another index).
	 */
	public function getSitemapCategoryLocationByCountry(string $countryCode = null)
	{
		if ($cachedSitemap = $this->cachedSitemap()) {
			return $cachedSitemap;
		}
		
		if (empty($countryCode)) {
			$countryCode = config('country.code');
		}
		$country = $this->getCountrySettings($countryCode);
		if (empty($country)) {
			return Sitemap::render();
		}
		
		foreach ($this->categoryLocationSitemaps($country) as $sitemap) {
			Sitemap::addSitemap($sitemap['url'], $sitemap['lastmod']);
		}
		
		return Sitemap::index();
	}
	
	/**
	 * The "category in a city" sitemaps of a country: one per category having at least
	 * one city with enough live listings to be indexable.
	 *
	 * @param array $country
	 * @return array<int, array{url: string, lastmod: \Illuminate\Support\Carbon|null}>
	 */
	protected function categoryLocationSitemaps(array $country): array
	{
		$cacheId = 'categories.' . $country['icode'] . '.all';
		$cats = cache()->remember($cacheId, $this->cacheExpiration, function () {
			return Category::query()->orderBy('lft')->get();
		});
		if ($cats->count() <= 0) {
			return [];
		}
		
		$basePath = $this->isDomainmappingAvailable ? '' : $country['icode'] . '/';
		
		// Categories having at least one city with enough active listings
		$counts = $this->getListingCounts($country['code']);
		$lastMods = $this->getListingLastMod($country['code']);
		$catsWithIndexableCity = [];
		foreach (($counts['catCity'] ?? []) as $key => $total) {
			if ($total >= $this->minListingsToIndex) {
				$catId = (int)strtok($key, '-');
				$catsWithIndexableCity[$catId] = true;
			}
		}
		
		$sitemaps = [];
		$catsById = $cats->keyBy('id');
		foreach ($cats as $cat) {
			// Skip category sitemaps that would contain no indexable page
			if (empty($catsWithIndexableCity[$cat->id])) {
				continue;
			}
			
			$parent = !empty($cat->parent_id) ? $catsById->get($cat->parent_id) : null;
			$catUrl = trim(strtolower((string)$cat->slug));
			if (!empty($parent)) {
				$catUrl = trim(strtolower((string)$parent->slug)) . '/' . $catUrl;
			}
			
			$sitemaps[] = [
				'url'     => dmUrl(collect($country), $basePath . 'sitemaps/category/' . $catUrl . '.xml'),
				'lastmod' => $this->lastMod($lastMods['cat'][$cat->id] ?? null),
			];
		}
		
		return $sitemaps;
	}
}
