<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
 * Page text fixes (adniro): the FAQ gives the real listing period (365 days, Admin > Settings > Cron), and
 * the Terms lose their hand-written "Last Update: October 2025" line (the page header shows the real
 * date). Only the stock wording is touched; running twice changes nothing more; down puts it back.
 */
class PageCopyFixesMigrationTest extends TestCase
{
	use RefreshDatabase;

	private const MIGRATION = 'database/migrations/2026_11_29_000100_fix_faq_listing_period_and_terms_date.php';
	private const FAQ = "<p><strong>How long does my listing stay online?</strong><br>A listing stays online for 30 days. It is then archived.</p>";
	private const TERMS = "<h2 class=\"text-center mb-4\"><strong>Last Update:</strong> October 2025</h2>\n<div class=\"terms\"><p>Welcome.</p></div>";

	private function page(string $slug, string $html, int $lft): void
	{
		DB::table('pages')->insert([
			'name' => json_encode(['en' => $slug]), 'title' => json_encode(['en' => $slug]), 'slug' => $slug,
			'type' => 'standard', 'content' => json_encode(['en' => $html]), 'lft' => $lft, 'rgt' => $lft + 1, 'depth' => 0, 'active' => 1,
		]);
	}

	private function english(string $slug): string
	{
		return json_decode(DB::table('pages')->where('slug', $slug)->value('content'), true)['en'];
	}

	public function test_up_fixes_the_two_texts_and_down_restores_them(): void
	{
		// Arrange
		$this->page('faq', self::FAQ, 1);
		$this->page('terms-and-condition', self::TERMS, 3);
		$migration = require base_path(self::MIGRATION);

		// Act
		$migration->up();

		// Assert
		$this->assertStringContainsString('A listing stays online for 365 days.', $this->english('faq'));
		$this->assertStringNotContainsString('30 days', $this->english('faq'));
		$this->assertSame('<div class="terms"><p>Welcome.</p></div>', $this->english('terms-and-condition'));

		// Act again: nothing more changes
		$migration->up();
		$this->assertStringContainsString('365 days.', $this->english('faq'));

		// Act: undo
		$migration->down();

		// Assert
		$this->assertSame(self::FAQ, $this->english('faq'));
		$this->assertSame(self::TERMS, $this->english('terms-and-condition'));
	}

	public function test_text_the_owner_rewrote_is_left_alone(): void
	{
		// Arrange
		$this->page('faq', '<p>Listings stay up for a year.</p>', 1);
		$this->page('terms-and-condition', '<p>Our own terms.</p>', 3);
		$migration = require base_path(self::MIGRATION);

		// Act
		$migration->up();

		// Assert
		$this->assertSame('<p>Listings stay up for a year.</p>', $this->english('faq'));
		$this->assertSame('<p>Our own terms.</p>', $this->english('terms-and-condition'));
	}
}
