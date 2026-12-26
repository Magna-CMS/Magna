<?php

declare(strict_types=1);

namespace Magna\Marketplace;

/**
 * Turns the raw output of a failed Composer run into something an admin can
 * read: one human sentence, the single line that says why, and the full log
 * kept aside for whoever needs it.
 *
 * What the panel used to show was the whole transcript — including, on some
 * servers, PHP deprecation notices from Composer's own phar that have nothing
 * to do with the plugin — and the one useful line sat somewhere in the middle
 * of it.
 */
final class ComposerFailureSummary
{
    private const MAX_LINE = 300;

    /** Characters of log kept: the progress record lives in the cache, and the end of a log is where it fails. */
    private const MAX_DETAILS = 8000;

    private function __construct(
        public readonly string $headline,
        public readonly ?string $decisiveLine,
        public readonly string $details,
    ) {}

    public static function from(string $output, bool $update): self
    {
        $cleaned = self::withoutRuntimeNotices($output);

        return new self(
            $update
                ? 'The update could not be installed; nothing was changed.'
                : 'The plugin could not be installed; nothing was changed.',
            self::decisiveLine($cleaned),
            mb_strlen($cleaned) > self::MAX_DETAILS
                ? "… (earlier output omitted)\n".mb_substr($cleaned, -self::MAX_DETAILS)
                : $cleaned,
        );
    }

    /**
     * A failure notification's body: the short message in plain view and the
     * log behind a native "Show technical details" fold. Escaped here, because
     * the notification renders HTML and the log is text from outside.
     */
    public static function notificationBody(string $message, ?string $details): string
    {
        $body = nl2br(e($message), false);

        if ($details === null || trim($details) === '') {
            return $body;
        }

        return $body
            .'<details class="mt-2"><summary class="cursor-pointer font-medium">Show technical details</summary>'
            .'<pre class="mt-2 max-h-48 overflow-auto whitespace-pre-wrap text-xs">'.e($details).'</pre></details>';
    }

    /**
     * The text a notification leads with: the sentence, then the line that
     * explains it. A caller that already knows the cause better than Composer
     * says it (an exact-version listing gone stale, say) passes it as
     * `$explanation` and it takes the decisive line's place.
     */
    public function summary(?string $explanation = null): string
    {
        $reason = $explanation !== null && trim($explanation) !== '' ? trim($explanation) : $this->decisiveLine;

        return $reason === null ? $this->headline : $this->headline."\n\n".$reason;
    }

    /**
     * PHP's own diagnostics about the Composer binary ("Deprecated: Return
     * type of … in phar://…/composer.phar/…") are not about the plugin and
     * hide the real error.
     */
    private static function withoutRuntimeNotices(string $output): string
    {
        $lines = preg_split('/\R/', $output) ?: [];

        $kept = array_filter(
            $lines,
            static fn (string $line): bool => preg_match('/^\s*(PHP\s+)?(Deprecated|Notice):\s/i', $line) !== 1,
        );

        return trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)));
    }

    /**
     * The one line that says why. Composer's resolver reports each reason as a
     * "- …" bullet under "Problem N"; a thrown error is a "[…Exception]"
     * header with its message beneath; anything else falls back to the last
     * thing Composer said.
     */
    private static function decisiveLine(string $cleaned): ?string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', $cleaned) ?: []),
            static fn (string $line): bool => $line !== '',
        ));

        if ($lines === []) {
            return null;
        }

        // The bullets of the first problem read from the request down to the
        // cause ("Root composer.json requires …", then why it cannot be met),
        // so the last one is the reason.
        $reason = null;
        foreach ($lines as $line) {
            if (preg_match('/^Problem 2\b/', $line) === 1) {
                break;
            }

            if (str_starts_with($line, '- ')) {
                $reason = substr($line, 2);
            }
        }

        if ($reason !== null) {
            return self::tidy($reason);
        }

        foreach ($lines as $index => $line) {
            if (preg_match('/^\[[\w\\\\]*(Exception|Error)\]/', $line) === 1 && isset($lines[$index + 1])) {
                return self::tidy($lines[$index + 1]);
            }
        }

        return self::tidy($lines[array_key_last($lines)]);
    }

    private static function tidy(string $line): string
    {
        $line = trim((string) preg_replace('/\s+/', ' ', $line));

        return mb_strlen($line) > self::MAX_LINE ? rtrim(mb_substr($line, 0, self::MAX_LINE - 1)).'…' : $line;
    }
}
