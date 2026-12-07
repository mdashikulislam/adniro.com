<?php

namespace App\Services\ListingIndexing;

/*
 * Which listings are offered to search engines (adniro).
 *
 * On 2026-12-08 Google had indexed the home page only: it crawled listings and left them out
 * ("Crawled - currently not indexed"). Most of them were a few lines of text around links to
 * the poster's own website. Only a listing with enough text of its own and few links stays
 * indexable and in the XML sitemaps; the others stay on the site, with "noindex,follow".
 *
 * The limits are in config/seo.php ("listing_min_text_chars", "listing_max_links").
 * A listing page and the sitemaps both ask this class, so they always agree.
 */

final class IndexingRules
{
	/** Web addresses written in the text: with a scheme or "www.", or a bare domain name. */
	private const ADDRESS_PATTERN = '~(?:https?://|www\.)[^\s<>"\']+|(?<![@\w.-])[a-z0-9][a-z0-9-]*\.(?:com|net|org|info|biz|io|co|in|au|uk|ae|ca|us)\b(?:/[^\s<>"\']*)?~iu';

	/** Tags that end a line or a block: replaced by a space, so that their words don't stick together. */
	private const BLOCK_TAG_PATTERN = '~<(?:br|/p|/div|/li|/ul|/ol|/h[1-6]|/tr|/td|/blockquote)\b[^>]*>~i';

	/**
	 * Is this listing offered to search engines, with the site's limits?
	 */
	public static function isIndexable(?string $description): bool
	{
		return self::passes(
			$description,
			(int)config('seo.listing_min_text_chars', 600),
			(int)config('seo.listing_max_links', 2)
		);
	}

	/**
	 * Has this description at least $minChars characters of text and at most $maxLinks links?
	 * A minimum of 0 turns the filter off: every listing passes.
	 */
	public static function passes(?string $description, int $minChars, int $maxLinks): bool
	{
		if ($minChars <= 0) {
			return true;
		}

		$measure = self::measure($description);

		return ($measure['chars'] >= $minChars && $measure['links'] <= $maxLinks);
	}

	/**
	 * The text of a description (in characters, without its web addresses) and its number of links:
	 * the link tags, or the web addresses written in the text when there are more of those.
	 *
	 * @return array{chars: int, links: int}
	 */
	public static function measure(?string $description): array
	{
		$html = (string)$description;
		if (trim($html) === '') {
			return ['chars' => 0, 'links' => 0];
		}

		$linkTags = (int)preg_match_all('~<a\s~i', $html);

		$text = strip_tags((string)preg_replace(self::BLOCK_TAG_PATTERN, ' ', $html));
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		$addresses = (int)preg_match_all(self::ADDRESS_PATTERN, $text);

		$text = (string)preg_replace(self::ADDRESS_PATTERN, ' ', $text);
		$text = trim((string)preg_replace('~[\s\x{00A0}]+~u', ' ', $text));

		return [
			'chars' => mb_strlen($text),
			'links' => max($linkTags, $addresses),
		];
	}
}
