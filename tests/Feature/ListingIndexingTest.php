<?php

namespace Tests\Feature;

use App\Http\Middleware\TipsMessages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\Feature\Concerns\SeedsStockData;
use Tests\TestCase;

/*
 * What search engines are offered (adniro): only the listings with enough text of their own and
 * few links are indexable and in the XML sitemaps, the country's sitemap index holds no other
 * index, and the login nudge waits for the visitor instead of covering the page while it loads.
 */

class ListingIndexingTest extends TestCase
{
	use RefreshDatabase, SeedsStockData;

	private const NO_INDEX = '<meta name="robots" content="noindex,follow">';

	public function test_a_listing_with_enough_text_is_indexable_and_a_thin_one_is_not(): void
	{
		// Arrange
		$this->seedStockData();
		$strong = $this->stockListing('Grey corner sofa', ['description' => $this->strongDescription()]);
		$thin = $this->stockListing('Brush fence panels', ['description' => $this->thinDescription()]);

		// Act
		$strongPage = $this->get(urlGen()->post($strong))->assertOk()->getContent();
		$thinPage = $this->get(urlGen()->post($thin))->assertOk()->getContent();

		// Assert
		$this->assertStringNotContainsString('noindex', $strongPage);
		$this->assertStringContainsString(self::NO_INDEX, $thinPage);
	}

	public function test_the_listings_sitemap_holds_the_indexable_listings_only(): void
	{
		// Arrange
		$this->seedStockData();
		$strong = $this->stockListing('Grey corner sofa', ['description' => $this->strongDescription()]);
		$thin = $this->stockListing('Brush fence panels', ['description' => $this->thinDescription()]);

		// Act
		$sitemap = $this->get('/us/sitemaps/posts-0.xml')->assertOk()->getContent();

		// Assert
		$this->assertStringContainsString('<loc>' . urlGen()->post($strong) . '</loc>', $sitemap);
		$this->assertStringNotContainsString(urlGen()->post($thin), $sitemap);
	}

	public function test_a_minimum_of_zero_offers_every_listing_again(): void
	{
		// Arrange
		$this->seedStockData();
		config(['seo.listing_min_text_chars' => 0]);
		$thin = $this->stockListing('Brush fence panels', ['description' => $this->thinDescription()]);

		// Act
		$page = $this->get(urlGen()->post($thin))->assertOk()->getContent();
		$sitemap = $this->get('/us/sitemaps/posts-0.xml')->assertOk()->getContent();

		// Assert
		$this->assertStringNotContainsString('noindex', $page);
		$this->assertStringContainsString('<loc>' . urlGen()->post($thin) . '</loc>', $sitemap);
	}

	public function test_the_country_sitemap_index_lists_the_category_sitemaps_itself(): void
	{
		// Arrange: three live listings of one category in one city make that pair indexable
		$this->seedStockData();
		$first = $this->stockListing('Grey corner sofa');
		$sameCity = ['city_id' => $first->city_id, 'category_id' => $first->category_id];
		$this->stockListing('Oak dining table', $sameCity);
		$this->stockListing('Pine bookcase', $sameCity);

		// Act
		$index = $this->get('/us/sitemaps.xml')->assertOk()->getContent();

		// Assert: no sitemap index inside the index, the category sitemaps are listed directly
		$this->assertStringNotContainsString('sitemaps/category/location.xml', $index);
		$this->assertMatchesRegularExpression('~<loc>[^<]+/us/sitemaps/category/[a-z0-9/-]+\.xml</loc>~', $index);
	}

	public function test_the_login_nudge_waits_for_the_visitor(): void
	{
		// Arrange
		config(['settings.other.show_tips_messages' => '1', 'settings.localization.geoip_activation' => '0']);
		$request = Request::create('/some-page');
		$request->setLaravelSession($this->app['session.store']);
		$this->app->instance('request', $request);
		view()->share('immediateMessages', []);

		// Act
		(new TipsMessages())->handle($request, fn () => new Response('ok'));
		$nudge = collect(view()->shared('immediateMessages', []))->pluck('message')->implode(' ');

		// Assert: marked for the flash presenter, which shows it at the visitor's first move only
		$this->assertStringContainsString('Get the best deals faster', $nudge);
		$this->assertStringContainsString(TipsMessages::AFTER_INTERACTION_MARK, $nudge);
	}

	/** About 150 words of the seller's own text, one link. */
	private function strongDescription(): string
	{
		return '<p>' . trim(str_repeat('A comfortable grey corner sofa in very good condition. ', 14)) . '</p>'
			. '<p>More photos on <a href="https://example.com/sofa">our page</a>.</p>';
	}

	/** Two lines around a link, like most of the listings Google left out. */
	private function thinDescription(): string
	{
		return '<p>Choose suitable dimensions with custom <a href="https://example.com.au/sizes/">brush fence panel sizes</a>. '
			. 'example.com.au helps match brushwood panels to your fencing needs.</p>';
	}
}
