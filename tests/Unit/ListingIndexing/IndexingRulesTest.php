<?php

namespace Tests\Unit\ListingIndexing;

use App\Services\ListingIndexing\IndexingRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/*
 * Which listings are offered to search engines (adniro): enough text of their own, and few links.
 * The examples are shaped like the listings found on the live site on 2026-12-08.
 */

class IndexingRulesTest extends TestCase
{
	private const MIN_CHARS = 600;
	private const MAX_LINKS = 2;

	public function test_a_listing_with_enough_text_and_one_link_is_offered(): void
	{
		// Arrange
		$description = '<p>' . self::words(120) . '</p><p>More on <a href="https://example.com/sofas">our page</a>.</p>';

		// Act
		$passes = IndexingRules::passes($description, self::MIN_CHARS, self::MAX_LINKS);

		// Assert
		$this->assertTrue($passes);
	}

	#[DataProvider('weakListings')]
	public function test_a_weak_listing_is_not_offered(string $description): void
	{
		// Act
		$passes = IndexingRules::passes($description, self::MIN_CHARS, self::MAX_LINKS);

		// Assert
		$this->assertFalse($passes);
	}

	public static function weakListings(): array
	{
		return [
			'two lines around a link' => [
				'<p>Choose suitable dimensions for your project with custom '
				. '<a href="https://example.com.au/panel-sizes/">brush fence panel sizes</a>. '
				. 'example.com.au helps match brushwood panels to your property’s fencing needs.</p>',
			],
			'long text, three link tags' => [
				'<p>' . self::words(150) . '</p>'
				. '<a href="https://example.com/a">a</a> <a href="https://example.com/b">b</a> <a href="https://example.com/c">c</a>',
			],
			'long text, three addresses typed as text' => [
				'<p>' . self::words(150) . '</p><p>Visit www.example.com, example.net/offers and https://example.org today.</p>',
			],
			'no description' => [''],
		];
	}

	public function test_the_text_is_measured_without_tags_entities_or_web_addresses(): void
	{
		// Arrange
		$description = '<p>Solid&nbsp;oak   table</p><ul><li>Seats six</li><li>See https://example.com/tables/oak-table-for-six</li></ul>';

		// Act
		$measure = IndexingRules::measure($description);

		// Assert: "Solid oak table Seats six See"
		$this->assertSame(['chars' => 29, 'links' => 1], $measure);
	}

	public function test_a_link_tag_and_its_own_address_count_as_one_link(): void
	{
		// Act
		$measure = IndexingRules::measure('<p>Our shop: <a href="https://example.com">https://example.com</a></p>');

		// Assert
		$this->assertSame(1, $measure['links']);
	}

	public function test_an_email_address_is_not_a_link(): void
	{
		// Act
		$measure = IndexingRules::measure('<p>Write to sam@example.com for the price.</p>');

		// Assert
		$this->assertSame(0, $measure['links']);
	}

	public function test_a_minimum_of_zero_offers_every_listing(): void
	{
		// Act
		$passes = IndexingRules::passes('<p>Sofa.</p>', 0, self::MAX_LINKS);

		// Assert
		$this->assertTrue($passes);
	}

	/** A text of that many five-letter words. */
	private static function words(int $count): string
	{
		return trim(str_repeat('couch ', $count));
	}
}
