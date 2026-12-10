<?php

namespace Stiqon\Shop\Launch;

/**
 * A robots.txt file read as search engines read it (RFC 9309): its rules come
 * in groups, each headed by the crawlers it is for. A crawler follows the
 * groups that name it – all of them, taken together – and only where none
 * does, the groups for "*". Of the rules that match an address, the longest
 * decides – between an Allow and a Disallow of the same length, the Allow.
 * Lines a crawler does not know are left out, as are comments.
 *
 * Only the reading of the text lives here, so that it can be tested without
 * WordPress; the check before opening finds the file (Checks).
 */
final class RobotsFile
{
    /**
     * Whether the file keeps a crawler away from an address – by default the
     * crawlers without a group of their own, from the domain's home page.
     *
     * @param string $crawler The crawler's name, as user-agent lines name it ("Googlebot"), or "*".
     */
    public static function shutsOut(string $text, string $path = '/', string $crawler = '*'): bool
    {
        return ! self::allows($text, $path, $crawler);
    }

    /**
     * Whether a crawler may fetch an address (its path).
     *
     * @param string $crawler The crawler's name, as user-agent lines name it ("Googlebot"), or "*".
     */
    public static function allows(string $text, string $path, string $crawler = '*'): bool
    {
        $decision = null;

        foreach (self::rulesFor($text, $crawler) as [$field, $pattern]) {
            // An empty Disallow forbids nothing; an empty Allow allows nothing it did not already.
            if ($pattern === '' || ! self::matches($pattern, $path)) {
                continue;
            }

            $length = strlen($pattern);
            $allow = $field === 'allow';

            if ($decision === null || $length > $decision[0] || ($length === $decision[0] && $allow)) {
                $decision = [$length, $allow];
            }
        }

        return $decision === null || $decision[1];
    }

    /**
     * The sitemaps the file names, in its order.
     *
     * @return list<string>
     */
    public static function sitemaps(string $text): array
    {
        $sitemaps = [];

        foreach (self::lines($text) as [$field, $value]) {
            if ($field === 'sitemap' && $value !== '') {
                $sitemaps[] = $value;
            }
        }

        return $sitemaps;
    }

    /**
     * The rules a crawler follows, in their order: [field, path] – those of the
     * groups that name it, or else those of the groups for "*".
     *
     * @return list<array{string, string}>
     */
    private static function rulesFor(string $text, string $crawler): array
    {
        $crawler = self::agent($crawler);
        $own = [];
        $everyone = [];
        $named = false;
        $agents = [];
        $ruled = false;

        foreach (self::lines($text) as [$field, $value]) {
            if ($field === 'user-agent') {
                // A user-agent line after rules heads the next group.
                if ($ruled) {
                    $agents = [];
                    $ruled = false;
                }

                $agents[] = self::agent($value);
            } elseif ($field === 'allow' || $field === 'disallow') {
                $ruled = true;

                if (in_array($crawler, $agents, true)) {
                    $named = true;
                    $own[] = [$field, $value];
                }

                if (in_array('*', $agents, true)) {
                    $everyone[] = [$field, $value];
                }
            }
        }

        return $named ? $own : $everyone;
    }

    /**
     * The crawler a user-agent line names, in small letters: "*", or the name up
     * to the first character a name cannot hold – "Googlebot/2.1" names Googlebot.
     */
    private static function agent(string $value): string
    {
        if ($value === '*' || preg_match('/^\*\s/', $value) === 1) {
            return '*';
        }

        return strtolower((string) preg_replace('/[^A-Za-z_-].*$/s', '', $value));
    }

    /** Whether a rule's path matches an address: from its start, "*" for any characters, "$" for its end. */
    private static function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $pattern = $anchored ? substr($pattern, 0, -1) : $pattern;

        return preg_match('#^'.str_replace('\*', '.*', preg_quote($pattern, '#')).($anchored ? '$' : '').'#', $path) === 1;
    }

    /**
     * The file's lines as [field, value]: the field's name in small letters,
     * without comments and lines that hold neither.
     *
     * @return list<array{string, string}>
     */
    private static function lines(string $text): array
    {
        $lines = [];

        foreach (preg_split('/\r\n|\r|\n/', (string) preg_replace('/^\xEF\xBB\xBF/', '', $text)) ?: [] as $line) {
            $line = trim((string) preg_replace('/#.*/', '', $line));

            if (str_contains($line, ':')) {
                [$field, $value] = explode(':', $line, 2);
                $lines[] = [strtolower(trim($field)), trim($value)];
            }
        }

        return $lines;
    }
}
