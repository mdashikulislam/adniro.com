<?php

namespace App\Helpers\Common;

use ChrisKonnertz\OpenGraph\OpenGraph;

/*
 * adniro: the Open Graph tags (what Facebook, WhatsApp and others show when a page is shared), with every
 * value escaped. The library writes values into content="..." as they are, so a title or description
 * with a quote in it ('Click "Create Listing"...') broke the tag and was cut at the quote.
 */

class SafeOpenGraph extends OpenGraph
{
	public function renderTags(): string
	{
		$output = '';
		foreach ($this->tags as $tag) {
			$name = $tag->prefixed ? self::NAME_PREFIX . $tag->name : $tag->name;
			$value = htmlspecialchars((string)$tag->value, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);

			$output .= str_replace(['{{name}}', '{{value}}'], [$name, $value], $this->template);
		}

		return $output;
	}
}
