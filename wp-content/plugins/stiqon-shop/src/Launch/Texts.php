<?php

namespace Stiqon\Shop\Launch;

/**
 * How the check before opening recognises what still has to be replaced: the
 * values the local setup writes as examples (tools/dev/shop-settings.php –
 * "Beispielstraße 1", "Beispielbank", an IBAN of zeros …) and the legal pages
 * it marks as placeholders. Only the reading of text lives here, so that it
 * can be tested without WordPress.
 */
final class Texts
{
    /** How every placeholder legal page begins. */
    public const PLACEHOLDER = 'Platzhalter.';

    /**
     * Whether a page's content is a placeholder rather than a text: empty, or
     * beginning with the marker.
     */
    public static function isPlaceholder(string $content): bool
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $text === '' || str_starts_with($text, self::PLACEHOLDER);
    }

    /**
     * Whether a value of the shop's settings is one of the examples. An empty
     * value is not an example – it is missing, which the checks say separately.
     */
    public static function looksLikeExample(string $value): bool
    {
        $value = trim($value);

        if ($value === '') {
            return false;
        }

        return preg_match('/beispiel|muster|\bexample\b|\.example\b|@example\./iu', $value) === 1
            // An IBAN that is nothing but zeros after the country, a BIC of placeholders.
            || preg_match('/^[a-z]{2}[\s0]+$/i', $value) === 1
            || preg_match('/^x{4}/i', $value) === 1;
    }

    /**
     * Whether the shop may open: every required check is met.
     *
     * @param list<array{required: bool, ok: bool}> $checks
     */
    public static function canOpen(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['required'] && ! $check['ok']) {
                return false;
            }
        }

        return true;
    }
}
