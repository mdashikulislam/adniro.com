<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * adniro: two page text fixes from the 28 November site review.
 *
 * - FAQ: listings stay online for 365 days (Admin > Settings > Cron > activated listings expiration),
 *   not 30 days as the answer said.
 * - Terms: the hand-written "Last Update: October 2025" line goes; the page header already shows the
 *   real date it was last changed.
 *
 * Only the stock wording is replaced: a page the owner rewrote is left alone. Running it twice changes
 * nothing more, and down() puts both texts back.
 */
return new class extends Migration
{
	private const FAQ_OLD = 'A listing stays online for 30 days.';
	private const FAQ_NEW = 'A listing stays online for 365 days.';

	private const TERMS_DATE_LINE = '<h2 class="text-center mb-4"><strong>Last Update:</strong> October 2025</h2>';

	public function up(): void
	{
		$this->changeEnglish('faq', fn (string $html) => str_replace(self::FAQ_OLD, self::FAQ_NEW, $html));

		$this->changeEnglish('terms-and-condition', function (string $html) {
			$quoted = preg_quote(self::TERMS_DATE_LINE, '~');

			return (string)preg_replace('~^\s*' . $quoted . '\s*~', '', $html, 1);
		});
	}

	public function down(): void
	{
		$this->changeEnglish('faq', fn (string $html) => str_replace(self::FAQ_NEW, self::FAQ_OLD, $html));

		$this->changeEnglish('terms-and-condition', function (string $html) {
			return str_starts_with($html, self::TERMS_DATE_LINE) ? $html : self::TERMS_DATE_LINE . "\n" . $html;
		});
	}

	/** Applies $change to the English text of a page; nothing is written when the text stays the same */
	private function changeEnglish(string $slug, callable $change): void
	{
		$raw = DB::table('pages')->where('slug', $slug)->value('content');
		$content = json_decode((string)$raw, true);
		if (!is_array($content) || !isset($content['en']) || !is_string($content['en'])) {
			return;
		}

		$changed = $change($content['en']);
		if ($changed === $content['en']) {
			return;
		}

		DB::table('pages')->where('slug', $slug)->update([
			'content'    => json_encode(array_merge($content, ['en' => $changed]), JSON_UNESCAPED_UNICODE),
			'updated_at' => now(),
		]);
	}
};
