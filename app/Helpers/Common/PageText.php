<?php

namespace App\Helpers\Common;

/*
 * Text of the site's own pages (Terms, FAQ, Cookie policy...), adniro.
 *
 * - excerpt(): a description for search results and sharing, made from the page's HTML. Block tags turn
 *   into spaces so a heading never runs into the next sentence ("Posting rulesThese..."), and a long text
 *   ends on its last whole sentence, or else on a whole word with "…", never in the middle of one.
 * - withoutLeadingTitle(): the page's HTML without a first heading that only repeats the page's name,
 *   which the page header already shows.
 */

final class PageText
{
	/** Google shows about this many characters of a description */
	public const DESCRIPTION_LENGTH = 160;

	/** A shorter last sentence makes a poor description: cut at a word instead */
	private const MIN_SENTENCE_CUT = 60;

	public static function excerpt(?string $html, int $maxLength = self::DESCRIPTION_LENGTH): string
	{
		$text = self::plainText((string)$html);
		if (mb_strlen($text) <= $maxLength) {
			return $text;
		}

		$window = mb_substr($text, 0, $maxLength);
		$sentenceEnd = self::lastSentenceEnd($window);
		if ($sentenceEnd >= self::MIN_SENTENCE_CUT) {
			return mb_substr($window, 0, $sentenceEnd);
		}

		$cut = mb_substr($window, 0, $maxLength - 1);
		$lastSpace = mb_strrpos($cut, ' ');
		$cut = ($lastSpace !== false) ? mb_substr($cut, 0, $lastSpace) : $cut;

		return rtrim($cut, " ,;:-–—") . '…';
	}

	/**
	 * @param string[] $names the page's name and title
	 */
	public static function withoutLeadingTitle(?string $html, array $names): string
	{
		$html = (string)$html;
		if (!preg_match('~^\s*<h([1-6])\b[^>]*>(.*?)</h\1>\s*~is', $html, $match)) {
			return $html;
		}

		$heading = self::comparable(strip_tags($match[2]));
		$names = array_map(fn ($name) => self::comparable((string)$name), $names);
		if ($heading === '' || !in_array($heading, $names, true)) {
			return $html;
		}

		return mb_substr($html, mb_strlen($match[0]));
	}

	private static function plainText(string $html): string
	{
		// A heading reads as its own sentence: "Buy and sell safely. Most people here..."
		$html = (string)preg_replace_callback('~<h([1-6])\b[^>]*>(.*?)</h\1>~is', function (array $match) {
			$heading = trim(normalizeWhitespace(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

			return ($heading === '' || preg_match('~[.!?:]$~u', $heading)) ? ' ' . $match[2] . ' ' : ' ' . $match[2] . '. ';
		}, $html);

		// Every tag counts as a gap between words, then the spacing is tidied
		$text = preg_replace('~<(script|style)\b.*?</\1>~is', ' ', $html);
		$text = preg_replace('~<[^>]+>~', ' ', (string)$text);
		$text = html_entity_decode((string)$text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = normalizeWhitespace($text);

		// A gap that the tags left before punctuation: "safe ." -> "safe."
		return (string)preg_replace('~\s+([.,;:!?])~u', '$1', $text);
	}

	/** Position just after the last ". ", "! " or "? " (or a final one) in the text; -1 if none */
	private static function lastSentenceEnd(string $text): int
	{
		$best = -1;
		foreach (['.', '!', '?'] as $mark) {
			$offset = 0;
			while (($position = mb_strpos($text, $mark, $offset)) !== false) {
				$next = mb_substr($text, $position + 1, 1);
				if ($next === ' ' || $next === '') {
					$best = max($best, $position + 1);
				}
				$offset = $position + 1;
			}
		}

		return $best;
	}

	private static function comparable(string $text): string
	{
		return mb_strtolower(normalizeWhitespace(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
	}
}
