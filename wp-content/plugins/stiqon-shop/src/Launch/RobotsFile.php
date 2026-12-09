<?php

namespace Stiqon\Shop\Launch;

/**
 * A robots.txt file read as search engines read it (RFC 9309): its rules come
 * in groups, each headed by the crawlers it is for; a crawler without a group of
 * its own follows the groups for "*". Of the rules that match an address, the
 * longest decides – between an Allow and a Disallow of the same length, the
 * Allow. Lines a crawler does not know are left out, as are comments.
 *
 * Only the reading of the text lives here, so that it can be tested without
 * WordPress; the check before opening finds the file (Checks).
 */
final class RobotsFile
{
    /**
     * Whether the file keeps crawlers without a group of their own away from the
     * shop's home page – and so, as a rule, from the whole shop.
     */
    public static function shutsOut(string $text): bool
    {
        return ! self::allows($text, '/');
    }

    /** Whether the file names a sitemap. */
    public static function namesSitemap(string $text): bool
    {
        foreach (self::lines($text) as [$field, $value]) {
            if ($field === 'sitemap' && $value !== '') {
                return true;
            }
        }

        return false;
    }

    /** Whether a crawler that follows the groups for "*" may fetch an address (its path). */
    public static function allows(string $text, string $path): bool
    {
        $decision = null;

        foreach (self::rulesForEveryone($text) as [$field, $pattern]) {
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
     * The rules of the groups for "*", in their order: [field, path].
     *
     * @return list<array{string, string}>
     */
    private static function rulesForEveryone(string $text): array
    {
        $rules = [];
        $agents = [];
        $ruled = false;

        foreach (self::lines($text) as [$field, $value]) {
            if ($field === 'user-agent') {
                // A user-agent line after rules heads the next group.
                if ($ruled) {
                    $agents = [];
                    $ruled = false;
                }

                $agents[] = strtolower($value);
            } elseif ($field === 'allow' || $field === 'disallow') {
                $ruled = true;

                if (in_array('*', $agents, true)) {
                    $rules[] = [$field, $value];
                }
            }
        }

        return $rules;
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
