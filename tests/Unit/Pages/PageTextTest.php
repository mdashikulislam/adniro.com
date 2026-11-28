<?php

namespace Tests\Unit\Pages;

use App\Helpers\Common\PageText;
use PHPUnit\Framework\TestCase;

/*
 * Text of the site's own pages (adniro): a meta/share description that keeps word spacing and ends on a
 * whole sentence or word, and the page text without a first heading that repeats the page's name.
 */
class PageTextTest extends TestCase
{
	public function test_block_tags_become_spaces_so_words_never_run_together(): void
	{
		// Act
		$text = PageText::excerpt('<h2>Posting rules</h2><p>These rules keep Adniro safe.</p>');

		// Assert
		$this->assertSame('Posting rules. These rules keep Adniro safe.', $text);
	}

	public function test_a_heading_that_ends_in_punctuation_gets_no_extra_full_stop(): void
	{
		$this->assertSame('How do I post? Click the button.', PageText::excerpt('<h3>How do I post?</h3><p>Click the button.</p>'));
	}

	public function test_a_long_text_ends_on_the_last_whole_sentence_that_fits(): void
	{
		// Arrange
		$html = '<p>Cookies are small files a website stores in your browser. This page explains which ones we use and why we use them. '
			. 'You can change your choice at any time from the link in the footer of every page on the site.</p>';

		// Act
		$text = PageText::excerpt($html, 160);

		// Assert
		$this->assertSame('Cookies are small files a website stores in your browser. This page explains which ones we use and why we use them.', $text);
	}

	public function test_a_long_sentence_is_cut_after_a_whole_word_with_an_ellipsis(): void
	{
		// Arrange
		$html = '<p>' . str_repeat('word ', 60) . '</p>';

		// Act
		$text = PageText::excerpt($html, 160);

		// Assert
		$this->assertLessThanOrEqual(160, mb_strlen($text));
		$this->assertStringEndsWith('word…', $text);
	}

	public function test_a_short_text_is_kept_whole(): void
	{
		$this->assertSame('Buy and sell safely.', PageText::excerpt('<p>Buy and sell safely.</p>', 160));
	}

	public function test_a_first_heading_that_repeats_the_page_name_is_dropped(): void
	{
		// Act
		$html = PageText::withoutLeadingTitle("<h2>Cookie policy</h2>\n<p>Cookies are small files.</p>", ['Cookie policy']);

		// Assert
		$this->assertSame('<p>Cookies are small files.</p>', $html);
	}

	public function test_the_name_comparison_ignores_case_and_spacing(): void
	{
		$html = PageText::withoutLeadingTitle('<h2> Frequently asked questions </h2><h3>Posting</h3>', ['FAQ', 'Frequently Asked Questions']);

		$this->assertSame('<h3>Posting</h3>', $html);
	}

	public function test_a_first_heading_with_other_words_is_kept(): void
	{
		$html = '<h2>Buy and sell safely</h2><p>Most people here are honest.</p>';

		$this->assertSame($html, PageText::withoutLeadingTitle($html, ['Anti-Scam']));
	}
}
