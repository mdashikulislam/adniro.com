<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\SeedsStockData;
use Tests\TestCase;

/*
 * The site's own pages (adniro): descriptions for search and sharing made from the page text keep their
 * spacing and end on a whole sentence or word; a first heading that repeats the page name is not shown
 * twice; and the footer's Sitemap link leads to the sitemap of the visitor's country.
 */
class PageMetaAndLinksTest extends TestCase
{
	use RefreshDatabase, SeedsStockData;

	private const RULES_TEXT = 'These rules keep Adniro useful, fair and safe. Listings that break them are removed. '
		. 'Repeated or serious breaches can lead to the account being closed. Every listing is checked before it goes live.';

	protected function setUp(): void
	{
		parent::setUp();
		$this->seedStockData();
		DB::table('pages')->where('slug', 'posting-rules')->delete();
		DB::table('pages')->insert([
			'name' => json_encode(['en' => 'Posting rules']), 'title' => json_encode(['en' => 'Posting rules']), 'slug' => 'posting-rules',
			'type' => 'standard', 'content' => json_encode(['en' => "<h2>Posting rules</h2>\n<p>" . self::RULES_TEXT . '</p>']),
			'lft' => 90, 'rgt' => 91, 'depth' => 0, 'active' => 1,
		]);
	}

	private function page(): string
	{
		return $this->get('/page/posting-rules')->assertOk()->getContent();
	}

	private function metaContent(string $html, string $attribute, string $name): string
	{
		preg_match('~<meta [^>]*' . $attribute . '="' . preg_quote($name, '~') . '"[^>]*content="([^"]*)"~', $html, $match);
		$this->assertNotEmpty($match, "No {$name} meta tag");

		return html_entity_decode($match[1], ENT_QUOTES);
	}

	public function test_the_description_keeps_word_spacing_and_ends_on_a_whole_sentence(): void
	{
		// Act
		$html = $this->page();
		$description = $this->metaContent($html, 'name', 'description');
		$shared = $this->metaContent($html, 'property', 'og:description');

		// Assert: no heading glued to the text, no repeated page name, no cut-off word
		$this->assertStringNotContainsString('rulesThese', $description);
		$this->assertStringStartsWith('These rules keep Adniro useful', $description);
		$this->assertLessThanOrEqual(160, mb_strlen($description));
		$this->assertMatchesRegularExpression('~(\.|…)$~u', $description);
		$this->assertSame($description, $shared);
	}

	public function test_quotes_in_the_share_description_do_not_break_the_tag(): void
	{
		// Arrange
		DB::table('pages')->where('slug', 'posting-rules')->update([
			'content' => json_encode(['en' => '<p>Click "Create Listing" at the top of any page.</p>']),
		]);

		// Act
		$html = $this->page();

		// Assert: the whole sentence is in the tag, its quotes escaped
		$this->assertStringContainsString('<meta property="og:description" content="Click &quot;Create Listing&quot; at the top of any page."', $html);
		$this->assertSame('Click "Create Listing" at the top of any page.', $this->metaContent($html, 'property', 'og:description'));
	}

	public function test_a_description_written_in_the_admin_is_used(): void
	{
		// Arrange
		DB::table('pages')->where('slug', 'posting-rules')->update([
			'seo_description' => json_encode(['en' => 'What you may and may not post on Adniro.']),
		]);

		// Act
		$html = $this->page();

		// Assert
		$this->assertSame('What you may and may not post on Adniro.', $this->metaContent($html, 'name', 'description'));
	}

	public function test_an_admin_description_gets_its_placeholders_filled_and_a_whole_sentence_ending(): void
	{
		// Arrange: as the stock Terms description, longer than search results show
		DB::table('pages')->where('slug', 'posting-rules')->update([
			'seo_description' => json_encode(['en' => 'Review the Terms & Conditions for using {app.name} in {country.name}. Understand your responsibilities when posting, buying, or selling. Includes legal policies, prohibited items, safety guidelines, and account standards.']),
		]);

		// Act
		$description = $this->metaContent($this->page(), 'name', 'description');

		// Assert
		$this->assertSame('Review the Terms & Conditions for using Adniro in United States. Understand your responsibilities when posting, buying, or selling.', $description);
	}

	public function test_the_page_header_shows_when_the_page_was_last_changed(): void
	{
		// Arrange
		DB::table('pages')->where('slug', 'posting-rules')->update(['updated_at' => '2026-11-29 10:00:00']);

		// Act
		$html = $this->page();

		// Assert
		$this->assertMatchesRegularExpression('~class="cms-hero-date".*?<strong>November 29, 2026</strong>~s', $html);
	}

	public function test_the_page_name_is_not_shown_twice(): void
	{
		// Act
		$html = $this->page();

		// Assert: the page header has the name; the text no longer starts with it again
		$this->assertMatchesRegularExpression('~<h1 class="cms-hero-title"[^>]*>\s*Posting rules\s*</h1>~', $html);
		$this->assertStringNotContainsString('<h2>Posting rules</h2>', $html);
		$this->assertStringContainsString(self::RULES_TEXT, $html);
	}

	public function test_a_menu_link_to_the_sitemap_gets_the_visitors_country(): void
	{
		// Arrange: as in the footer, the route without parameters
		$item = new MenuItem(['type' => 'link', 'url_type' => 'route', 'route_name' => 'sitemap']);
		config(['country.code' => 'IN']);

		// Act
		$url = $item->url;

		// Assert
		$this->assertStringEndsWith('/in/sitemap', $url);
	}

	public function test_a_menu_route_with_its_own_country_keeps_it(): void
	{
		// Arrange
		$item = new MenuItem(['type' => 'link', 'url_type' => 'route', 'route_name' => 'sitemap', 'route_parameters' => ['countryCode' => 'gb']]);
		config(['country.code' => 'IN']);

		// Act & Assert
		$this->assertStringEndsWith('/gb/sitemap', $item->url);
	}
}
