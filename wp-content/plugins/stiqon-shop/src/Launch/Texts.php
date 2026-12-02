<?php

namespace Stiqon\Shop\Launch;

/**
 * How the check before opening recognises what still has to be replaced: the
 * values the local setup writes as examples (tools/dev/shop-settings.php –
 * "Beispielstraße 1", "Beispielbank", an IBAN of zeros …) and legal pages that
 * hold no text yet. Only the reading of text lives here, so that it can be
 * tested without WordPress.
 */
final class Texts
{
    /** How every placeholder legal page of the local setup begins. */
    public const PLACEHOLDER = 'Platzhalter.';

    /**
     * What Germanized's wizard puts on the pages it creates: the notice on
     * dispute resolution on the imprint, the list of payment methods on its
     * page. Furniture, not a text anybody wrote for the shop.
     */
    private const FURNITURE = ['gzd_complaints', 'payment_methods_info'];

    /**
     * How WordPress marks the suggestions in its own template for a privacy
     * policy ("Textvorschlag: …", the hints for each section) – the page a new
     * installation drafts, and Germanized's wizard takes over.
     */
    private const SUGGESTION = 'privacy-policy-tutorial';

    /**
     * Whether a page's content is a placeholder rather than a text: empty once
     * Germanized's furniture is taken out, beginning with the marker, or still
     * WordPress' template with its suggestions.
     */
    public static function isPlaceholder(string $content): bool
    {
        if (str_contains($content, self::SUGGESTION)) {
            return true;
        }

        $content = (string) preg_replace('/\[\/?(?:'.implode('|', self::FURNITURE).')\b[^\]]*\]/i', '', $content);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        return $text === '' || str_starts_with($text, self::PLACEHOLDER);
    }

    /**
     * Whether a value of the shop's settings is one of the local setup's
     * examples: a word beginning with "Beispiel", an address at one of the
     * domains set aside for examples, a BIC of placeholders. An empty value is
     * not an example – it is missing, which the checks say separately.
     */
    public static function looksLikeExample(string $value): bool
    {
        $value = trim($value);

        if ($value === '') {
            return false;
        }

        return preg_match('/(?<![\p{L}\p{N}])beispiel/iu', $value) === 1
            || preg_match('/@example\.|(?<![\p{L}\p{N}])example\.(?:com|net|org|test)\b/iu', $value) === 1
            || preg_match('/^x{4}/i', $value) === 1;
    }

    /**
     * Whether an IBAN is one: country, check digits, account – and the check
     * digits fit (ISO 13616, modulo 97). An IBAN of zeros, a typo or "hier
     * eintragen" are none.
     */
    public static function isIban(string $value): bool
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $value));

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            return false;
        }

        // The first four characters to the end, letters as numbers (A = 10 … Z = 35), and the
        // remainder by 97 taken piece by piece, as the number is too long for an integer.
        $digits = '';

        foreach (str_split(substr($iban, 4).substr($iban, 0, 4)) as $character) {
            $digits .= ctype_digit($character) ? $character : (string) (ord($character) - 55);
        }

        $remainder = 0;

        foreach (str_split($digits, 7) as $piece) {
            $remainder = (int) ($remainder.$piece) % 97;
        }

        return $remainder === 1;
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
